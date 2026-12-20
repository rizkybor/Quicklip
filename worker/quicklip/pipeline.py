"""Handler pesan stream: clip_job (ingest → transcribe → analyze → refine → render_preview)
dan render_clip (preview/final on-demand). Tiap tahap idempotent: cek output dulu sebelum kerja ulang."""
import json
import logging
import time
from pathlib import Path

from . import api, config
from .analyze import Candidate, find_candidates, metadata
from .llm import LLMError
from .render import DEFAULT_CROP, ingest, output_size, render_clip
from .transcribe import transcribe

log = logging.getLogger("quicklip.pipeline")


class JobFailed(Exception):
    """Kegagalan permanen yang harus dilaporkan ke user (kredit di-refund)."""


def run_step(job_id: str, name: str, fn, done_steps: dict):
    if done_steps.get(name) == "succeeded":
        log.info("job %s: skip %s (sudah selesai)", job_id, name)
        return None
    rep = api.StepReporter(job_id, name)
    last_err = None
    for attempt in range(1, config.STEP_RETRIES + 2):
        try:
            rep.running(0, attempt=attempt)
            t0 = time.monotonic()
            result = fn(rep)
            rep.done(seconds=round(time.monotonic() - t0, 1))
            return result
        except JobFailed:
            raise
        except Exception as e:  # noqa: BLE001 - retry semua error sementara
            last_err = e
            log.exception("job %s: %s gagal (percobaan %s)", job_id, name, attempt)
            time.sleep(min(10, 2**attempt))
    rep.failed(str(last_err))
    raise JobFailed(f"Tahap {name} gagal: {last_err}")


def handle_clip_job(job_id: str) -> None:
    ctx = api.job_context(job_id)
    if ctx["job"]["status"] in ("succeeded", "failed"):
        return
    try:
        _clip_job(job_id, ctx)
        api.job_event(job_id, "completed")
    except JobFailed as e:
        api.job_event(job_id, "failed", error=str(e))
    except Exception as e:  # noqa: BLE001
        log.exception("job %s gagal", job_id)
        api.job_event(job_id, "failed", error=f"Kesalahan tak terduga: {e}")


def _clip_job(job_id: str, ctx: dict) -> None:
    root = Path(ctx["media_root"])
    video, settings, steps = ctx["video"], ctx["job"]["settings"], ctx["steps"]
    vdir = root / video["dir"]
    src = root / video["storage_key"]
    duration = float(video["duration_sec"])
    if not src.exists():
        raise JobFailed("File video sumber tidak ditemukan (mungkin sudah lewat masa retensi).")

    # 1. ingest
    def _ingest(rep):
        out = ingest(src, vdir, duration, lambda p: rep.progress(p * 100))
        api.job_event(job_id, "video_meta", proxy_key=str(out["proxy"].relative_to(root)),
                      thumbnail_key=str(out["thumb"].relative_to(root)))
    run_step(job_id, "ingest", _ingest, steps)

    # 2. transcribe
    words_holder = {"words": (ctx.get("transcript") or {}).get("words"),
                    "language": (ctx.get("transcript") or {}).get("language")}

    manual = settings.get("analysis") == "manual"

    def _transcribe(rep):
        if manual and not settings.get("transcribe", True):
            rep.progress(100)
            return  # clip manual tanpa caption otomatis
        rep.progress(20)
        t = transcribe(vdir / "audio.wav", duration, seed=video["id"], vocabulary=settings.get("vocabulary"),
                       language=settings.get("language"), title=video.get("title"),
                       on_progress=lambda p: rep.progress(20 + p * 75))
        if not t["words"] and settings.get("content_type") != "sports" and not manual:  # laga tanpa komentator tetap bisa dari audio
            raise JobFailed("Tidak ada ucapan yang terdeteksi di video ini.")
        api.job_event(job_id, "transcript", **t)
        words_holder["words"] = t["words"]
        words_holder["language"] = t.get("language")
    run_step(job_id, "transcribe", _transcribe, steps)
    if manual:
        # Mode manual: video siap (proxy + transkrip), kreator memilih sendiri titik clip di aplikasi.
        for name in ("analyze", "refine", "render_preview"):
            run_step(job_id, name, lambda rep: rep.progress(100), steps)
        return
    words = words_holder["words"] or (api.job_context(job_id).get("transcript") or {}).get("words") or []

    # 3. analyze → kandidat disimpan ke file supaya refine bisa diulang tanpa analisis ulang
    cand_file = vdir / f"candidates-{job_id}.json"

    def _analyze(rep):
        rep.progress(30)
        try:
            cands = find_candidates(words, {**settings, "detected_language": words_holder.get("language")}, seed=job_id, video_title=video["title"],
                                    audio_path=vdir / "audio.wav", duration_ms=int(duration * 1000))
        except LLMError as e:
            raise JobFailed(str(e)) from e
        if not cands:
            raise JobFailed("Tidak menemukan momen yang lolos quality gate. Coba target durasi lain.")
        cand_file.write_text(json.dumps([
            {"first": [s.first for s in c.sentences], "len": [len(s.words) for s in c.sentences],
             "score": c.score, "reason": c.reason, "standalone": c.standalone, "quality": c.quality,
             "meta": c.meta, "start_ms": c.start_ms, "end_ms": c.end_ms, "event": c.event, "peak_ms": c.peak_ms}
            for c in cands
        ]))
        return len(cands)
    run_step(job_id, "analyze", _analyze, steps)

    # 4. refine → metadata + crop, kirim clip ke Laravel
    clip_ids_holder: dict = {}

    def _refine(rep):
        from .analyze import Sentence
        raw = json.loads(cand_file.read_text())
        payload = []
        for r in raw:
            sentences = [Sentence(words[f : f + n], f) for f, n in zip(r["first"], r["len"])]
            c = Candidate(sentences, r["score"], r["reason"], r["standalone"], r["quality"], r.get("meta"))
            if r.get("start_ms") is not None:  # highlight olahraga: jendela waktu bebas
                c.start_ms, c.end_ms, c.event, c.peak_ms = r["start_ms"], r["end_ms"], r.get("event"), r.get("peak_ms")
                c.span_words = [w for w in words if w["s"] >= c.start_ms and w["e"] <= c.end_ms]
            meta = metadata(c, video["title"])
            if c.is_sports:
                from .sports import EVENT_LABEL
                start, end = c.s, c.e
                hook = EVENT_LABEL.get(c.event or "other", "Momen panas")
            else:
                start, end = max(0, c.s - 120), c.e + 250
                hook = c.sentences[0].text
            # Default semua clip: Shorts 9:16, seluruh frame terlihat dengan latar blur (bisa diubah di editor).
            crop = dict(DEFAULT_CROP)
            payload.append({
                "start_ms": max(0, start), "end_ms": min(int(duration * 1000), end),
                "viral_score": c.score, "hook": hook, "reason": c.reason,
                "standalone_context": c.standalone, "quality": c.quality,
                "crop": crop, **meta,
            })
        _translate_visible(payload, words, words_holder.get("language"), settings, video.get("title"))
        res = api.job_event(job_id, "clips", clips=payload)
        clip_ids_holder["clips"] = res.get("clips", [])
    run_step(job_id, "refine", _refine, steps)

    # 5. render_preview untuk clip yang tampil (skor ≥ 40), maksimal max_clips
    def _preview(rep):
        clips = clip_ids_holder.get("clips")
        if clips is None:
            clips = []  # job diulang setelah refine: clip sudah ada, preview dirender on-demand
        visible = [c for c in sorted(clips, key=lambda c: -c["viral_score"]) if c["viral_score"] >= 40]
        visible = visible[: int(settings.get("max_clips", 10))]
        for i, c in enumerate(visible):
            _render(c["id"], "preview", lambda p, i=i: rep.progress((i + p) / max(1, len(visible)) * 100))
    run_step(job_id, "render_preview", _preview, steps)


def _translate_visible(payload: list[dict], words: list[dict], language: str | None, settings: dict,
                       title: str | None) -> None:
    """Terjemahkan caption clip yang akan tampil (skor ≥ 40, maks max_clips) dalam satu panggilan.

    Kandidat lain bisa diterjemahkan belakangan dari editor. Gagal → caption tetap bahasa asli.
    """
    if settings.get("translate_to") != "id" or (language or "").startswith("id"):
        return
    ranked = sorted(range(len(payload)), key=lambda i: -payload[i]["viral_score"])
    visible = [i for i in ranked if payload[i]["viral_score"] >= 40][: int(settings.get("max_clips", 10))]
    spans = [[w for w in words if w["s"] >= payload[i]["start_ms"] and w["e"] <= payload[i]["end_ms"]] for i in visible]
    targets = [(i, ws) for i, ws in zip(visible, spans) if ws]
    if not targets:
        return
    from .translate import translate_clips
    try:
        result = translate_clips([ws for _, ws in targets], language, title)
    except LLMError as e:
        log.warning("terjemahan caption dilewati: %s", e)
        for i, _ in targets:
            payload[i].update(translation_status="failed", translation_error=str(e))
        return
    for (i, _), tw in zip(targets, result):
        if tw:
            payload[i].update(translated_words=tw, translation_status="done")


def handle_render(clip_id: str, quality: str) -> None:
    try:
        _render(clip_id, quality)
    except Exception as e:  # noqa: BLE001
        log.exception("render %s %s gagal", clip_id, quality)
        api.clip_event(clip_id, "failed", quality=quality, error=str(e)[:500])


def _progress_reporter(clip_id: str, quality: str):
    """Kirim progres render (0–99) ke API, paling sering tiap ~0,8 dtk, untuk animasi di editor."""
    state = {"t": 0.0, "p": -1}

    def report(frac: float) -> None:
        pct = max(0, min(99, int(frac * 100)))
        now = time.monotonic()
        if pct > state["p"] and now - state["t"] >= 0.8:
            state.update(t=now, p=pct)
            try:
                api.clip_event(clip_id, "progress", quality=quality, progress=pct)
            except Exception:  # noqa: BLE001 - progres hanya kosmetik; render jalan terus
                log.debug("progres render %s gagal dikirim", clip_id)
    return report


def _render(clip_id: str, quality: str, on_progress=None) -> None:
    ctx = api.clip_context(clip_id)
    root = Path(ctx["media_root"])
    clip, video, r = ctx["clip"], ctx["video"], ctx["render"]
    final = quality == "final"
    src_key = video["storage_key"] if final else (video["proxy_key"] or video["storage_key"])
    if not src_key or not (root / src_key).exists():
        raise RuntimeError("Video sumber sudah tidak tersedia (lewat masa retensi).")

    api.clip_event(clip_id, "rendering", quality=quality)
    if on_progress is None:
        on_progress = _progress_reporter(clip_id, quality)
    size = output_size(clip.get("output"), final, r["max_height"])
    out = root / video["dir"] / "clips" / clip_id / (f"final-{int(time.time())}.mp4" if final else f"preview-{int(time.time())}.mp4")

    res = render_clip(
        root / src_key, out, clip["start_ms"], clip["end_ms"], ctx["words"], size=size,
        template=clip["caption_template"], style=clip.get("caption_style") or {}, crop=clip.get("crop") or {},
        watermark=r["watermark"], brand=r.get("brand"), preview=not final, credit=r.get("source_credit"),
        channel_mark=r.get("channel_watermark"), mark_style=r.get("channel_watermark_style"),
        music=r.get("music"), music_path=(root / r["music"]["key"]) if r.get("music") else None,
        source_volume=r.get("source_volume", 100), segments=clip.get("segments"),
        dub=r.get("dub"), dub_path=(root / r["dub"]["key"]) if r.get("dub") else None,
        cover_path=(root / r["cover_intro"]["key"]) if r.get("cover_intro") else None,
        cover_ms=int((r.get("cover_intro") or {}).get("ms", 0)),
        on_progress=on_progress,
    )
    # bersihkan render lama untuk kualitas yang sama
    for old in out.parent.glob(("final-" if final else "preview-") + "*"):
        if old.stem not in (out.stem,) and not old.name.startswith(out.stem):
            old.unlink(missing_ok=True)
    api.clip_event(clip_id, "rendered", quality=quality, key=str(res["video"].relative_to(root)),
                   thumbnail_key=str(res["thumb"].relative_to(root)))
