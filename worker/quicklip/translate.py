"""Terjemahan caption ke Bahasa Indonesia.

Kata transkrip dikelompokkan jadi baris (kalimat / jeda / maks 14 kata), semua baris dari semua clip
diterjemahkan dalam SATU panggilan Claude, lalu kata terjemahan diberi waktu ulang secara proporsional
terhadap panjang karakter di dalam rentang waktu baris aslinya. Karaoke/highlight per kata tetap jalan.
"""
import logging

from . import api, llm

log = logging.getLogger("quicklip.translate")

MAX_LINE_WORDS = 14
GAP_MS = 700


def segment(words: list[dict]) -> list[list[dict]]:
    lines, cur = [], []
    for i, w in enumerate(words):
        cur.append(w)
        nxt = words[i + 1] if i + 1 < len(words) else None
        if (nxt is None or len(cur) >= MAX_LINE_WORDS or w["w"].endswith((".", "?", "!"))
                or nxt["s"] - w["e"] > GAP_MS):
            lines.append(cur)
            cur = []
    return lines


def retime(text: str, start: int, end: int) -> list[dict]:
    tokens = text.split()
    if not tokens:
        return []
    span = max(end - start, 80 * len(tokens))
    weights = [len(t) + 1 for t in tokens]
    total, acc, out = sum(weights), 0, []
    for t, wt in zip(tokens, weights):
        s = start + span * acc // total
        acc += wt
        out.append({"w": t, "s": s, "e": start + span * acc // total})
    return out


def translate_clips(clips_words: list[list[dict]], language: str | None, title: str | None = None) -> list[list[dict]]:
    """Untuk tiap clip: list kata hasil terjemahan (kosong bila clip tanpa ucapan). Error → LLMError."""
    lines_by_clip = [segment(ws) for ws in clips_words]
    req = [(f"{c}.{n}", " ".join(w["w"] for w in line))
           for c, lines in enumerate(lines_by_clip) for n, line in enumerate(lines)]
    got = llm.translate_lines(req, language, title)
    missing = [i for i, _ in req if i not in got]
    if missing:
        log.warning("terjemahan tidak lengkap, %d baris dipakai aslinya: %s", len(missing), missing[:5])
    out = []
    for c, lines in enumerate(lines_by_clip):
        words = []
        for n, line in enumerate(lines):
            text = got.get(f"{c}.{n}") or " ".join(w["w"] for w in line)
            words += retime(text, line[0]["s"], line[-1]["e"])
        out.append(words)
    return out


def handle_translate(clip_id: str) -> None:
    """Terjemahan on-demand dari editor (satu clip)."""
    try:
        ctx = api.clip_context(clip_id)
        words = ctx.get("source_words") or []
        if not words:
            raise llm.LLMError("Clip ini tidak punya ucapan untuk diterjemahkan.")
        translated = translate_clips([words], ctx.get("language"), ctx.get("title"))[0]
        api.clip_event(clip_id, "translated", words=translated)
    except llm.LLMError as e:
        api.clip_event(clip_id, "translation_failed", error=str(e))
    except Exception as e:  # noqa: BLE001
        log.exception("terjemahan clip %s gagal", clip_id)
        api.clip_event(clip_id, "translation_failed", error="Terjemahan gagal. Coba lagi sebentar lagi.")
