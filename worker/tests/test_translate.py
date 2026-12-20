from quicklip import llm, translate


def W(w, s, e):
    return {"w": w, "s": s, "e": e}


WORDS = [W("Corner", 0, 300), W("to", 300, 400), W("PSG.", 400, 900),
         W("What", 2000, 2200), W("a", 2200, 2300), W("save!", 2300, 2900)]


def test_segment_splits_on_sentence_end_and_gaps():
    lines = translate.segment(WORDS)
    assert [[w["w"] for w in l] for l in lines] == [["Corner", "to", "PSG."], ["What", "a", "save!"]]


def test_retime_stays_inside_line_span_and_is_monotonic():
    out = translate.retime("Tendangan sudut untuk PSG.", 0, 900)
    assert [w["w"] for w in out] == ["Tendangan", "sudut", "untuk", "PSG."]
    assert out[0]["s"] == 0 and out[-1]["e"] == 900
    assert all(a["e"] == b["s"] for a, b in zip(out, out[1:]))
    assert out[0]["e"] - out[0]["s"] > out[2]["e"] - out[2]["s"]  # kata panjang tampil lebih lama


def test_translate_clips_one_call_for_all_clips_and_falls_back_per_line(monkeypatch):
    calls = []

    def fake(lines, lang, ctx):
        calls.append(lines)
        return {"0.0": "Tendangan sudut untuk PSG.", "1.0": "Penyelamatan luar biasa!"}  # "0.1" hilang

    monkeypatch.setattr(llm, "translate_lines", fake)
    out = translate.translate_clips([WORDS, [W("What", 0, 200), W("a", 200, 300), W("save!", 300, 900)]], "en", "PSG")
    assert len(calls) == 1 and [i for i, _ in calls[0]] == ["0.0", "0.1", "1.0"]
    assert " ".join(w["w"] for w in out[0]) == "Tendangan sudut untuk PSG. What a save!"
    assert " ".join(w["w"] for w in out[1]) == "Penyelamatan luar biasa!"
    assert out[0][-1]["e"] == 2900


def test_pipeline_translates_only_visible_clips_and_survives_llm_error(monkeypatch):
    from quicklip import pipeline

    payload = [{"start_ms": 0, "end_ms": 1000, "viral_score": 80}, {"start_ms": 2000, "end_ms": 3000, "viral_score": 30}]
    seen = []
    monkeypatch.setattr(translate, "translate_clips", lambda clips, lang, title: seen.append(clips) or [[W("Halo", 0, 900)]])
    pipeline._translate_visible(payload, WORDS, "en", {"translate_to": "id", "max_clips": 5}, "x")
    assert len(seen[0]) == 1 and payload[0]["translated_words"][0]["w"] == "Halo"
    assert "translated_words" not in payload[1]

    payload = [{"start_ms": 0, "end_ms": 1000, "viral_score": 80}]
    pipeline._translate_visible(payload, WORDS, "id", {"translate_to": "id"}, "x")  # sudah Indonesia
    assert "translation_status" not in payload[0]

    def boom(*a):
        raise llm.LLMError("Kredensial Claude belum ada.")
    monkeypatch.setattr(translate, "translate_clips", boom)
    pipeline._translate_visible(payload, WORDS, "en", {"translate_to": "id"}, "x")
    assert payload[0]["translation_status"] == "failed"
