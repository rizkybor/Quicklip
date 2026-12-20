"""Caption animasi word-by-word (FR-RENDER-02) dirender sebagai PNG transparan per keadaan kata,
lalu digabung lewat concat demuxer dan di-overlay ffmpeg. Tidak butuh libass/freetype di ffmpeg.

Template mengikuti design system Cutline (PRD § Template caption video).
"""
from dataclasses import dataclass
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont

from . import config

VOLT = (200, 245, 66, 255)
INK = (11, 14, 20, 255)
WHITE = (255, 255, 255, 255)
GREY = (154, 163, 178, 255)


@dataclass(frozen=True)
class Template:
    font: str
    size: float           # relatif terhadap lebar frame
    stroke: float         # relatif terhadap lebar frame
    max_words: int        # kata per potongan caption
    mode: str             # pop | box | karaoke | block | plain


TEMPLATES = {
    "bold_pop": Template("PlusJakartaSans-ExtraBold.ttf", 0.078, 0.009, 3, "pop"),
    "clean": Template("PlusJakartaSans-SemiBold.ttf", 0.056, 0.0, 6, "box"),
    "karaoke": Template("Montserrat-ExtraBold.ttf", 0.068, 0.006, 5, "karaoke"),
    "highlight": Template("ArchivoBlack-Regular.ttf", 0.07, 0.007, 3, "block"),
    "minimal": Template("Inter-Medium.ttf", 0.046, 0.0, 7, "plain"),
}

_font_cache: dict = {}


def _font(name: str, px: int) -> ImageFont.FreeTypeFont:
    key = (name, px)
    if key not in _font_cache:
        _font_cache[key] = ImageFont.truetype(str(config.FONTS_DIR / name), px)
    return _font_cache[key]


def _hex(color: str | None, default):
    if not color or not color.startswith("#") or len(color) != 7:
        return default
    return tuple(int(color[i : i + 2], 16) for i in (1, 3, 5)) + (255,)


def chunk_words(words: list[dict], max_words: int) -> list[list[dict]]:
    """Potong caption di akhir kalimat, jeda > 600 ms, atau batas jumlah kata."""
    chunks, cur = [], []
    for i, w in enumerate(words):
        cur.append(w)
        nxt = words[i + 1] if i + 1 < len(words) else None
        if nxt is None or len(cur) >= max_words or w["w"].endswith((".", "?", "!")) or nxt["s"] - w["e"] > 600:
            chunks.append(cur)
            cur = []
    return chunks


def render_track(words: list[dict], clip_start: int, clip_end: int, size: tuple[int, int], out_dir: Path,
                 template: str = "bold_pop", style: dict | None = None, watermark: bool = False,
                 brand: dict | None = None, credit: str | None = None, channel_mark: str | None = None,
                 mark_style: dict | None = None) -> Path:
    """Tulis PNG + file concat; kembalikan path file concat (durasi = panjang clip)."""
    style = style or {}
    tpl = TEMPLATES.get(template, TEMPLATES["bold_pop"])
    active = _hex(((brand or {}).get("colors") or {}).get("active"), VOLT)
    W, H = size
    out_dir.mkdir(parents=True, exist_ok=True)

    frames: list[tuple[Path, float]] = []
    blank = out_dir / "blank.png"
    _canvas(W, H, watermark, credit, channel_mark, mark_style).save(blank)

    t = clip_start
    for chunk in chunk_words(words, tpl.max_words):
        if chunk[0]["s"] > t:
            frames.append((blank, chunk[0]["s"] - t))
            t = chunk[0]["s"]
        states = range(len(chunk)) if tpl.mode != "plain" else [None]
        for k in states:
            end = chunk[k + 1]["s"] if k is not None and k + 1 < len(chunk) else chunk[-1]["e"]
            start = chunk[k]["s"] if k is not None else chunk[0]["s"]
            start = max(start, t)
            if end <= start:
                continue
            img = _canvas(W, H, watermark, credit, channel_mark, mark_style)
            _draw_chunk(img, chunk, k, tpl, style, active)
            path = out_dir / f"c{len(frames):05d}.png"
            img.save(path, optimize=False, compress_level=1)
            frames.append((path, end - start))
            t = end
    if t < clip_end:
        frames.append((blank, clip_end - t))

    concat = out_dir / "captions.txt"
    lines = ["ffconcat version 1.0"]
    for path, dur_ms in frames:
        lines += [f"file '{path.name}'", f"duration {dur_ms / 1000:.3f}"]
    lines.append(f"file '{frames[-1][0].name}'")  # quirk concat demuxer: frame terakhir diulang
    concat.write_text("\n".join(lines) + "\n")
    return concat


def _canvas(W: int, H: int, watermark: bool, credit: str | None = None, channel_mark: str | None = None,
            mark_style: dict | None = None) -> Image.Image:
    img = Image.new("RGBA", (W, H), (0, 0, 0, 0))
    U = min(W, H)  # ukuran teks mengikuti sisi terpendek: proporsi sama di 9:16, 4:5, 1:1, 16:9
    if credit:
        # Kredit pemilik video asli, kiri atas di zona aman (tidak bertabrakan dengan UI Shorts di kanan/bawah).
        d = ImageDraw.Draw(img)
        f = _font("Inter-Medium.ttf", max(12, int(U * 0.03)))
        text = credit if len(credit) <= 48 else credit[:47] + "…"
        pad = int(U * 0.018)
        x, y = int(W * 0.05), int(H * 0.08)
        tw = d.textlength(text, font=f)
        d.rounded_rectangle((x - pad, y - pad // 2, x + tw + pad, y + f.size + pad), radius=pad, fill=(0, 0, 0, 120))
        d.text((x, y), text, font=f, fill=(255, 255, 255, 235))
    if watermark:
        # FR-RENDER-04: watermark plan Free, di zona aman atas kanan.
        d = ImageDraw.Draw(img)
        f = _font("PlusJakartaSans-ExtraBold.ttf", int(U * 0.04))
        text = "Quicklip"
        tw = d.textlength(text, font=f)
        x, y = W - tw - W * 0.06, H * 0.08
        d.text((x, y), text, font=f, fill=(255, 255, 255, 170), stroke_width=max(1, int(U * 0.003)), stroke_fill=(0, 0, 0, 120))
    if channel_mark:
        _draw_channel_mark(img, channel_mark, mark_style or {}, quicklip_mark=watermark, credit=bool(credit))
    return img


def mark_box(W: int, H: int, tw: float, th: float, position: str, quicklip_mark: bool, credit: bool) -> tuple[int, int]:
    """Posisi kiri-atas watermark channel. Menghindari watermark Quicklip (kanan atas), kredit sumber (kiri atas),
    dan 15% bawah layar yang tertutup UI Shorts."""
    mx = W * 0.06
    left, right, cx = mx, W - tw - mx, (W - tw) / 2
    top, bottom, cy = H * 0.08, H * 0.80 - th, (H - th) / 2
    if position == "top_left" and credit:
        top = H * 0.08 + H * 0.045
    if position == "top_right" and quicklip_mark:
        top = H * 0.08 + H * 0.045
    x, y = {
        "top_left": (left, top), "top_right": (right, top), "center": (cx, cy),
        "bottom_left": (left, bottom), "bottom_right": (right, bottom),
    }.get(position, (right, top))
    return int(x), int(y)


def _draw_channel_mark(img: Image.Image, text: str, style: dict, quicklip_mark: bool, credit: bool) -> None:
    W, H = img.size
    U = min(W, H)
    size = max(2.0, min(10.0, float(style.get("size", 4))))          # % sisi terpendek (= lebar pada 9:16)
    alpha = int(255 * max(10, min(100, int(style.get("opacity", 80)))) / 100)
    f = _font("PlusJakartaSans-ExtraBold.ttf", max(10, int(U * size / 100)))
    d = ImageDraw.Draw(img)
    text = text[:40]
    l, t, r, b = d.textbbox((0, 0), text, font=f)
    x, y = mark_box(W, H, r - l, b - t, style.get("position", "top_right"), quicklip_mark, credit)
    d.text((x - l, y - t), text, font=f, fill=(255, 255, 255, alpha),
           stroke_width=max(1, int(U * 0.003)), stroke_fill=(0, 0, 0, int(alpha * 0.6)))


def _draw_chunk(img: Image.Image, chunk: list[dict], active_i, tpl: Template, style: dict, active_color) -> None:
    W, H = img.size
    d = ImageDraw.Draw(img)
    U = min(W, H)
    px = int(U * tpl.size)
    font = _font(tpl.font, px)
    big = _font(tpl.font, int(px * 1.08))
    stroke = int(U * tpl.stroke)
    texts = [w["w"].upper() if style.get("uppercase") else w["w"] for w in chunk]
    space = d.textlength(" ", font=font)

    # Bungkus ke beberapa baris, maksimal 86% lebar frame.
    max_w = W * 0.86
    lines, cur, cur_w = [], [], 0.0
    for i, text in enumerate(texts):
        tw = d.textlength(text, font=big if i == active_i else font)
        if cur and cur_w + space + tw > max_w:
            lines.append(cur); cur, cur_w = [], 0.0
        cur_w += (space if cur else 0) + tw
        cur.append((i, text, tw))
    if cur:
        lines.append(cur)

    line_h = int(px * 1.22)
    block_h = line_h * len(lines)
    pos = style.get("position", "bottom")
    center_y = {"top": H * 0.24, "middle": H * 0.5, "bottom": H * 0.70}.get(pos, H * 0.70)
    y = int(center_y - block_h / 2)

    if tpl.mode == "box":
        widest = max(sum(tw for _, _, tw in ln) + space * (len(ln) - 1) for ln in lines)
        pad = px * 0.45
        d.rounded_rectangle(
            [(W - widest) / 2 - pad, y - pad * 0.6, (W + widest) / 2 + pad, y + block_h + pad * 0.3],
            radius=int(px * 0.4), fill=(11, 14, 20, 178),
        )

    for ln in lines:
        lw = sum(tw for _, _, tw in ln) + space * (len(ln) - 1)
        x = (W - lw) / 2
        for i, text, tw in ln:
            is_active = i == active_i
            f = big if is_active and tpl.mode == "pop" else font
            dy = -int(px * 0.04) if f is big else 0
            fill = WHITE
            if tpl.mode == "pop" and is_active:
                fill = active_color
            elif tpl.mode == "box" and is_active:
                fill = active_color
            elif tpl.mode == "karaoke":
                fill = WHITE if active_i is not None and i <= active_i else GREY
            elif tpl.mode == "block" and is_active:
                bx = int(px * 0.14)
                d.rounded_rectangle([x - bx, y - int(px * 0.06), x + tw + bx, y + int(px * 1.12)], radius=int(px * 0.16), fill=active_color)
                fill = INK
            kwargs = {}
            if stroke and not (tpl.mode == "block" and is_active):
                kwargs = {"stroke_width": stroke, "stroke_fill": (0, 0, 0, 255)}
            elif tpl.mode == "plain":
                d.text((x + 2, y + dy + 2), text, font=f, fill=(0, 0, 0, 140))
            d.text((x, y + dy), text, font=f, fill=fill, **kwargs)
            x += tw + space
        y += line_h
