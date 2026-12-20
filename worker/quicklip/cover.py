"""Thumbnail (cover) clip: satu frame pilihan pengguna, dibingkai sama seperti clip (crop/zoom),
diberi efek foto (opsional) dan teks judul dengan salah satu dari 5 gaya.
Tanpa watermark (Quicklip/channel); hanya kredit sumber (atribusi) yang ikut bila diaktifkan."""

import logging
import tempfile
import time
from pathlib import Path

from PIL import Image, ImageChops, ImageDraw, ImageEnhance, ImageFilter, ImageFont, ImageOps

from . import api, ffmpeg
from .captions import INK, VOLT, WHITE, _canvas, _font, _hex
from .render import output_size, video_filter

log = logging.getLogger("quicklip.cover")

# Saran YouTube: sebesar mungkin, 3840×2160 untuk video, 2160×3840 untuk Shorts, 1:1 untuk podcast.
LANDSCAPE = (3840, 2160)
SQUARE = (2160, 2160)
LONG_SIDE = 3840


def cover_size(fmt: str | None, output: dict | None) -> tuple[int, int]:
    """Ukuran thumbnail: rasio keluaran clip (Shorts 9:16 → 2160×3840) atau 16:9 / 1:1."""
    if fmt == "landscape":
        return LANDSCAPE
    if fmt == "square":
        return SQUARE
    w, h = output_size(output, True, 1920)  # hanya untuk rasio
    k = LONG_SIDE / max(w, h)
    return int(w * k) // 2 * 2, int(h * k) // 2 * 2


class Style:
    def __init__(self, font: str, size: float, upper: bool, max_lines: int, align: str = "center"):
        self.font, self.size, self.upper, self.max_lines, self.align = font, size, upper, max_lines, align


# size = tinggi huruf relatif sisi terpendek frame (sebelum diperkecil supaya muat).
STYLES = {
    "volt": Style("PlusJakartaSans-ExtraBold.ttf", 0.105, False, 4),    # teks gelap di kotak volt per baris
    "impact": Style("ArchivoBlack-Regular.ttf", 0.115, True, 4),        # huruf kapital putih, outline hitam tebal
    "news": Style("Montserrat-ExtraBold.ttf", 0.085, False, 3, "left"), # pita gelap selebar layar + aksen volt
    "duo": Style("Montserrat-ExtraBold.ttf", 0.11, True, 4),            # baris awal putih, kata kunci akhir volt
    "minimal": Style("PlusJakartaSans-SemiBold.ttf", 0.07, False, 3, "left"),  # bersih, bayangan lembut
}


def _vignette(img: Image.Image, strength: float) -> Image.Image:
    """Tepi gelap melingkar; strength 0–1."""
    W, H = img.size
    mask = Image.radial_gradient("L").resize((W, H)).point(lambda v: int(max(0, v - 90) / 165 * 255 * strength))
    dark = Image.new("RGB", (W, H), (0, 0, 0))
    return Image.composite(dark, img, mask)


def apply_effect(img: Image.Image, effect: str) -> Image.Image:
    """Efek foto untuk frame thumbnail. Semua bekerja di RGB dan mempertahankan ukuran."""
    img = img.convert("RGB")
    U = min(img.size)
    if effect == "vivid":
        img = ImageEnhance.Color(img).enhance(1.35)
        img = ImageEnhance.Contrast(img).enhance(1.12)
        return ImageEnhance.Sharpness(img).enhance(1.4)
    if effect == "cinematic":
        # Teal & orange: bayangan ke biru kehijauan, sorotan ke jingga, kontras naik, tepi menggelap.
        img = ImageEnhance.Contrast(img).enhance(1.12)
        lum = ImageOps.grayscale(img)
        img = Image.composite(Image.new("RGB", img.size, (0, 105, 120)), img, ImageOps.invert(lum).point(lambda v: int(v * 0.22)))
        img = Image.composite(Image.new("RGB", img.size, (255, 150, 60)), img, lum.point(lambda v: int(max(0, v - 110) * 0.28)))
        return _vignette(ImageEnhance.Color(img).enhance(0.92), 0.55)
    if effect == "dramatic":
        img = ImageEnhance.Contrast(img).enhance(1.35)
        img = ImageEnhance.Color(img).enhance(0.8)
        img = ImageEnhance.Brightness(img).enhance(0.9)
        return _vignette(ImageEnhance.Sharpness(img).enhance(1.5), 0.85)
    if effect == "mono":
        g = ImageOps.autocontrast(ImageOps.grayscale(img), cutoff=1)
        return _vignette(ImageEnhance.Contrast(g.convert("RGB")).enhance(1.2), 0.4)
    if effect == "glow":
        # Bloom lembut: versi blur yang lebih terang digabung "screen", lalu sedikit hangat.
        bloom = ImageEnhance.Brightness(img.filter(ImageFilter.GaussianBlur(U * 0.025))).enhance(1.15)
        img = Image.blend(img, ImageChops.screen(img, bloom), 0.5)
        return ImageEnhance.Color(img).enhance(1.1)
    return img


def wrap(text: str, font: ImageFont.FreeTypeFont, max_w: float) -> list[str]:
    """Pecah teks per kata supaya tiap baris ≤ max_w (kata yang terlalu panjang tetap satu baris)."""
    lines, cur = [], ""
    for word in text.split():
        trial = f"{cur} {word}".strip()
        if cur and font.getlength(trial) > max_w:
            lines.append(cur)
            cur = word
        else:
            cur = trial
    if cur:
        lines.append(cur)
    return lines


def fit_text(text: str, style: Style, W: int, H: int, max_w: float) -> tuple[ImageFont.FreeTypeFont, list[str]]:
    """Ukuran huruf terbesar yang membuat teks muat dalam max_lines baris selebar max_w."""
    U = min(W, H)
    px = int(U * style.size)
    floor = max(14, int(U * 0.035))
    while True:
        f = _font(style.font, px)
        lines = wrap(text, f, max_w)
        if px <= floor or (len(lines) <= style.max_lines and all(f.getlength(ln) <= max_w for ln in lines)):
            return f, lines[: style.max_lines + 2]
        px = int(px * 0.92)


def _gradient(W: int, H: int, position: str, strength: int = 190) -> Image.Image:
    """Lapisan hitam transparan yang menggelap ke arah teks (atas/bawah) atau merata di tengah."""
    col = Image.linear_gradient("L").resize((1, H))  # 0 di atas → 255 di bawah
    if position == "top":
        col = col.transpose(Image.Transpose.FLIP_TOP_BOTTOM)
    if position == "middle":
        alpha = Image.new("L", (W, H), int(strength * 0.45))
    else:
        # Mulai gelap dari ~45% tinggi, paling pekat di tepi.
        alpha = col.point(lambda v: 0 if v < 115 else int(strength * (v - 115) / 140)).resize((W, H))
    layer = Image.new("RGBA", (W, H), (0, 0, 0, 255))
    layer.putalpha(alpha)
    return layer


def _block_top(H: int, block_h: float, position: str, top_safe: float, bottom_safe: float) -> int:
    if position == "top":
        return int(top_safe)
    if position == "middle":
        return int((H - block_h) / 2)
    return int(bottom_safe - block_h)


def compose(frame: Image.Image, text: str, style_id: str, position: str, accent=VOLT, *,
            effect: str = "normal", watermark: bool = False, credit: str | None = None, channel_mark: str | None = None,
            mark_style: dict | None = None) -> Image.Image:
    """Gabungkan frame + teks bergaya + tanda (kredit/watermark). Hasil RGB siap disimpan JPEG."""
    style = STYLES.get(style_id, STYLES["volt"])
    img = apply_effect(frame, effect).convert("RGBA")
    W, H = img.size
    U = min(W, H)
    portrait = H > W
    text = " ".join((text or "").split())
    if style.upper:
        text = text.upper()

    margin = W * (0.07 if portrait else 0.05)
    # Zona aman: kredit sumber/watermark di atas, UI platform (judul, tombol) di bawah layar portrait.
    top_safe = H * (0.15 if portrait else 0.13) if (credit or watermark or channel_mark) else H * 0.07
    bottom_safe = H * (0.82 if portrait else 0.92)

    if text and style_id not in ("volt", "news"):
        img = Image.alpha_composite(img, _gradient(W, H, position, 150 if style_id == "minimal" else 200))

    if text:
        max_w = W - 2 * margin - (U * 0.05 if style_id in ("volt", "news") else 0)
        font, lines = fit_text(text, style, W, H, max_w)
        lh = font.size * (1.18 if style_id in ("volt", "news") else 1.06)
        pad = font.size * 0.22
        block_h = lh * len(lines) + (2 * pad if style_id == "news" else 0)
        y0 = _block_top(H, block_h, position, top_safe, bottom_safe)
        layer = Image.new("RGBA", (W, H), (0, 0, 0, 0))
        d = ImageDraw.Draw(layer)

        if style_id == "news":
            # Pita kaca buram (frosted) selebar layar + garis aksen di kiri.
            box = (0, max(0, int(y0)), W, min(H, int(y0 + block_h)))
            img.paste(img.crop(box).filter(ImageFilter.GaussianBlur(U * 0.03)), box[:2])
            d.rectangle(box, fill=(11, 14, 20, 165))
            d.rectangle((0, box[1], int(U * 0.018), box[3]), fill=accent)
            y0 += pad
        if style_id == "minimal":
            # Garis aksen pendek di atas judul.
            rule_y = int(y0 - font.size * 0.45)
            d.rounded_rectangle((int(margin), rule_y, int(margin + U * 0.09), rule_y + max(3, int(U * 0.007))), radius=2, fill=accent)

        split = _duo_split(lines) if style_id == "duo" else None
        for i, line in enumerate(lines):
            tw = font.getlength(line)
            x = margin + (U * 0.03 if style_id == "news" else 0) if style.align == "left" else (W - tw) / 2
            y = y0 + i * lh
            if style_id == "volt":
                l, t, r, b = d.textbbox((x, y), line, font=font)
                d.rounded_rectangle((l - pad, t - pad * 0.7, r + pad, b + pad * 0.7), radius=int(pad * 0.6), fill=accent)
                d.text((x, y), line, font=font, fill=INK)
            elif style_id == "impact":
                d.text((x, y), line, font=font, fill=WHITE, stroke_width=max(2, int(font.size * 0.09)), stroke_fill=(0, 0, 0, 255))
            elif style_id == "duo":
                fill = accent if split is not None and i >= split else WHITE
                d.text((x, y), line, font=font, fill=fill, stroke_width=max(1, int(font.size * 0.04)), stroke_fill=(0, 0, 0, 230))
            else:
                d.text((x, y), line, font=font, fill=WHITE)

        if style_id != "news":
            # Bayangan lembut di bawah teks/kotak supaya terbaca di frame terang dan terasa berdimensi.
            shadow = Image.new("RGBA", (W, H), (0, 0, 0, 0))
            shadow.putalpha(layer.getchannel("A").point(lambda a: int(a * (0.45 if style_id == "volt" else 0.7))))
            shadow = shadow.filter(ImageFilter.GaussianBlur(max(2, font.size * 0.12)))
            img = Image.alpha_composite(img, shadow.transform((W, H), Image.Transform.AFFINE, (1, 0, -int(U * 0.006), 0, 1, -int(U * 0.008))))
        img = Image.alpha_composite(img, layer)

    marks = _canvas(W, H, watermark, credit, channel_mark, mark_style)
    return Image.alpha_composite(img, marks).convert("RGB")


def _duo_split(lines: list[str]) -> int:
    """Baris mulai berwarna aksen: separuh akhir (minimal baris terakhir)."""
    return max(1, len(lines) - max(1, len(lines) // 2)) if len(lines) > 1 else 1


def extract_frame(src: Path, at_s: float, crop: dict, size: tuple[int, int], out: Path) -> Path:
    info = ffmpeg.probe(src)
    W, H = size
    ffmpeg.run(["-ss", f"{max(0.0, at_s):.3f}", "-i", str(src), "-frames:v", "1",
                # Tanpa filter warna video: efek thumbnail dipilih sendiri (apply_effect).
                "-filter_complex", video_filter({**crop, "filter": None}, info["width"], info["height"], W, H),
                "-map", "[v]", str(out)])
    if not out.exists():
        raise RuntimeError("Frame pada waktu itu tidak bisa diambil.")
    return out


def handle_cover(clip_id: str) -> None:
    try:
        _cover(clip_id)
    except Exception as e:  # noqa: BLE001
        log.exception("thumbnail clip %s gagal", clip_id)
        msg = str(e) if isinstance(e, RuntimeError) and not isinstance(e, ffmpeg.FFmpegError) else "Thumbnail gagal dibuat. Coba frame lain."
        api.clip_event(clip_id, "cover_failed", error=msg[:300])


def _cover(clip_id: str) -> None:
    ctx = api.clip_context(clip_id)
    cfg = ctx.get("cover")
    if not cfg:
        raise RuntimeError("Pengaturan thumbnail tidak ada.")
    root = Path(ctx["media_root"])
    clip, video, r = ctx["clip"], ctx["video"], ctx["render"]
    src_key = next((k for k in (video.get("storage_key"), video.get("proxy_key")) if k and (root / k).exists()), None)
    if not src_key:
        raise RuntimeError("Video sumber sudah tidak tersedia (lewat masa retensi).")

    size = cover_size(cfg.get("format"), clip.get("output"))
    out_dir = root / video["dir"] / "clips" / clip_id
    out_dir.mkdir(parents=True, exist_ok=True)
    out = out_dir / f"cover-{int(time.time())}.jpg"
    accent = _hex(((r.get("brand") or {}).get("colors") or {}).get("active"), VOLT)

    with tempfile.TemporaryDirectory(prefix="ql-cover-") as tmp:
        frame = extract_frame(root / src_key, cfg["source_ms"] / 1000, clip.get("crop") or {}, size, Path(tmp) / "frame.png")
        with Image.open(frame) as base:
            img = compose(base, cfg.get("text") or "", cfg.get("style", "volt"), cfg.get("position", "bottom"), accent,
                          effect=cfg.get("effect", "normal"), credit=r.get("source_credit"))
        img.save(out, "JPEG", quality=88, optimize=True, progressive=True)  # 4K ≈ 1–4 MB, jauh di bawah batas 50 MB

    for old in out_dir.glob("cover-*.jpg"):
        if old != out:
            old.unlink(missing_ok=True)
    api.clip_event(clip_id, "cover_done", key=str(out.relative_to(root)))
