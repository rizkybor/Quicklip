from quicklip import analyze, config, llm


def test_provider_follows_job_setting_then_env(monkeypatch):
    monkeypatch.setattr(config, "ANALYZE_PROVIDER", "claude")
    assert analyze.provider({"analysis": "local"}) == "mock"
    assert analyze.provider({"analysis": "ai"}) == "claude"
    assert analyze.provider({}) == "claude"  # job lama: ikut .env


def test_local_mode_never_calls_claude(monkeypatch, tmp_path):
    import wave
    import numpy as np

    monkeypatch.setattr(config, "ANALYZE_PROVIDER", "claude")
    monkeypatch.setattr(llm, "_ask", lambda *a, **k: (_ for _ in ()).throw(AssertionError("Claude dipanggil")))
    rate, secs = 16000, 120
    t = np.arange(rate * secs) / rate
    sig = 0.02 * np.random.default_rng(0).standard_normal(len(t))
    sig[60 * rate: 68 * rate] *= 12  # sorakan
    path = tmp_path / "a.wav"
    with wave.open(str(path), "wb") as f:
        f.setnchannels(1); f.setsampwidth(2); f.setframerate(rate)
        f.writeframes((np.clip(sig, -1, 1) * 32767).astype(np.int16).tobytes())
    words = [{"w": w, "s": 60000 + i * 400, "e": 60000 + i * 400 + 350} for i, w in enumerate("and he scores what a goal".split())]
    cands = analyze.find_candidates(words, {"analysis": "local", "content_type": "sports", "duration": "15-30", "max_clips": 3},
                                    seed="x", video_title="A vs B", audio_path=path, duration_ms=secs * 1000)
    assert cands and cands[0].event == "goal"
