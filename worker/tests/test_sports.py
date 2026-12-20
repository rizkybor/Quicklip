import wave

import numpy as np
from PIL import Image

from quicklip import sports
from quicklip.analyze import TARGETS, find_candidates, metadata
from quicklip.captions import render_track
from quicklip.render import video_filter

RATE = 16000


def _crowd_audio(path, seconds=240, bursts=((60, 9), (150, 6))):
    """Dengung stadion -32 dB dengan ledakan sorak (+20 dB) di detik tertentu."""
    rng = np.random.default_rng(7)
    x = rng.normal(0, 10 ** (-32 / 20), seconds * RATE)
    for at, length in bursts:
        a, b = at * RATE, (at + length) * RATE
        x[a:b] *= 10 ** (20 / 20)
    pcm = (np.clip(x, -1, 1) * 32767).astype(np.int16)
    with wave.open(str(path), "wb") as f:
        f.setnchannels(1); f.setsampwidth(2); f.setframerate(RATE)
        f.writeframes(pcm.tobytes())


def _words():
    out, t = [], 20_000
    for text in "bola dikuasai di lini tengah".split():
        out.append({"w": text, "s": t, "e": t + 300, "sp": 0, "c": 0.9}); t += 400
    t = 60_500
    for text in ["Gooool!", "Luar", "biasa", "tendangannya"]:
        out.append({"w": text, "s": t, "e": t + 600, "sp": 0, "c": 0.9}); t += 700
    t = 150_400
    for text in ["Diselamatkan", "kiper!"]:
        out.append({"w": text, "s": t, "e": t + 500, "sp": 0, "c": 0.9}); t += 600
    return out


def test_finds_crowd_peaks_and_labels_goal_first(tmp_path):
    wav = tmp_path / "audio.wav"
    _crowd_audio(wav)
    lo, hi = TARGETS["15-30"]
    moments = sports.find_moments(sports.load_energy(wav), _words(), lo, hi, 5, 240_000)

    assert len(moments) >= 2
    goal = next(m for m in moments if 58_000 <= m.peak_ms <= 70_000)
    save = next(m for m in moments if 148_000 <= m.peak_ms <= 157_000)
    assert goal.event == "goal" and save.event == "save"
    assert sports.strength_to_score(goal) > sports.strength_to_score(save)
    for m in (goal, save):
        assert lo * 0.9 <= m.end_ms - m.start_ms <= hi * 1.1
        assert m.start_ms + 6000 <= m.peak_ms <= m.end_ms - 2000  # ada build-up dan reaksi


def test_window_never_cuts_commentary_mid_word(tmp_path):
    wav = tmp_path / "audio.wav"
    _crowd_audio(wav)
    words = _words()
    for m in sports.find_moments(sports.load_energy(wav), words, *TARGETS["15-30"], 5, 240_000):
        for w in words:
            assert not (w["s"] < m.start_ms < w["e"]) and not (w["s"] < m.end_ms < w["e"])


def test_sports_candidates_pass_gate_and_get_highlight_metadata(tmp_path):
    wav = tmp_path / "audio.wav"
    _crowd_audio(wav)
    settings = {"duration": "15-30", "max_clips": 3, "content_type": "sports"}
    cands = find_candidates(_words(), settings, "job", "Persija vs Persib | Liga 1", audio_path=wav, duration_ms=240_000)

    assert cands and all(c.is_sports and c.quality["passed"] for c in cands)
    best = cands[0]
    assert best.event == "goal"
    meta = metadata(best, "Persija vs Persib | Liga 1")
    assert meta["title"].startswith("Gol")
    assert "Persija vs Persib" in meta["title"]
    assert meta["hashtags"][:2] == ["#Shorts", "#sepakbola"]


def test_quiet_match_without_peaks_yields_nothing(tmp_path):
    wav = tmp_path / "audio.wav"
    _crowd_audio(wav, bursts=())
    assert sports.find_moments(sports.load_energy(wav), [], *TARGETS["15-30"], 5, 240_000) == []


def test_fit_mode_keeps_full_frame_over_blurred_background():
    vf = video_filter({"mode": "fit"}, 1920, 1080, 1080, 1920)
    # 16:9 selebar layar → tinggi 606 px, di tengah vertikal (1920 − 606) / 2 ≈ 656
    assert "gblur" in vf and "scale=1080:606" in vf and "overlay=0:656" in vf and vf.endswith("[v]")
    assert "gblur" not in video_filter({"mode": "center", "x": 0.5}, 1920, 1080, 1080, 1920)


def test_fit_mode_can_zoom_move_and_use_black_background():
    from quicklip.render import fit_box
    # zoom 2×: separuh lebar sumber terlihat, tinggi di layar 2× (1214 px)
    cw, ch, x, y, fh, top = fit_box(1920, 1080, 1080, 1920, 0.0, 0.0, 2)
    assert (cw, x, fh, top) == (960, 0, 1214, 0)  # geser ke kiri-atas
    assert fit_box(1920, 1080, 1080, 1920, 1.0, 1.0, 2)[2] == 960 and fit_box(1920, 1080, 1080, 1920, 1.0, 1.0, 2)[5] == 706
    # zoom besar sampai memenuhi tinggi layar → tanpa latar sama sekali
    assert "overlay" not in video_filter({"mode": "fit", "zoom": 3}, 1440, 1080, 1080, 1920)  # sumber 4:3
    vf = video_filter({"mode": "fit", "bg": "black"}, 1920, 1080, 1080, 1920)
    assert "gblur" not in vf and "pad=1080:1920:0:656:black" in vf


def test_source_credit_is_drawn_top_left(tmp_path):
    concat = render_track([], 0, 2000, (540, 960), tmp_path, credit="Sumber: Ngobrol Duit · YouTube")
    img = Image.open(tmp_path / "blank.png")
    alpha = np.array(img)[..., 3]
    assert alpha[: 960 // 5, : 540 // 2].max() > 100   # kiri atas berisi teks kredit
    assert alpha[960 // 2:, :].max() == 0              # area caption tetap kosong
    assert concat.exists()


def test_channel_watermark_position_size_and_opacity(tmp_path):
    def alpha_of(style):
        d = tmp_path / style["position"]
        render_track([], 0, 1000, (540, 960), d, channel_mark="@NgobrolBola", mark_style=style)
        return np.array(Image.open(d / "blank.png"))[..., 3]

    center = alpha_of({"position": "center", "size": 8, "opacity": 40})
    ys, xs = np.nonzero(center)
    assert abs(ys.mean() - 480) < 40 and abs(xs.mean() - 270) < 40      # benar-benar di tengah
    assert center.max() <= int(255 * 0.40) + 1                           # transparansi dipakai
    small = alpha_of({"position": "top_left", "size": 3, "opacity": 100})
    assert (small > 0).sum() < (center > 0).sum()                       # ukuran dipakai
    assert np.nonzero(small)[0].mean() < 960 * 0.2 and small.max() == 255
