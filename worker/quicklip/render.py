"""Ingest (proxy 480p, audio 16 kHz, thumbnail) dan render clip 9:16 (preview & final)."""
import shutil
import tempfile
from pathlib import Path
from typing import Callable, Optional

from . import ffmpeg
from .captions import render_track


def ingest(src: Path, out_dir: Path, duration: float, on_progress: Optional[Callable[[float], None]] = None) -> dict:
    out_dir.mkdir(parents=True, exist_ok=True)
    proxy, audio, thumb = out_dir / "proxy.mp4", out_dir / "audio.wav", out_dir / "thumb.jpg"

    if not proxy.exists():
        tmp = out_dir / "proxy.tmp.mp4"
        ffmpeg.run(
            ["-i", str(src), "-vf", "scale=-2:480,fps=30", "-c:v", "libx264", "-preset", "veryfast", "-crf", "27",
             "-g", "30", "-c:a", "aac", "-b:a", "96k", "-ac", "2", "-movflags", "+faststart", str(tmp)],
            duration, lambda p: on_progress and on_progress(p * 0.85),
        )
        tmp.rename(proxy)
    if not audio.exists():
        ffmpeg.run(["-i", str(src), "-vn", "-ac", "1", "-ar", "16000", "-c:a", "pcm_s16le", str(audio)])
    if on_progress:
        on_progress(0.95)
    if not thumb.exists():
        ffmpeg.run(["-ss", f"{max(0.0, duration * 0.1):.2f}", "-i", str(proxy), "-frames:v", "1", "-q:v", "4", str(thumb)])
    return {"proxy": proxy, "audio": audio, "thumb": thumb}


def _even(v: float) -> int:
    return max(2, int(v) // 2 * 2)


def _clamp(v, lo: float, hi: float, default: float) -> float:
    try:
        return max(lo, min(hi, float(v)))
    except (TypeError, ValueError):
        return default


def crop_box(w: int, h: int, cx: float, cy: float = 0.5, zoom: float = 1.0,
             aspect: float = 9 / 16) -> tuple[int, int, int, int]:
    """Area sumber yang dipakai mode "isi layar" (memenuhi bingkai keluaran; aspect = lebar/tinggi keluaran).

    cx/cy = posisi (0 = kiri/atas, 0,5 = tengah, 1 = kanan/bawah), semantik sama dengan CSS
    object-position di editor. zoom 1–3 memperbesar (area crop mengecil)."""
    z = _clamp(zoom, 1, 3, 1)
    cw0 = min(w, h * aspect)
    cw = _even(cw0 / z)
    ch = _even(min(h, cw / aspect))
    x = int(_clamp(cx, 0, 1, 0.5) * (w - cw)) // 2 * 2
    y = int(_clamp(cy, 0, 1, 0.5) * (h - ch)) // 2 * 2
    return cw, ch, x, y


def fit_box(w: int, h: int, W: int, H: int, cx: float, cy: float, zoom: float) -> tuple[int, int, int, int, int, int]:
    """Mode "seluruh frame": video selebar layar (zoom 1) atau diperbesar sampai 3×.

    Hasil: area sumber (cw, ch, x, y), tinggi video di layar (fh) dan posisi atasnya (top).
    Rumus sama dengan pratinjau editor: elemen video selebar W×zoom, digeser cx/cy."""
    z = _clamp(zoom, 1, 3, 1)
    s = W * z / w  # piksel keluaran per piksel sumber
    cw = _even(w / z)
    ch = _even(min(h, H / s))
    x = int(_clamp(cx, 0, 1, 0.5) * (w - cw)) // 2 * 2
    y = int(_clamp(cy, 0, 1, 0.5) * (h - ch)) // 2 * 2
    # Sudah setinggi layar → pas H (tanpa sisa garis latar akibat pembulatan genap).
    fh = H if h * s >= H else min(H, _even(ch * s))
    top = int(_clamp(cy, 0, 1, 0.5) * (H - fh)) // 2 * 2
    return cw, ch, x, y, fh, top


# Filter warna video (crop.filter). Setara efek foto thumbnail (cover.apply_effect).
COLOR_FILTERS = {
    "vivid": "eq=saturation=1.35:contrast=1.1,unsharp=5:5:0.6",
    "cinematic": ("eq=contrast=1.1:saturation=0.9,"
                  "colorbalance=rs=-0.1:gs=-0.02:bs=0.1:rh=0.1:gh=0.03:bh=-0.08,vignette=PI/5"),
    "dramatic": "eq=contrast=1.3:saturation=0.8:brightness=-0.04,unsharp=5:5:0.8,vignette=PI/4",
    "mono": "hue=s=0,eq=contrast=1.2,vignette=PI/6",
}


def color_filter(name: str | None, W: int, H: int) -> str | None:
    """Rantai filter dari label [v0] ke [v]; None = tanpa filter."""
    if name in COLOR_FILTERS:
        return f"[v0]{COLOR_FILTERS[name]}[v]"
    if name == "glow":
        # Bloom: versi blur yang sedikit lebih terang digabung "screen" (di RGB supaya warna tidak bergeser).
        sigma = max(4, round(min(W, H) * 0.02))
        return (f"[v0]format=gbrp,split[ga][gb];[gb]gblur=sigma={sigma},eq=brightness=0.05[gg];"
                f"[ga][gg]blend=all_mode=screen:all_opacity=0.45,eq=saturation=1.1,format=yuv420p[v]")
    return None


def video_filter(crop: dict, src_w: int, src_h: int, W: int, H: int) -> str:
    """Bingkai (_frame_filter) + filter warna opsional crop["filter"], berlabel keluaran [v]."""
    graph = _frame_filter(crop, src_w, src_h, W, H)
    color = color_filter(crop.get("filter"), W, H)
    if not color:
        return graph
    return graph[: -len("[v]")] + "[v0];" + color


def _frame_filter(crop: dict, src_w: int, src_h: int, W: int, H: int) -> str:
    """Filter ffmpeg untuk mengubah video sumber ke bingkai keluaran W×H, berlabel keluaran [v].

    mode "fit": seluruh frame (mis. lapangan sepak bola), latar = versi crop yang di-blur atau hitam.
    mode lain: portrait penuh (crop), bisa digeser (x, y) dan di-zoom."""
    cx, cy, zoom = crop.get("x", 0.5), crop.get("y", 0.5), crop.get("zoom", 1)
    if crop.get("mode") == "fit":
        cw, ch, x, y, fh, top = fit_box(src_w, src_h, W, H, cx, cy, zoom)
        fg = f"crop={cw}:{ch}:{x}:{y},scale={W}:{fh}:flags=lanczos"
        if fh >= H:
            return f"[0:v]{fg},fps=30,setsar=1[v]"
        if crop.get("bg") == "black":
            return f"[0:v]{fg},pad={W}:{H}:0:{top}:black,fps=30,setsar=1[v]"
        bw, bh, bx, by = crop_box(src_w, src_h, cx, aspect=W / H)
        return (
            f"[0:v]split=2[bgsrc][fgsrc];"
            f"[bgsrc]crop={bw}:{bh}:{bx}:{by},scale={W // 4}:{H // 4},gblur=sigma=12,scale={W}:{H},eq=brightness=-0.12[bg];"
            f"[fgsrc]{fg}[fg];"
            f"[bg][fg]overlay=0:{top},fps=30,setsar=1[v]"
        )
    cw, ch, x, y = crop_box(src_w, src_h, cx, cy, zoom, aspect=W / H)
    return f"[0:v]crop={cw}:{ch}:{x}:{y},scale={W}:{H}:flags=lanczos,fps=30,setsar=1[v]"


# Bingkai default clip baru: seluruh frame di tengah, latar blur.
DEFAULT_CROP = {"mode": "fit", "x": 0.5, "y": 0.5, "zoom": 1, "bg": "blur"}

# Format keluaran per platform. Plan menentukan kualitas maksimum (sisi terpendek), bukan rasio.
OUTPUT_DEFAULT = (1080, 1920)


def output_size(output: dict | None, final: bool, max_height: int) -> tuple[int, int]:
    """Resolusi render: ukuran target clip (preset/custom), diperkecil sesuai plan untuk final
    (sisi terpendek maks 1080 / 720 untuk plan Free) dan ke sisi terpanjang 960 untuk preview."""
    try:
        w, h = int(output["width"]), int(output["height"])  # type: ignore[index]
    except (TypeError, KeyError, ValueError):
        w, h = OUTPUT_DEFAULT
    w, h = max(240, min(3840, w)), max(240, min(3840, h))
    if final:
        cap = 1080 if max_height >= 1920 else 720
        k = min(1.0, cap / min(w, h))
    else:
        k = min(1.0, 960 / max(w, h))
    return _even(w * k), _even(h * k)


def video_codec_args(W: int, H: int, preview: bool) -> list[str]:
    """Argumen encoder H.264. Final: preset slow + CRF 23 + aq-mode 3 (bitrate dipusatkan ke area
    yang terlihat mata, mis. wajah & teks, bukan langit/latar blur) — diukur ~22% lebih kecil dari
    setelan lama (medium, CRF 20) dengan VMAF tetap ~96 (tidak terbedakan). maxrate (≈8 Mbps untuk
    1080×1920, diskalakan menurut jumlah piksel) mencegah lonjakan file di adegan ramai.
    Tetap H.264 High agar bisa diputar di semua browser/perangkat & diterima semua platform."""
    if preview:
        return ["-c:v", "libx264", "-preset", "veryfast", "-crf", "26", "-pix_fmt", "yuv420p"]
    scale = (W * H) / (1080 * 1920)
    maxrate = max(3000, round(8000 * scale))
    return ["-c:v", "libx264", "-preset", "slow", "-crf", "23", "-profile:v", "high", "-pix_fmt", "yuv420p",
            "-x264-params", "aq-mode=3", "-maxrate", f"{maxrate}k", "-bufsize", f"{maxrate * 2}k"]


def audio_mix(duration: float, has_source_audio: bool, source_volume: int = 100,
              music: dict | None = None, source_channels: int = 2,
              dub: dict | None = None, dub_index: int = 2) -> tuple[str | None, str | None]:
    """Filter audio + label output. Musik = input ke-2 (sudah di-loop & di-seek di argumen input).

    Volume dalam persen (0–100) → gain linear. Musik diberi fade-in 0,5 dtk dan fade-out 1,5 dtk
    supaya tidak terpotong kasar di ujung clip. (None, "0:a?") = salin audio asli apa adanya.
    """
    sv = max(0, min(100, int(source_volume))) / 100
    if dub:
        return _mix_with_dub(duration, has_source_audio, sv, music, source_channels, dub, dub_index)
    if not music:
        if not has_source_audio:
            return None, None
        if sv == 1:
            return None, "0:a?"
        return f"[0:a]volume={sv:.2f}[a]", "[a]"
    mv = max(0, min(100, int(music.get("volume", 25)))) / 100
    fade_out = min(1.5, duration / 3)
    bg = (f"[2:a]atrim=0:{duration:.3f},asetpts=PTS-STARTPTS,aresample=48000,aformat=channel_layouts=stereo,"
          f"volume={mv:.2f},afade=t=in:d={min(0.5, duration / 4):.2f},"
          f"afade=t=out:st={max(0.0, duration - fade_out):.3f}:d={fade_out:.2f}")
    if not has_source_audio or sv == 0:
        return bg + "[a]", "[a]"
    return (bg + "[m];"
            # mono → stereo lewat pan (bukan aformat, yang menurunkan level 3 dB)
            f"[0:a]aresample=48000,{'pan=stereo|c0=c0|c1=c0' if source_channels == 1 else 'aformat=channel_layouts=stereo'},"
            f"volume={sv:.2f}[s];"
            "[s][m]amix=inputs=2:duration=first:normalize=0[a]"), "[a]"


def remap_words(words: list[dict], segments: list[dict]) -> list[dict]:
    """Waktu kata di video sumber → waktu di clip gabungan (potongan disambung berurutan).
    Kata yang tidak masuk potongan mana pun dibuang."""
    out, offset = [], 0
    for seg in segments:
        s0, s1 = seg["start_ms"], seg["end_ms"]
        for w in words:
            if w["s"] >= s0 and w["e"] <= s1:
                out.append({**w, "s": offset + w["s"] - s0, "e": offset + w["e"] - s0})
        offset += s1 - s0
    return out


def join_segments(src: Path, segments: list[dict], out: Path, has_audio: bool) -> Path:
    """Sambung beberapa potongan video sumber jadi satu file perantara berkualitas tinggi.
    Tiap potongan di-seek lewat input (-ss sebelum -i) supaya tidak men-decode dari awal video.
    Audio diberi fade 30 ms di setiap sambungan agar tidak ada bunyi 'klik'."""
    inputs, chains, labels = [], [], []
    for i, seg in enumerate(segments):
        d = (seg["end_ms"] - seg["start_ms"]) / 1000
        inputs += ["-ss", f"{seg['start_ms'] / 1000:.3f}", "-t", f"{d:.3f}", "-i", str(src)]
        chains.append(f"[{i}:v]setpts=PTS-STARTPTS,fps=30,format=yuv420p[v{i}]")
        labels.append(f"[v{i}]")
        if has_audio:
            fade = min(0.03, d / 4)
            chains.append(f"[{i}:a]asetpts=PTS-STARTPTS,aresample=48000,afade=t=in:d={fade:.3f},"
                          f"afade=t=out:st={max(0.0, d - fade):.3f}:d={fade:.3f}[a{i}]")
            labels.append(f"[a{i}]")
    n = len(segments)
    graph = ";".join(chains) + ";" + "".join(labels) + f"concat=n={n}:v=1:a={1 if has_audio else 0}[v]" + ("[a]" if has_audio else "")
    total = sum(s["end_ms"] - s["start_ms"] for s in segments) / 1000
    ffmpeg.run([*inputs, "-filter_complex", graph, "-map", "[v]", *(["-map", "[a]", "-c:a", "pcm_s16le"] if has_audio else []),
                "-c:v", "libx264", "-preset", "ultrafast", "-crf", "12", str(out)], total)
    return out


def _music_chain(duration: float, music: dict) -> str:
    mv = max(0, min(100, int(music.get("volume", 25)))) / 100
    fade_out = min(1.5, duration / 3)
    return (f"[2:a]atrim=0:{duration:.3f},asetpts=PTS-STARTPTS,aresample=48000,aformat=channel_layouts=stereo,"
            f"volume={mv:.2f},afade=t=in:d={min(0.5, duration / 4):.2f},"
            f"afade=t=out:st={max(0.0, duration - fade_out):.3f}:d={fade_out:.2f}")


def _mix_with_dub(duration: float, has_source_audio: bool, sv: float, music: dict | None,
                  source_channels: int, dub: dict, dub_index: int) -> tuple[str, str]:
    """Dubbing di atas suara asli yang dikecilkan (+ backsound opsional).
    Rekaman digeser ke posisi mulai dubbing (adelay) dan dipotong di akhir clip."""
    parts, labels = [], []
    duck = sv * max(0, min(100, int(dub.get("source_volume", 15)))) / 100
    if has_source_audio and duck > 0:
        layout = "pan=stereo|c0=c0|c1=c0" if source_channels == 1 else "aformat=channel_layouts=stereo"
        parts.append(f"[0:a]aresample=48000,{layout},volume={duck:.2f}[s]")
        labels.append("[s]")
    if music:
        parts.append(_music_chain(duration, music) + "[m]")
        labels.append("[m]")
    delay = max(0, int(dub.get("offset_ms", 0)))
    parts.append(f"[{dub_index}:a]aresample=48000,aformat=channel_layouts=stereo,adelay={delay}:all=1,"
                 f"atrim=0:{duration:.3f},asetpts=PTS-STARTPTS[d]")
    labels.append("[d]")
    if len(labels) == 1:
        return parts[0][:-3] + "[a]", "[a]"
    return ";".join(parts) + ";" + "".join(labels) + f"amix=inputs={len(labels)}:duration=longest:normalize=0[a]", "[a]"


def render_clip(src: Path, out: Path, start_ms: int, end_ms: int, words: list[dict], *, size: tuple[int, int],
                template: str, style: dict, crop: dict, watermark: bool, brand: dict | None,
                preview: bool, credit: str | None = None, channel_mark: str | None = None,
                mark_style: dict | None = None, music: dict | None = None, music_path: Path | None = None,
                source_volume: int = 100, segments: list[dict] | None = None,
                dub: dict | None = None, dub_path: Path | None = None,
                cover_path: Path | None = None, cover_ms: int = 0,
                on_progress: Optional[Callable[[float], None]] = None) -> dict:
    work = Path(tempfile.mkdtemp(prefix="ql-render-"))
    try:
        if segments and len(segments) > 1:
            # Clip gabungan: sambung potongan dulu, lalu render seperti clip biasa dari detik 0.
            src = join_segments(src, segments, work / "joined.mkv", ffmpeg.probe(src).get("has_audio", True))
            words = remap_words(words, segments)
            start_ms, end_ms = 0, sum(s["end_ms"] - s["start_ms"] for s in segments)
        info = ffmpeg.probe(src)
        W, H = size
        duration = (end_ms - start_ms) / 1000
        concat = render_track(words, start_ms, end_ms, (W, H), work / "cap", template, style, watermark, brand, credit, channel_mark, mark_style)
        out.parent.mkdir(parents=True, exist_ok=True)
        tmp = out.with_suffix(".tmp.mp4")
        vf = (
            video_filter(crop, info["width"], info["height"], W, H) + ";"
            f"[1:v]format=rgba,fps=30[c];[v][c]overlay=0:0:shortest=0:eof_action=pass,format=yuv420p[o]"
        )
        use_music = music if (music and music_path and music_path.exists()) else None
        use_dub = dub if (dub and dub_path and dub_path.exists()) else None
        af, a_out = audio_mix(duration, info.get("has_audio", True), source_volume, use_music, info.get("audio_channels", 2),
                              dub=use_dub, dub_index=3 if use_music else 2)
        music_in = (["-stream_loop", "-1", "-ss", f"{use_music.get('offset_ms', 0) / 1000:.3f}", "-i", str(music_path)]
                    if use_music else [])
        if use_dub:
            music_in += ["-i", str(dub_path)]
        if cover_path and cover_path.exists() and cover_ms > 0:
            # Thumbnail menutupi awal video selama cover_ms (durasi & audio clip tidak berubah).
            ci = 2 + (1 if use_music else 0) + (1 if use_dub else 0)
            music_in += ["-loop", "1", "-t", f"{duration:.3f}", "-i", str(cover_path)]
            vf = vf.replace(",format=yuv420p[o]", "[o0]") + (
                f";[{ci}:v]scale={W}:{H}:force_original_aspect_ratio=increase,crop={W}:{H},setsar=1,fps=30[cv];"
                f"[o0][cv]overlay=0:0:enable='lt(t,{cover_ms / 1000:.3f})':eof_action=pass,format=yuv420p[o]")
        ffmpeg.run(
            ["-ss", f"{start_ms / 1000:.3f}", "-t", f"{duration:.3f}", "-i", str(src),
             "-f", "concat", "-safe", "0", "-i", str(concat), *music_in,
             "-filter_complex", vf + (";" + af if af else ""), "-map", "[o]", *(["-map", a_out] if a_out else []),
             *video_codec_args(W, H, preview),
             "-r", "30", "-c:a", "aac", "-b:a", "128k" if not preview else "96k", "-ar", "48000",
             "-t", f"{duration:.3f}", "-movflags", "+faststart", str(tmp)],
            duration, on_progress,
        )
        tmp.rename(out)
        thumb = out.with_name(out.stem + ".jpg")
        ffmpeg.run(["-ss", f"{min(1.5, duration / 3):.2f}", "-i", str(out), "-frames:v", "1", "-q:v", "4", str(thumb)])
        return {"video": out, "thumb": thumb}
    finally:
        shutil.rmtree(work, ignore_errors=True)
