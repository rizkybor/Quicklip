"""Jalur ANALYZE_PROVIDER=claude, dengan client Anthropic palsu (tanpa panggilan jaringan/biaya)."""
import json
from types import SimpleNamespace

import pytest

from quicklip import config, llm
from quicklip.analyze import TARGETS, find_candidates, metadata, split_sentences
from quicklip.transcribe import mock_transcribe

WORDS = mock_transcribe(900, "seed-1")["words"]
SENTENCES = split_sentences(WORDS)


def _span(lo, hi, start=0):
    """Cari rentang kalimat dari `start` yang durasinya masuk target."""
    for i in range(start, len(SENTENCES)):
        for j in range(i, len(SENTENCES)):
            d = SENTENCES[j].e - SENTENCES[i].s
            if d > hi:
                break
            if d >= lo:
                return i, j
    raise AssertionError("tidak ada rentang")


class FakeClient:
    def __init__(self, payload, stop="end_turn"):
        self.payload, self.stop, self.calls = payload, stop, []
        self.beta = SimpleNamespace(messages=SimpleNamespace(create=self._create))

    def _create(self, **kw):
        self.calls.append(kw)
        return SimpleNamespace(
            content=[SimpleNamespace(type="thinking", thinking=""), SimpleNamespace(type="text", text=json.dumps(self.payload))],
            stop_reason=self.stop, model=kw["model"], _request_id="req_test",
            usage=SimpleNamespace(input_tokens=1, output_tokens=1),
        )


def _clip(a, b, score=80, titles=None, **extra):
    return {"start_sentence": a, "end_sentence": b, "viral_score": score, "reason": "Bahas dana darurat",
            "standalone_context": True,
            "titles": titles or [{"style": "informatif", "title": "Dana darurat dulu sebelum investasi"},
                                 {"style": "pertanyaan", "title": "Kenapa dana darurat harus duluan?"},
                                 {"style": "kutipan", "title": "“Gaji pertama gue langsung masuk reksa dana”"}],
            "hashtags": ["#danadarurat", "keuangan pribadi"], "description": "Urutan keuangan yang aman.", **extra}


@pytest.fixture
def claude(monkeypatch):
    monkeypatch.setattr(config, "ANALYZE_PROVIDER", "claude")

    def install(payload, stop="end_turn"):
        fake = FakeClient(payload, stop)
        monkeypatch.setattr(llm.anthropic, "Anthropic", lambda **kw: fake)
        return fake
    return install


def test_claude_candidates_go_through_gate_and_dedupe(claude):
    lo, hi = TARGETS["30-60"]
    a, b = _span(lo, hi)
    c2, d2 = _span(lo, hi, start=b + 1)
    fake = claude({"clips": [
        _clip(a, b, 88),
        _clip(a, b, 70),            # duplikat → dibuang
        _clip(c2, d2, 60),
        _clip(0, 0, 90),            # terlalu pendek → gagal quality gate
        _clip(5, 10_000, 95),       # indeks di luar transkrip → dibuang
    ]})
    cands = find_candidates(WORDS, {"duration": "30-60", "max_clips": 5, "prompt": "dana darurat"}, "job", "Podcast Uang")

    assert [c.score for c in cands] == [88, 60]
    assert all(c.quality["passed"] for c in cands)
    req = fake.calls[0]
    assert req["model"] == config.CLAUDE_MODEL
    assert req["output_config"]["format"]["type"] == "json_schema"
    assert "dana darurat" in req["messages"][0]["content"]
    assert "<transcript>" in req["messages"][0]["content"]


def test_llm_metadata_passes_slop_guard_and_normalizes_hashtags(claude):
    lo, hi = TARGETS["30-60"]
    a, b = _span(lo, hi)
    claude({"clips": [_clip(a, b, titles=[
        {"style": "informatif", "title": "Kamu tidak akan percaya trik ini"},  # frasa terlarang
        {"style": "pertanyaan", "title": "Kenapa dana darurat harus duluan?"},
    ])]})
    c = find_candidates(WORDS, {"duration": "30-60", "max_clips": 5}, "job", "Podcast Uang")[0]
    m = metadata(c, "Podcast Uang")
    assert m["title"] == "Kenapa dana darurat harus duluan?"
    assert [o["title"] for o in m["title_options"]] == ["Kenapa dana darurat harus duluan?"]
    assert m["hashtags"][:3] == ["#Shorts", "#danadarurat", "#keuanganpribadi"]
    assert m["description"].endswith("Potongan dari: Podcast Uang")


def test_all_titles_sloppy_falls_back_to_heuristic(claude):
    lo, hi = TARGETS["30-60"]
    a, b = _span(lo, hi)
    claude({"clips": [_clip(a, b, titles=[{"style": "informatif", "title": "WAJIB TONTON!!"}])]})
    c = find_candidates(WORDS, {"duration": "30-60", "max_clips": 5}, "job", "Podcast")[0]
    m = metadata(c, "Podcast")
    assert len(m["title_options"]) >= 1 and "WAJIB" not in m["title"]


def test_refusal_is_a_permanent_error(claude):
    claude({"clips": []}, stop="refusal")
    with pytest.raises(llm.LLMError):
        find_candidates(WORDS, {"duration": "30-60"}, "job")


def test_transcript_rendering_is_compact():
    text = llm.render_transcript(SENTENCES[:3])
    lines = text.splitlines()
    assert lines[0].startswith("[0|") and " S" in lines[0]          # pembicara di baris pertama
    assert lines[-1].startswith("[akhir|")                          # detik akhir untuk durasi kalimat terakhir
    assert all("–" not in l for l in lines)                          # tidak ada rentang waktu ganda


def test_sports_review_sends_only_commentary_near_peak(monkeypatch):
    sent = {}
    monkeypatch.setattr(llm, "_ask", lambda system, user, schema: sent.setdefault("user", user) and {"reviews": []})
    from quicklip.analyze import Candidate
    far = [{"w": "jauh", "s": 0, "e": 300, "sp": 0, "c": 0.9}]
    near = [{"w": "Gooool!", "s": 60_000, "e": 60_600, "sp": 0, "c": 0.9}]
    c = Candidate([], start_ms=0, end_ms=70_000, span_words=far + near, event="goal", peak_ms=61_000)
    c.meta = {"strength": 5.0}
    llm.review_sports([c], "Laga", None, None)
    assert "Gooool!" in sent["user"] and "jauh" not in sent["user"]
