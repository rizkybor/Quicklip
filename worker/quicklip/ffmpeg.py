import json
import subprocess
from pathlib import Path
from typing import Callable, Optional

from . import config


class FFmpegError(RuntimeError):
    pass


def probe(path: Path) -> dict:
    out = subprocess.run(
        [config.FFPROBE, "-v", "error", "-print_format", "json", "-show_format", "-show_streams", str(path)],
        capture_output=True, text=True, timeout=60,
    )
    if out.returncode != 0:
        raise FFmpegError(out.stderr.strip()[:500])
    data = json.loads(out.stdout)
    video = next((s for s in data.get("streams", []) if s.get("codec_type") == "video"), {})
    return {
        "has_audio": any(s.get("codec_type") == "audio" for s in data.get("streams", [])),
        "audio_channels": next((int(s.get("channels") or 0) for s in data.get("streams", []) if s.get("codec_type") == "audio"), 0),
        "duration": float(data.get("format", {}).get("duration", 0)),
        "width": int(video.get("width", 0)),
        "height": int(video.get("height", 0)),
    }


def run(args: list[str], duration: float = 0, on_progress: Optional[Callable[[float], None]] = None) -> None:
    """Jalankan ffmpeg dengan laporan progress (0–1) dari -progress pipe:1."""
    cmd = [config.FFMPEG, "-hide_banner", "-nostdin", "-y", "-loglevel", "error", "-progress", "pipe:1", *args]
    proc = subprocess.Popen(cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
    assert proc.stdout is not None
    for line in proc.stdout:
        if on_progress and duration > 0 and line.startswith("out_time_us="):
            try:
                on_progress(min(1.0, int(line.split("=")[1]) / 1e6 / duration))
            except ValueError:
                pass
    stderr = proc.stderr.read() if proc.stderr else ""
    if proc.wait() != 0:
        raise FFmpegError(stderr.strip()[-800:] or "ffmpeg gagal")
