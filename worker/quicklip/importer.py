"""Import video dari link YouTube atau Vidio (FR-INGEST-02) memakai yt-dlp.

Hanya video yang terbuka untuk umum: video Vidio yang dilindungi (Premier, live, DRM, wajib
login/langganan) ditolak dengan pesan yang jelas. Tidak ada cookie/akun yang dipakai untuk Vidio.

Alur: ambil metadata tanpa mengunduh → kirim ke Laravel ("meta"), yang memutuskan boleh/tidak
(durasi, live) → unduh maks 1080p ke storage_key → "imported".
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

AUDIO_RESERVE = 400 * 1024 ** 2  # audio m4a ~128 kbps × 3 jam ≈ 170 MB, plus kelonggaran


def format_for(max_bytes: int) -> str:
    """Kualitas terbaik yang muat di bawah batas: 1080p → 720p → 480p.

    `filesize<?` meloloskan format yang ukurannya tidak diketahui; untuk itu hook unduhan
    tetap menghentikan unduhan bila ternyata melewati batas.
    """
    v = max(max_bytes - AUDIO_RESERVE, 64 * 1024 ** 2)
    parts = []
    for h in (1080, 720, 480):
        parts += [f"bv*[height<={h}][ext=mp4][filesize<?{v}]+ba[ext=m4a]",
                  f"bv*[height<={h}][filesize<?{v}]+ba"]
    parts += [f"b[height<=720][filesize<?{max_bytes}]", f"b[filesize<?{max_bytes}]"]
    return "/".join(parts)


def _gb(n: int) -> str:
    return f"{n / 1024 ** 3:.0f} GB"


class TooLarge(DownloadError):
    pass


class ImportRejected(Exception):
    pass


class ProtectedVideo(Exception):
    """Video dilindungi platform (DRM/langganan/live) — tidak diimpor."""


PLATFORM = {"youtube": "YouTube", "vidio": "Vidio"}
PROTECTED_VIDIO = "Video ini dilindungi oleh Vidio dan tidak bisa diimpor. Gunakan video Vidio yang gratis dan terbuka untuk umum, atau unggah file yang Anda punya haknya."


def check_public(origin: str, info: dict) -> None:
    """Tolak video yang tidak terbuka untuk umum sebelum mengunduh apa pun."""
    if origin != "vidio":
        return
    if info.get("extractor_key") != "Vidio" or info.get("is_live") or info.get("live_status") in ("is_live", "is_upcoming"):
        raise ProtectedVideo(PROTECTED_VIDIO)
    formats = info.get("formats") or ([info] if info.get("url") else [])
    if not formats or all(f.get("has_drm") for f in formats):
        raise ProtectedVideo(PROTECTED_VIDIO)


def _base_opts(origin: str = "youtube") -> dict:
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
    if origin == "vidio":
        # Hanya extractor video Vidio biasa (bukan Premier/Live/generic), tanpa cookie akun.
        opts["allowed_extractors"] = ["Vidio"]
        return opts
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
    except ProtectedVideo as e:
        log.info("import %s ditolak: video dilindungi", video_id)
        _fail(video_id, str(e))
    except Exception as e:  # noqa: BLE001
        message = _friendly(e, _origin.get(video_id, "youtube"))
        if message == PROTECTED_VIDIO:
            log.info("import %s ditolak: video dilindungi (%s)", video_id, str(e)[:160])
        else:
            log.exception("import %s gagal", video_id)
        _fail(video_id, message)
    finally:
        _origin.pop(video_id, None)


_origin: dict[str, str] = {}


def _import(video_id: str) -> None:
    ctx = api.import_context(video_id)
    video = ctx["video"]
    origin = video.get("origin") or "youtube"
    _origin[video_id] = origin
    if video["status"] != "importing":
        return
    url = video["source_url"]
    dest = Path(ctx["media_root"]) / video["storage_key"]
    dest.parent.mkdir(parents=True, exist_ok=True)

    # 1. metadata saja, lalu minta keputusan Laravel sebelum mengunduh apa pun
    with yt_dlp.YoutubeDL(_base_opts(origin)) as ydl:
        info = ydl.extract_info(url, download=False)
    check_public(origin, info)
    res = api.import_event(
        video_id, "meta",
        title=(info.get("title") or f"Video {PLATFORM.get(origin, 'YouTube')} {video['source_ref']}")[:300],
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
            raise TooLarge(f"Video ini lebih besar dari batas {_gb(ctx['max_bytes'])}, bahkan di kualitas terendah. Potong videonya atau unggah file yang lebih kecil.")
        try:
            api.import_event(video_id, "progress", downloaded=int(d.get("downloaded_bytes") or 0), total=int(total))
        except requests.HTTPError as e:
            if e.response is not None and e.response.status_code in (404, 409):
                raise DownloadError("Import dibatalkan.") from e

    opts = _base_opts(origin) | {
        "format": format_for(ctx["max_bytes"]),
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


def _friendly(e: Exception, origin: str = "youtube") -> str:
    msg = str(e)
    low = msg.lower()
    if origin == "vidio":
        if isinstance(e, TooLarge) or "lebih besar dari batas" in low:
            return msg[msg.find("Video ini"):] if "Video ini" in msg else msg
        if any(k in low for k in ("drm", "subscription", "registered users", "login", "premium", "m3u8", "403", "404",
                                  "unsupported url", "geo", "not available")):
            return PROTECTED_VIDIO
        return "Gagal mengimpor dari Vidio: " + msg.replace("ERROR: ", "")[:300]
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
    if isinstance(e, TooLarge) or "lebih besar dari batas" in low:
        return msg[msg.find("Video ini"):] if "Video ini" in msg else msg
    if "requested format is not available" in low:
        return "Tidak ada kualitas video yang muat di bawah batas ukuran. Potong videonya atau unggah file yang lebih kecil."
    return "Gagal mengimpor dari YouTube: " + msg.replace("ERROR: ", "")[:300]
