"""Dubbing manual: kreator mengunggah rekaman suara untuk sebuah clip.

Rekaman ditranskripsi (Whisper, timestamp per kata) supaya caption mengikuti apa yang diucapkan
di dubbing. Bila rekaman bukan Bahasa Indonesia, teksnya diterjemahkan otomatis (satu panggilan
Claude) dan caption memakai terjemahan. Waktu kata relatif terhadap awal rekaman; Laravel
menggesernya sesuai posisi mulai dubbing di clip.
"""
import logging
import tempfile
from pathlib import Path

from . import api, ffmpeg, llm
from .transcribe import transcribe
from .translate import translate_clips

log = logging.getLogger("quicklip.dub")


class DubError(RuntimeError):
    pass


def transcribe_dub(path: Path, language: str | None, title: str | None, seed: str,
                   vocabulary: list[str] | None = None) -> dict:
    """Rekaman apa pun (mp3/m4a/webm/…) → WAV 16 kHz mono → transkrip per kata."""
    with tempfile.TemporaryDirectory(prefix="ql-dub-") as d:
        wav = Path(d) / "dub.wav"
        ffmpeg.run(["-i", str(path), "-vn", "-ac", "1", "-ar", "16000", "-c:a", "pcm_s16le", str(wav)])
        duration = ffmpeg.probe(wav)["duration"]
        return transcribe(wav, duration, seed, vocabulary, language or "auto", title=title)


def handle_dub(clip_id: str) -> None:
    try:
        ctx = api.clip_context(clip_id)
        job = ctx.get("dub_job")
        if not job:
            raise DubError("Rekaman dubbing tidak ditemukan.")
        path = Path(ctx["media_root"]) / job["key"]
        if not path.exists():
            raise DubError("File dubbing hilang. Unggah ulang.")

        res = transcribe_dub(path, job.get("language"), ctx.get("title"), clip_id, job.get("vocabulary"))
        words = [{"w": w["w"], "s": w["s"], "e": w["e"], "c": w.get("c", 1)} for w in res["words"]]
        if not words:
            raise DubError("Tidak ada ucapan yang terdengar di rekaman dubbing.")
        language = res.get("language") or "id"

        translated, warning = None, None
        if language != "id":
            try:
                translated = translate_clips([words], language, ctx.get("title"))[0]
            except llm.LLMError as e:
                warning = f"Terjemahan otomatis gagal, caption memakai bahasa rekaman. {e}"[:300]
        api.clip_event(clip_id, "dub_transcribed", language=language, words=words,
                       translated_words=translated, warning=warning)
    except DubError as e:
        api.clip_event(clip_id, "dub_failed", error=str(e))
    except Exception:  # noqa: BLE001 - selalu lapor supaya status di editor tidak menggantung
        log.exception("dubbing clip %s gagal", clip_id)
        api.clip_event(clip_id, "dub_failed", error="Rekaman dubbing gagal diproses. Coba unggah ulang.")
