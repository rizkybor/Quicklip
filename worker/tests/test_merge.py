import subprocess

from quicklip import ffmpeg
from quicklip.render import remap_words, render_clip


def test_words_are_shifted_onto_the_joined_timeline():
    words = [{"w": "a", "s": 1000, "e": 1500}, {"w": "skip", "s": 3000, "e": 3500}, {"w": "b", "s": 10200, "e": 10800}]
    segs = [{"start_ms": 500, "end_ms": 2500}, {"start_ms": 10000, "end_ms": 12000}]
    assert remap_words(words, segs) == [{"w": "a", "s": 500, "e": 1000}, {"w": "b", "s": 2200, "e": 2800}]


def test_merged_clip_renders_segments_back_to_back(tmp_path):
    src = tmp_path / "src.mp4"
    subprocess.run(["ffmpeg", "-hide_banner", "-loglevel", "error", "-y", "-f", "lavfi", "-i", "testsrc=size=320x180:rate=30:duration=12",
                    "-f", "lavfi", "-i", "sine=frequency=440:duration=12", "-c:v", "libx264", "-preset", "ultrafast",
                    "-c:a", "aac", "-shortest", str(src)], check=True)
    out = tmp_path / "merged.mp4"
    segs = [{"start_ms": 1000, "end_ms": 3000}, {"start_ms": 8000, "end_ms": 11000}, {"start_ms": 4000, "end_ms": 5500}]
    words = [{"w": "satu", "s": 1200, "e": 1600, "c": 1}, {"w": "dua", "s": 8500, "e": 9000, "c": 1}]
    render_clip(src, out, 1000, 5500, words, size=(360, 640), template="clean", style={}, crop={"mode": "fit"},
                watermark=False, brand=None, preview=True, segments=segs)
    info = ffmpeg.probe(out)
    assert abs(info["duration"] - 6.5) < 0.15  # 2 + 3 + 1,5 detik
    assert info["has_audio"]
