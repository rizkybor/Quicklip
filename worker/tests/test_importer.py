import pytest

from quicklip import config, importer
from quicklip.importer import PROTECTED_VIDIO, ProtectedVideo, TooLarge, _friendly, check_public, format_for


def test_format_prefers_1080p_then_falls_back_within_size_cap():
    fmt = format_for(8 * 1024 ** 3)
    parts = fmt.split("/")
    assert parts[0].startswith("bv*[height<=1080][ext=mp4]")
    assert any("height<=720" in p for p in parts) and any("height<=480" in p for p in parts)
    assert all("filesize<?" in p for p in parts)
    # cadangan audio dikurangi dari batas video
    assert f"filesize<?{8 * 1024 ** 3 - 400 * 1024 ** 2}" in parts[0]


def test_too_large_message_is_shown_as_is():
    msg = "Video ini lebih besar dari batas 8 GB, bahkan di kualitas terendah."
    assert _friendly(TooLarge(msg)) == msg
    assert _friendly(Exception("ERROR: " + msg)) == msg


def test_whisper_subword_tokens_are_merged(monkeypatch, tmp_path):
    import types, wave
    from quicklip import transcribe as t

    W = lambda word, s, e: types.SimpleNamespace(word=word, start=s, end=e, probability=0.9)
    seg = types.SimpleNamespace(end=3.0, words=[W(" Paris", 0.0, 0.4), W(" Saint", 0.4, 0.7), W("-Germain", 0.7, 1.2), W(" scores", 1.3, 1.8)])
    seen = {}

    class Model:
        def transcribe(self, audio, **kw):
            seen.update(kw)
            return iter([seg]), types.SimpleNamespace(language="en")

    monkeypatch.setattr(t, "_whisper_model", lambda: Model())
    wav = tmp_path / "a.wav"
    with wave.open(str(wav), "wb") as f:
        f.setnchannels(1); f.setsampwidth(2); f.setframerate(16000); f.writeframes(b"\0\0" * 1600)
    r = t.whisper_transcribe(wav, 3.0, vocabulary=["Zaïre-Emery"], language="auto", title="Milizac - Paris-SG")
    assert [w["w"] for w in r["words"]] == ["Paris", "Saint-Germain", "scores"]
    assert r["words"][1]["e"] == 1200
    assert seen["language"] is None
    assert seen["initial_prompt"] == "Milizac - Paris-SG. Zaïre-Emery."


# --- Vidio: hanya video yang terbuka untuk umum ---------------------------------------------

def test_vidio_public_video_passes_protection_check():
    check_public("vidio", {"extractor_key": "Vidio", "formats": [{"url": "https://x/a.m3u8"}]})
    check_public("youtube", {"extractor_key": "Youtube", "formats": []})  # YouTube tidak dicek di sini



@pytest.mark.parametrize("info", [
    {"extractor_key": "VidioPremier", "formats": [{"url": "u"}]},
    {"extractor_key": "Vidio", "is_live": True, "formats": [{"url": "u"}]},
    {"extractor_key": "Vidio", "formats": [{"url": "u", "has_drm": True}]},
    {"extractor_key": "Vidio", "formats": []},
])
def test_vidio_protected_videos_are_rejected_before_download(info):
    with pytest.raises(ProtectedVideo):
        check_public("vidio", info)


def test_vidio_options_never_use_account_cookies_or_other_extractors(monkeypatch):
    monkeypatch.setattr(config, "YTDLP_COOKIES", "/tmp/cookies.txt")
    vidio = importer._base_opts("vidio")
    assert vidio["allowed_extractors"] == ["Vidio"] and "cookiefile" not in vidio
    assert importer._base_opts("youtube")["cookiefile"] == "/tmp/cookies.txt"


@pytest.mark.parametrize("err", [
    "ERROR: [Vidio] x: Failed to download m3u8 information: HTTP Error 404: Not Found",
    "ERROR: [Vidio] x: This video is only available for registered users with the appropriate subscription",
    "ERROR: This video is DRM protected",
])
def test_vidio_errors_become_clear_protected_message(err):
    assert _friendly(Exception(err), "vidio") == PROTECTED_VIDIO
