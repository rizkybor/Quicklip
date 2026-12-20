from PIL import Image

from quicklip.cover import STYLES, _duo_split, apply_effect, compose, fit_text, wrap
from quicklip.captions import _font


def test_wrap_keeps_lines_within_width():
    f = _font("PlusJakartaSans-ExtraBold.ttf", 80)
    lines = wrap("Gol telat yang bikin seisi stadion terdiam", f, 600)
    assert len(lines) > 1
    assert all(f.getlength(ln) <= 600 for ln in lines)
    assert " ".join(lines) == "Gol telat yang bikin seisi stadion terdiam"


def test_fit_text_shrinks_long_text_to_max_lines():
    text = "Momen yang tidak akan pernah dilupakan oleh semua pendukung tim tuan rumah malam itu"
    f, lines = fit_text(text, STYLES["volt"], 1080, 1920, 900)
    assert len(lines) <= STYLES["volt"].max_lines
    assert f.size < int(1080 * STYLES["volt"].size)


def test_compose_every_style_keeps_size_and_rgb():
    frame = Image.new("RGB", (540, 960), (40, 90, 160))
    for style in STYLES:
        for pos in ("top", "middle", "bottom"):
            out = compose(frame, "Gol telat bikin stadion terdiam", style, pos, credit="Sumber: X · YouTube", watermark=True)
            assert out.size == (540, 960) and out.mode == "RGB"


def test_compose_without_text_only_adds_marks():
    frame = Image.new("RGB", (640, 360), (10, 10, 10))
    out = compose(frame, "  ", "impact", "bottom")
    assert out.getpixel((320, 300)) == (10, 10, 10)  # tanpa teks & tanda: frame tidak berubah


def test_duo_split_colors_last_half():
    assert _duo_split(["A"]) == 1
    assert _duo_split(["A", "B"]) == 1
    assert _duo_split(["A", "B", "C", "D"]) == 2


def test_effects_keep_size_and_change_pixels():
    frame = Image.linear_gradient("L").convert("RGB").resize((320, 180))
    for effect in ("vivid", "cinematic", "dramatic", "mono", "glow"):
        out = apply_effect(frame, effect)
        assert out.size == frame.size and out.mode == "RGB"
        assert out.tobytes() != frame.tobytes(), effect
    assert apply_effect(frame, "normal").tobytes() == frame.tobytes()
    mono = apply_effect(Image.new("RGB", (50, 50), (200, 40, 40)), "mono").getpixel((25, 25))
    assert mono[0] == mono[1] == mono[2]


def test_cover_size_follows_youtube_guidance():
    from quicklip.cover import cover_size
    assert cover_size("clip", {"width": 1080, "height": 1920}) == (2160, 3840)
    assert cover_size("clip", None) == (2160, 3840)
    assert cover_size("landscape", None) == (3840, 2160)
    assert cover_size("square", None) == (2160, 2160)
    w, h = cover_size("clip", {"width": 1080, "height": 1350})  # 4:5
    assert max(w, h) <= 3840 and min(w, h) >= 640


def test_every_video_color_filter_runs_in_ffmpeg(tmp_path):
    from quicklip import ffmpeg
    from quicklip.render import COLOR_FILTERS, VIDEO_STYLES, video_filter
    src = tmp_path / "src.mp4"
    ffmpeg.run(["-f", "lavfi", "-i", "testsrc2=size=320x180:rate=30:duration=0.3", "-pix_fmt", "yuv420p", str(src)])
    for name in [None, "normal", *COLOR_FILTERS, "glow", *VIDEO_STYLES]:
        for mode in ("fit", "center"):
            vf = video_filter({"mode": mode, "filter": name}, 320, 180, 180, 320)
            assert vf.endswith("[v]") and vf.count("[v]") == 1
            out = tmp_path / f"{name}-{mode}.mp4"
            ffmpeg.run(["-i", str(src), "-filter_complex", vf, "-map", "[v]", "-pix_fmt", "yuv420p", str(out)])
            assert out.stat().st_size > 0, (name, mode)


def test_cover_has_no_watermark_only_source_credit():
    frame = Image.new("RGB", (540, 960), (20, 20, 20))
    plain = compose(frame, "", "volt", "bottom")
    credited = compose(frame, "", "volt", "bottom", credit="Sumber: X · YouTube")
    assert plain.getpixel((470, 85)) == (20, 20, 20)       # pojok kanan atas: tanpa watermark Quicklip
    assert credited.tobytes() != plain.tobytes()          # kredit sumber tetap ada


def test_cover_intro_is_shown_only_at_the_start(tmp_path):
    from quicklip import ffmpeg
    from quicklip.render import render_clip
    src = tmp_path / "src.mp4"
    ffmpeg.run(["-f", "lavfi", "-i", "color=c=blue:size=320x180:rate=30:duration=3", "-f", "lavfi", "-i", "sine=frequency=440:duration=3",
                "-shortest", "-pix_fmt", "yuv420p", str(src)])
    cover = tmp_path / "cover.jpg"
    Image.new("RGB", (180, 320), (230, 20, 20)).save(cover)
    out = tmp_path / "out.mp4"
    render_clip(src, out, 0, 2000, [], size=(180, 320), template="bold_pop", style={}, crop={"mode": "fit", "bg": "black"},
                watermark=False, brand=None, preview=True, cover_path=cover, cover_ms=500)
    assert abs(ffmpeg.probe(out)["duration"] - 2.0) < 0.1

    def pixel(t):
        f = tmp_path / f"f{t}.png"
        ffmpeg.run(["-ss", str(t), "-i", str(out), "-frames:v", "1", str(f)])
        return Image.open(f).convert("RGB").getpixel((90, 160))
    r, g, b = pixel(0.1)
    assert r > 180 and b < 80          # awal: thumbnail merah
    r, g, b = pixel(1.2)
    assert b > 150 and r < 80          # setelahnya: video biru


def test_drawing_styles_change_the_picture_and_sketch_is_grayscale(tmp_path):
    from quicklip import ffmpeg
    from quicklip.render import video_filter
    src = tmp_path / "src.mp4"
    ffmpeg.run(["-f", "lavfi", "-i", "testsrc2=size=320x180:rate=30:duration=0.2", "-pix_fmt", "yuv420p", str(src)])
    frames = {}
    for name in ("normal", "manga", "anime", "action", "sketch"):
        vf = video_filter({"mode": "fit", "bg": "black", "filter": name}, 320, 180, 180, 320)
        out = tmp_path / f"{name}.png"
        ffmpeg.run(["-i", str(src), "-filter_complex", vf, "-map", "[v]", "-frames:v", "1", str(out)])
        frames[name] = Image.open(out).convert("RGB")
    for name in ("manga", "anime", "action", "sketch"):
        assert frames[name].tobytes() != frames["normal"].tobytes(), name
    assert frames["manga"].tobytes() != frames["anime"].tobytes()
    assert frames["action"].tobytes() != frames["anime"].tobytes()
    # Sketsa hitam-putih (hanya rona kertas tipis); Manga spokon tetap berwarna.
    r, g, b = frames["sketch"].resize((1, 1), Image.BOX).getpixel((0, 0))
    assert max(r, g, b) - min(r, g, b) < 25
    assert len(set(frames["manga"].resize((8, 8)).getdata())) > 8
