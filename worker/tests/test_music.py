import re
import subprocess

import pytest

from quicklip import ffmpeg
from quicklip.render import audio_mix, render_clip


def _ff(*args):
    subprocess.run(["ffmpeg", "-hide_banner", "-loglevel", "error", "-y", *args], check=True)


@pytest.fixture(scope="module")
def media(tmp_path_factory):
    d = tmp_path_factory.mktemp("music")
    src, song = d / "src.mp4", d / "song.mp3"
    _ff("-f", "lavfi", "-i", "testsrc=size=320x180:rate=30:duration=8", "-f", "lavfi", "-i", "sine=frequency=440:duration=8",
        "-c:v", "libx264", "-preset", "ultrafast", "-c:a", "aac", "-shortest", str(src))
    _ff("-f", "lavfi", "-i", "sine=frequency=880:duration=2", "-c:a", "libmp3lame", str(song))  # lebih pendek → di-loop
    return d, src, song


def _mean_db(path, ss=0.0, t=None):
    args = ["ffmpeg", "-hide_banner", "-ss", str(ss), *(["-t", str(t)] if t else []), "-i", str(path), "-af", "volumedetect", "-f", "null", "-"]
    err = subprocess.run(args, capture_output=True, text=True).stderr
    return float(re.search(r"mean_volume: (-?[\d.]+) dB", err).group(1))


def _render(d, src, name, **kw):
    out = d / f"{name}.mp4"
    render_clip(src, out, 1000, 7000, [], size=(360, 640), template="clean", style={}, crop={"mode": "fit"},
                watermark=False, brand=None, preview=True, **kw)
    assert abs(ffmpeg.probe(out)["duration"] - 6.0) < 0.15
    return out


def test_music_is_optional_and_mixed_with_adjustable_volume(media):
    d, src, song = media
    plain = _render(d, src, "plain")
    silent = _render(d, src, "silent", source_volume=0)
    music_only = _render(d, src, "music_only", source_volume=0, music={"volume": 60, "offset_ms": 500}, music_path=song)
    quiet = _render(d, src, "quiet", source_volume=0, music={"volume": 10}, music_path=song)
    mixed = _render(d, src, "mixed", source_volume=100, music={"volume": 60}, music_path=song)

    assert _mean_db(silent) < -60                         # suara asli dimatikan
    assert _mean_db(music_only, 3, 1) > -30               # musik masih terdengar setelah lagu 2 dtk habis (loop)
    assert _mean_db(music_only, 2, 2) - _mean_db(quiet, 2, 2) > 12   # 60% vs 10% ≈ +15,6 dB
    assert _mean_db(mixed, 2, 2) > _mean_db(plain, 2, 2)  # musik menambah energi di atas suara asli
    assert _mean_db(music_only, 5.6, 0.4) < _mean_db(music_only, 3, 1) - 6   # fade-out di akhir


def test_missing_music_file_falls_back_to_original_audio(media):
    d, src, _ = media
    out = _render(d, src, "missing", music={"volume": 80}, music_path=d / "hilang.mp3")
    assert abs(_mean_db(out, 2, 2) - _mean_db(_render(d, src, "plain2"), 2, 2)) < 1


def test_audio_mix_filters():
    assert audio_mix(6, True) == (None, "0:a?")
    assert audio_mix(6, False) == (None, None)
    f, label = audio_mix(6, False, 100, {"volume": 30})
    assert label == "[a]" and "[2:a]" in f and "amix" not in f and "volume=0.30" in f
    f, _ = audio_mix(6, True, 80, {"volume": 30})
    assert "amix=inputs=2:duration=first" in f and "volume=0.80" in f
