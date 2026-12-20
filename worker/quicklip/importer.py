"""Import video dari link YouTube (FR-INGEST-02) memakai yt-dlp.

Alur: ambil metadata tanpa mengunduh → kirim ke Laravel ("meta"), yang memutuskan boleh/tidak
(kepemilikan channel, durasi, live) → unduh maks 1080p ke storage_key → "imported".
Laravel lalu memvalidasi file dengan ffprobe, sama seperti upload biasa.
"""
import logging
import shutil
import time
from pathlib import Path

import requests
import yt_dlp
from yt_dlp.utils import DownloadError

from . import api, config

log = logging.getLogger("quicklip.importer")

FORMAT = (
    "bv*[height<=1080][ext=mp4]+ba[ext=m4a]/"
    "bv*[height<=1080]+ba/"
    "b[height<=1080]/b"
)


class ImportRejected(Exception):
    pass


def _base_opts() -> dict:
    opts = {
        "quiet": True,
        "noprogress": True,
        "no_warnings": True,
        "noplaylist": True,
        "socket_timeout": 30,
        "retries": 5,
        "fragment_retries": 5,
        "ffmpeg_location": shutil.which(config.FFMPEG) or config.FFMPEG,
    }
    if config.YTDLP_JS_RUNTIME:
        opts["js_runtimes"] = {config.YTDLP_JS_RUNTIME: {}}
    if config.YTDLP_COOKIES:
        opts["cookiefile"] = config.YTDLP_COOKIES
    return opts


def handle_import(video_id: str) -> None:
    try:
        _import(video_id)
    except ImportRejected:
        pass  # Laravel sudah menandai gagal dengan pesan yang jelas
    except requests.HTTPError as e:
        if e.response is not None and e.response.status_code in (404, 409):
            log.info("import %s dibatalkan (video dihapus / tidak aktif)", video_id)
            return
        raise
    except Exception as e:  # noqa: BLE001
        log.exception("import %s gagal", video_id)
        _fail(video_id, _friendly(e))


def _import(video_id: str) -> None:
    ctx = api.import_context(video_id)
    video = ctx["video"]
    if video["status"] != "importing":
        return
    url = video["source_url"]
    dest = Path(ctx["media_root"]) / video["storage_key"]
    dest.parent.mkdir(parents=True, exist_ok=True)

    # 1. metadata saja, lalu minta keputusan Laravel sebelum mengunduh apa pun
    with yt_dlp.YoutubeDL(_base_opts()) as ydl:
        info = ydl.extract_info(url, download=False)
    res = api.import_event(
        video_id, "meta",
        title=(info.get("title") or f"Video YouTube {video['source_ref']}")[:300],
        channel_id=info.get("channel_id"),
        channel_title=(info.get("channel") or info.get("uploader") or "")[:200] or None,
        duration_sec=int(info.get("duration") or 0),
        is_live=info.get("live_status") in ("is_live", "is_upcoming"),
    )
    if not res.get("ok"):
        raise ImportRejected(res.get("error"))

    # 2. unduh ke file sementara, rename setelah selesai supaya tidak ada file setengah jadi
    tmp_base = dest.with_name("download")
    last = {"t": 0.0}

    def hook(d):
        if d.get("status") != "downloading":
            return
        now = time.monotonic()
        if now - last["t"] < 1.5:
            return
        last["t"] = now
        total = d.get("total_bytes") or d.get("total_bytes_estimate") or 0
        if total and total > ctx["max_bytes"]:
            raise DownloadError("File di YouTube lebih besar dari batas 2 GB.")
        try:
            api.import_event(video_id, "progress", downloaded=int(d.get("downloaded_bytes") or 0), total=int(total))
        except requests.HTTPError as e:
            if e.response is not None and e.response.status_code in (404, 409):
                raise DownloadError("Import dibatalkan.") from e

    opts = _base_opts() | {
        "format": FORMAT,
        "merge_output_format": "mp4",
        "outtmpl": str(tmp_base) + ".%(ext)s",
        "progress_hooks": [hook],
        "overwrites": True,
    }
    with yt_dlp.YoutubeDL(opts) as ydl:
        info = ydl.extract_info(url, download=True)
        out = Path(ydl.prepare_filename(info)).with_suffix(".mp4")
    if not out.exists():
        candidates = sorted(dest.parent.glob("download.*"))
        out = candidates[0] if candidates else out
    if not out.exists():
        raise RuntimeError("yt-dlp selesai tanpa menghasilkan file.")
    out.replace(dest)
    for leftover in dest.parent.glob("download.*"):
        leftover.unlink(missing_ok=True)

    res = api.import_event(video_id, "imported")
    log.info("import %s selesai: %s", video_id, res)


def _fail(video_id: str, error: str) -> None:
    try:
        api.import_event(video_id, "failed", error=error[:500])
    except Exception:  # noqa: BLE001
        log.exception("gagal melaporkan error import %s", video_id)


def _friendly(e: Exception) -> str:
    msg = str(e)
    low = msg.lower()
    if "private video" in low:
        return "Video ini privat. Ubah ke Unlisted/Publik dulu, atau unggah filenya langsung."
    if "sign in to confirm your age" in low or "age-restricted" in low:
        return "Video dibatasi usia sehingga tidak bisa diimpor. Unggah filenya langsung."
    if "sign in to confirm you" in low or "bot" in low:
        return "YouTube menolak unduhan dari server ini. Coba lagi nanti atau unggah filenya langsung."
    if "video unavailable" in low or "not available" in low:
        return "Video tidak tersedia (dihapus, diblokir di wilayah ini, atau link salah)."
    if "members-only" in low or "join this channel" in low:
        return "Video khusus member channel tidak bisa diimpor."
    if "2 gb" in low:
        return "File di YouTube lebih besar dari batas 2 GB."
    return "Gagal mengimpor dari YouTube: " + msg.replace("ERROR: ", "")[:300]
