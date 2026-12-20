from quicklip.analyze import TARGETS, find_candidates, metadata, topics_in
from quicklip.captions import chunk_words
from quicklip.render import crop_box
from quicklip.slop import title_issues
from quicklip.transcribe import mock_transcribe

WORDS = mock_transcribe(900, "seed-1")["words"]


def test_mock_transcript_is_deterministic_and_ordered():
    again = mock_transcribe(900, "seed-1")["words"]
    assert again == WORDS
    assert all(a["e"] <= b["s"] for a, b in zip(WORDS, WORDS[1:]))


def test_candidates_respect_duration_and_do_not_overlap():
    for target in ("15-30", "30-60"):
        lo, hi = TARGETS[target]
        cands = find_candidates(WORDS, {"duration": target, "max_clips": 5}, "job")
        assert cands
        for c in cands:
            assert lo * 0.9 <= c.e - c.s <= hi * 1.1
            assert c.quality["passed"]
        for i, a in enumerate(cands):
            for b in cands[i + 1:]:
                overlap = max(0, min(a.e, b.e) - max(a.s, b.s))
                assert overlap <= 0.5 * min(a.e - a.s, b.e - b.s)


def test_clips_start_and_end_on_sentence_boundaries():
    for c in find_candidates(WORDS, {"duration": "30-60", "max_clips": 5}, "job"):
        assert c.words[-1]["w"].endswith((".", "?", "!"))


def test_prompt_boosts_matching_topic():
    cands = find_candidates(WORDS, {"duration": "30-60", "max_clips": 3, "prompt": "cariin momen bahas pajak"}, "job")
    assert "pajak" in cands[0].text.lower()


def test_generated_titles_are_not_slop():
    for c in find_candidates(WORDS, {"duration": "30-60", "max_clips": 8}, "job"):
        meta = metadata(c, "Podcast")
        assert title_issues(meta["title"]) == []
        assert meta["hashtags"][0] == "#Shorts" and 3 <= len(meta["hashtags"]) <= 5
        assert "Potongan dari: Podcast" in meta["description"]


def test_slop_guard_flags_clickbait():
    assert set(title_issues("Kamu TIDAK AKAN PERCAYA ini!!! 😱🔥")) >= {"all_caps", "repeated_punctuation", "emoji"}


def test_topics_match_whole_words_only():
    assert "ai" not in topics_in("gue pakai sampai selesai")
    assert topics_in("pakai ai buat editing")[0] == "ai"


def test_caption_chunks_break_at_sentence_end():
    chunks = chunk_words([{"w": "Halo.", "s": 0, "e": 300}, {"w": "Apa", "s": 400, "e": 600}, {"w": "kabar", "s": 650, "e": 900}], 3)
    assert [len(c) for c in chunks] == [1, 2]


def test_crop_box_matches_css_object_position():
    assert crop_box(1280, 720, 0.5) == (404, 718, 438, 0)
    # zoom 2× di kanan-bawah: area crop separuh, menempel tepi kanan & bawah
    cw, ch, x, y = crop_box(1280, 720, 1.0, 1.0, 2)
    assert (cw, ch) == (202, 358) and x + cw == 1280 and y + ch == 720
    assert crop_box(1280, 720, 0.5, 0.0, 9)[0] == crop_box(1280, 720, 0.5, 0.0, 3)[0]  # zoom dibatasi 3×
    assert crop_box(1280, 720, 0.0)[2] == 0
    w, _, x, _ = crop_box(1280, 720, 1.0)
    assert x + w <= 1280


def test_output_size_follows_platform_preset_and_plan_quality():
    from quicklip.render import output_size
    assert output_size(None, True, 1920) == (1080, 1920)                                  # default Shorts
    assert output_size({"width": 1080, "height": 1350}, True, 1920) == (1080, 1350)       # IG feed 4:5
    assert output_size({"width": 1920, "height": 1080}, True, 1920) == (1920, 1080)       # FB 16:9
    assert output_size({"width": 2160, "height": 3840}, True, 1920) == (1080, 1920)       # custom 4K → 1080p
    assert output_size({"width": 1080, "height": 1080}, True, 720) == (720, 720)          # plan Free: 720p
    assert output_size({"width": 1080, "height": 1920}, False, 1920) == (540, 960)        # preview
    assert output_size({"width": 1921, "height": 1081}, True, 1920) == (1918, 1080)       # selalu genap


def test_square_and_landscape_crop_keep_output_aspect():
    from quicklip.render import crop_box
    cw, ch, _, _ = crop_box(1920, 1080, 0.5, aspect=1.0)
    assert (cw, ch) == (1080, 1080)
    cw, ch, _, _ = crop_box(1920, 1080, 0.5, aspect=4 / 5)
    assert cw == 864 and ch == 1080
