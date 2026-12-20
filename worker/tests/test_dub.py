import subprocess

from quicklip import dub, ffmpeg
from quicklip.render import audio_mix, render_clip



def _ff(*args):
    subprocess.run(["ffmpeg", "-hide_banner", "-loglevel", "error", "-y", *args], check=True)


def _mean_db(path, ss, t):
    import re
    err = subprocess.run(["ffmpeg", "-hide_banner", "-ss", str(ss), "-t", str(t), "-i", str(path), "-af", "volumedetect",
                          "-f", "null", "-"], capture_output=True, text=True).stderr
    return float(re.search(r"mean_volume: (-?[\d.]+) dB", err).group(1))


def test_dub_mix_ducks_source_and_delays_recording():
    f, label = audio_mix(6, True, 100, None, 2, dub={"offset_ms": 1500, "source_volume": 20})
    assert label == "[a]" and "volume=0.20" in f and "adelay=1500:all=1" in f and "amix=inputs=2" in f
    f, _ = audio_mix(6, True, 100, {"volume": 30}, 2, dub={"offset_ms": 0, "source_volume": 0}, dub_index=3)
    assert "[0:a]" not in f and "[2:a]" in f and "[3:a]" in f and "amix=inputs=2" in f
    f, _ = audio_mix(6, False, 100, None, 2, dub={"offset_ms": 0})
    assert "amix" not in f and f.endswith("[a]")


def test_rendered_clip_carries_the_dub_over_a_quiet_original(tmp_path):
    src, rec = tmp_path / "src.mp4", tmp_path / "dub.m4a"
    _ff("-f", "lavfi", "-i", "testsrc=size=320x180:rate=30:duration=8", "-f", "lavfi", "-i", "sine=frequency=440:duration=8",
        "-c:v", "libx264", "-preset", "ultrafast", "-c:a", "aac", "-shortest", str(src))
    _ff("-f", "lavfi", "-i", "sine=frequency=880:duration=2", "-c:a", "aac", str(rec))
    out = tmp_path / "out.mp4"
    render_clip(src, out, 1000, 7000, [], size=(360, 640), template="clean", style={}, crop={"mode": "fit"},
                watermark=False, brand=None, preview=True, dub={"offset_ms": 3000, "source_volume": 10}, dub_path=rec)
    assert abs(ffmpeg.probe(out)["duration"] - 6.0) < 0.15
    before, during = _mean_db(out, 0.5, 2), _mean_db(out, 3.3, 1.4)
    assert during - before > 12  # suara asli dikecilkan ke 10 %, dubbing terdengar penuh


def test_foreign_recording_is_transcribed_then_translated(monkeypatch, tmp_path):
    rec = tmp_path / "dub.m4a"
    _ff("-f", "lavfi", "-i", "sine=frequency=500:duration=2", "-c:a", "aac", str(rec))
    sent = {}
    monkeypatch.setattr(dub.api, "clip_context", lambda cid: {"media_root": str(tmp_path), "title": "PSG",
                                                              "dub_job": {"key": "dub.m4a", "language": None}})
    monkeypatch.setattr(dub.api, "clip_event", lambda cid, t, **d: sent.update(type=t, **d))
    monkeypatch.setattr(dub, "transcribe", lambda *a, **k: {"language": "en", "words": [
        {"w": "What", "s": 0, "e": 300, "c": 0.9}, {"w": "a", "s": 300, "e": 400, "c": 1}, {"w": "goal!", "s": 400, "e": 900, "c": 1}]})
    monkeypatch.setattr(dub, "translate_clips", lambda clips, lang, title: [[{"w": "Gol", "s": 0, "e": 450}, {"w": "indah!", "s": 450, "e": 900}]])
    dub.handle_dub("c1")
    assert sent["type"] == "dub_transcribed" and sent["language"] == "en"
    assert [w["w"] for w in sent["translated_words"]] == ["Gol", "indah!"]
    assert sent["warning"] is None

    monkeypatch.setattr(dub, "transcribe", lambda *a, **k: {"language": "id", "words": []})
    dub.handle_dub("c1")
    assert sent["type"] == "dub_failed" and "Tidak ada ucapan" in sent["error"]
