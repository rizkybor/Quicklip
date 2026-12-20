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


def crop_box(w: int, h: int, cx: float) -> tuple[int, int, int, int]:
    """Crop 9:16 dengan posisi horizontal cx (0 = kiri, 0,5 = tengah, 1 = kanan), semantik sama
    dengan CSS object-position di editor. Fallback face-tracking: tengah."""
    cw = min(w, int(h * 9 / 16)) // 2 * 2
    ch = min(h, int(cw * 16 / 9)) // 2 * 2
    x = int(max(0.0, min(1.0, cx)) * (w - cw)) // 2 * 2
    y = (h - ch) // 2 // 2 * 2
    return cw, ch, x, y


def video_filter(crop: dict, src_w: int, src_h: int, W: int, H: int) -> str:
    """Filter ffmpeg untuk mengubah video sumber jadi 9:16, berlabel keluaran [v].
    mode "fit": seluruh frame (mis. lapangan sepak bola) di tengah, latar = versi crop yang di-blur."""
    cw, ch, x, y = crop_box(src_w, src_h, float(crop.get("x", 0.5)))
    if crop.get("mode") == "fit":
        return (
            f"[0:v]split=2[bgsrc][fgsrc];"
            f"[bgsrc]crop={cw}:{ch}:{x}:{y},scale={W // 4}:{H // 4},gblur=sigma=12,scale={W}:{H},eq=brightness=-0.12[bg];"
            f"[fgsrc]scale={W}:-2:flags=lanczos[fg];"
            f"[bg][fg]overlay=0:(main_h-overlay_h)/2,fps=30,setsar=1[v]"
        )
    return f"[0:v]crop={cw}:{ch}:{x}:{y},scale={W}:{H}:flags=lanczos,fps=30,setsar=1[v]"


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


def render_clip(src: Path, out: Path, start_ms: int, end_ms: int, words: list[dict], *, height: int,
                template: str, style: dict, crop: dict, watermark: bool, brand: dict | None,
                preview: bool, credit: str | None = None, channel_mark: str | None = None,
                mark_style: dict | None = None, music: dict | None = None, music_path: Path | None = None,
                source_volume: int = 100, segments: list[dict] | None = None,
                dub: dict | None = None, dub_path: Path | None = None,
                on_progress: Optional[Callable[[float], None]] = None) -> dict:
    work = Path(tempfile.mkdtemp(prefix="ql-render-"))
    try:
        if segments and len(segments) > 1:
            # Clip gabungan: sambung potongan dulu, lalu render seperti clip biasa dari detik 0.
            src = join_segments(src, segments, work / "joined.mkv", ffmpeg.probe(src).get("has_audio", True))
            words = remap_words(words, segments)
            start_ms, end_ms = 0, sum(s["end_ms"] - s["start_ms"] for s in segments)
        info = ffmpeg.probe(src)
        W, H = (height * 9 // 16) // 2 * 2, height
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
        ffmpeg.run(
            ["-ss", f"{start_ms / 1000:.3f}", "-t", f"{duration:.3f}", "-i", str(src),
             "-f", "concat", "-safe", "0", "-i", str(concat), *music_in,
             "-filter_complex", vf + (";" + af if af else ""), "-map", "[o]", *(["-map", a_out] if a_out else []),
             "-c:v", "libx264", "-preset", "veryfast" if preview else "medium", "-crf", "26" if preview else "20",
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
