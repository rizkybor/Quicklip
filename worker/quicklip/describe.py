"""Deskripsi otomatis per clip.

Server sudah mengisi deskripsi dari template (instan, tanpa AI). Job ini meminta Claude menulis ulang
mengikuti gaya template yang sama. Bila Claude tidak tersambung atau gagal, deskripsi template tetap
dipakai dan alasannya dicatat."""

import logging

from . import api, llm

log = logging.getLogger("quicklip.describe")


def handle_describe(clip_id: str, template: str) -> None:
    try:
        ctx = api.clip_context(clip_id)
        out = llm.describe_clip(ctx, template or "{ringkasan}\n\n{hashtag}")
        tags = [t for t in out.get("hashtags") or [] if t.strip() and t.lower().lstrip("#") != "shorts"][:5]
        api.clip_event(clip_id, "described", description=out["description"].strip()[:4500],
                       summary=str(out.get("summary") or "").strip()[:600] or None, hashtags=tags)
    except llm.LLMError as e:
        api.clip_event(clip_id, "describe_failed", error=f"Memakai template: {e}")
    except Exception:  # noqa: BLE001
        log.exception("deskripsi otomatis clip %s gagal", clip_id)
        api.clip_event(clip_id, "describe_failed", error="AI tidak bisa dihubungi; deskripsi diisi dari template.")
