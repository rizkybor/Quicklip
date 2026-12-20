"""Transkripsi word-level + diarization (FR-AI-01).

Provider "mock" membangkitkan transkrip podcast Bahasa Indonesia yang realistis dan deterministik
(seed = id video), lengkap dengan timestamp per kata, jeda antar kalimat, pergantian speaker,
dan confidence. Provider "whisper" memakai faster-whisper lokal (word timestamps + confidence).
Claude tidak menerima audio, jadi transkripsi tetap lewat Whisper; Claude dipakai di tahap analisis.
"""
import random
import re
import logging
from pathlib import Path

from . import config

# Format kata: {"w": teks, "s": mulai_ms, "e": akhir_ms, "sp": speaker, "c": confidence}

# Paragraf topik, tiap paragraf = beberapa kalimat berurutan yang masuk akal sebagai clip.
CORPUS = [
    [
        "Gaji pertama gue langsung masuk reksa dana, dan itu salah besar.",
        "Kenapa salah? Karena gue nggak punya dana darurat sama sekali.",
        "Tiga bulan kemudian laptop rusak, dan gue terpaksa jual rugi.",
        "Jadi urutannya harus dana darurat dulu, minimal tiga kali pengeluaran bulanan.",
        "Setelah itu baru asuransi kesehatan, karena satu kali masuk rumah sakit bisa menghapus tabungan.",
        "Baru deh masuk ke reksa dana pasar uang buat belajar.",
        "Urutan ini kelihatannya membosankan, tapi justru ini yang bikin kamu tenang.",
    ],
    [
        "Banyak orang mikir investasi itu harus modal besar.",
        "Padahal mulai seratus ribu per bulan pun sudah cukup buat belajar.",
        "Yang penting konsisten, bukan nominalnya.",
        "Dalam lima tahun, kebiasaan itu jauh lebih berharga daripada return-nya.",
        "Gue kenal orang yang mulai dengan seratus ribu waktu kuliah.",
        "Sekarang portofolionya sudah ratusan juta, karena dia nggak pernah berhenti.",
        "Rahasianya bukan pintar milih saham, tapi autodebet tiap tanggal gajian.",
    ],
    [
        "Pertanyaan yang paling sering masuk ke gue: kapan harus resign?",
        "Jawaban gue simpel, kalau kamu sudah berhenti belajar di kantor itu.",
        "Gaji bisa dikejar, tapi waktu yang hilang nggak bisa balik.",
        "Tapi jangan resign sebelum ada tabungan enam bulan.",
        "Karena cari kerja baru itu rata-rata makan waktu tiga sampai lima bulan.",
        "Kalau nggak ada bantalan, kamu bakal nerima tawaran pertama karena panik.",
        "Dan keputusan karena panik hampir selalu keputusan yang buruk.",
    ],
    [
        "Kreator kecil sering nanya, gimana caranya dapat seribu subscriber pertama?",
        "Menurut gue, fokus ke satu topik yang kamu kuasai selama tiga bulan.",
        "Algoritma YouTube itu butuh sinyal yang jelas soal siapa penonton kamu.",
        "Kalau topiknya loncat-loncat, algoritmanya bingung, penontonnya juga bingung.",
        "Channel gue dulu bahas semua hal, dari masak sampai gadget.",
        "Setahun cuma dapat dua ratus subscriber.",
        "Begitu fokus ke keuangan, tiga bulan langsung tembus seribu.",
    ],
    [
        "Ini yang jarang dibahas: Shorts itu bukan pengganti video panjang.",
        "Shorts itu pintu masuk, video panjang itu rumahnya.",
        "Channel gue naik dua kali lipat setelah tiap video panjang dipotong jadi lima Shorts.",
        "Tapi tiap Short harus bisa berdiri sendiri, jangan potongan yang butuh konteks.",
        "Penonton Shorts nggak tahu video aslinya, mereka cuma lihat enam puluh detik itu.",
        "Kalau tiga detik pertama nggak jelas, mereka langsung swipe.",
        "Makanya kalimat pembuka itu yang paling menentukan.",
    ],
    [
        "Soal utang, aturan gue cuma satu.",
        "Utang buat aset yang menghasilkan boleh, utang buat gaya hidup jangan.",
        "Cicilan HP baru tiap tahun itu bukan investasi, itu beban.",
        "Kalau cicilan sudah lebih dari tiga puluh persen gaji, itu alarm merah.",
        "Di titik itu, satu kejadian kecil bisa bikin kamu gali lubang tutup lubang.",
        "Langkah pertama, lunasi utang dengan bunga paling tinggi dulu.",
        "Biasanya itu kartu kredit atau pinjaman online.",
    ],
    [
        "Gue mau jujur soal bisnis pertama gue yang gagal.",
        "Gue habis delapan puluh juta dalam enam bulan, dan nggak ada satu pun pelanggan tetap.",
        "Masalahnya bukan di produk, tapi gue nggak pernah ngobrol sama calon pembeli.",
        "Sekarang sebelum bikin apa pun, gue wawancara minimal dua puluh orang dulu.",
        "Pertanyaannya bukan mau beli atau nggak, karena semua orang bakal bilang mau.",
        "Pertanyaannya, terakhir kali kamu bayar untuk menyelesaikan masalah ini kapan?",
        "Kalau jawabannya nggak pernah, berarti masalahnya belum cukup sakit.",
    ],
    [
        "Banyak yang takut AI bakal ngambil pekerjaan mereka.",
        "Menurut gue yang bakal tergeser itu orang yang nggak mau pakai AI.",
        "Editor video misalnya, sekarang bisa ngerjain tiga kali lebih banyak proyek.",
        "Tapi selera dan keputusan kreatif tetap di tangan manusia.",
        "AI bisa milih momen, tapi yang tahu penonton kamu itu kamu sendiri.",
        "Jadi pakai AI buat kerjaan yang repetitif.",
        "Simpan energi kamu buat keputusan yang butuh rasa.",
    ],
    [
        "Pajak itu sering bikin freelancer panik di bulan Maret.",
        "Padahal kalau dicatat tiap bulan, laporannya cuma butuh satu jam.",
        "Pisahkan rekening pribadi dan rekening kerja dari hari pertama.",
        "Itu satu kebiasaan kecil yang nyelamatin banyak drama.",
        "Terus sisihkan sebelas persen dari tiap invoice ke rekening khusus pajak.",
        "Jadi waktu lapor, uangnya sudah ada dan kamu nggak kaget.",
        "Kedengarannya sepele, tapi ini beda antara tenang dan panik tiap tahun.",
    ],
    [
        "Terus terang, gue dulu juga males olahraga.",
        "Yang ngubah gue bukan motivasi, tapi jadwal yang ditulis di kalender.",
        "Lima belas menit tiap pagi, nggak lebih.",
        "Setelah dua bulan, badan malah nagih sendiri.",
        "Kuncinya bikin targetnya kecil banget sampai nggak ada alasan buat skip.",
        "Lima belas menit itu bisa jalan kaki, bisa push up, apa aja.",
        "Yang penting rantainya nggak putus.",
    ],
]
FILLERS = [
    "Oke, lanjut ya.",
    "Nah, ini menarik.",
    "Iya, bener banget.",
    "Hmm, gimana ya jelasinnya.",
    "Jadi gitu sih ceritanya.",
]
SLANG_LOW_CONF = {"gue", "nggak", "nyelamatin", "males", "nagih", "loncat-loncat", "ngobrol", "ngerjain", "gimana", "jelasinnya"}


def transcribe(audio_path: Path, duration_sec: float, seed: str, vocabulary: list[str] | None = None,
               language: str | None = None, on_progress=None, title: str | None = None) -> dict:
    if config.TRANSCRIBE_PROVIDER == "whisper":
        return whisper_transcribe(audio_path, duration_sec, vocabulary, language, on_progress, title)
    if config.TRANSCRIBE_PROVIDER != "mock":
        raise ValueError(f"TRANSCRIBE_PROVIDER tidak dikenal: '{config.TRANSCRIBE_PROVIDER}' (pilih whisper atau mock).")
    return mock_transcribe(duration_sec, seed)


log = logging.getLogger("quicklip.transcribe")
_model = None


def _whisper_model():
    global _model
    if _model is None:
        from faster_whisper import WhisperModel  # import berat, hanya saat dipakai

        try:
            _model = WhisperModel(config.WHISPER_MODEL, device=config.WHISPER_DEVICE, compute_type=config.WHISPER_COMPUTE)
        except (ValueError, RuntimeError) as e:  # mps eksperimental / cuda tidak ada → tetap jalan di CPU
            if config.WHISPER_DEVICE in ("cpu", "auto"):
                raise
            log.warning("Whisper device %s gagal (%s), pakai CPU", config.WHISPER_DEVICE, e)
            _model = WhisperModel(config.WHISPER_MODEL, device="cpu", compute_type=config.WHISPER_COMPUTE)
    return _model


def _prompt(title: str | None, vocab: list[str]) -> str | None:
    parts = [title.strip()[:200]] if title and title.strip() else []
    if vocab:
        parts.append(", ".join(vocab))
    return ". ".join(parts) + "." if parts else None


def _load_wav(path: Path):
    """audio.wav hasil ingest = PCM 16-bit 16 kHz mono. Dibaca langsung (tanpa PyAV) sebagai float32."""
    import wave

    import numpy as np

    with wave.open(str(path), "rb") as f:
        if f.getframerate() != 16000 or f.getsampwidth() != 2 or f.getnchannels() != 1:
            raise ValueError(f"{path.name} harus PCM 16-bit 16 kHz mono")
        data = f.readframes(f.getnframes())
    return np.frombuffer(data, dtype=np.int16).astype(np.float32) / 32768.0


def whisper_transcribe(audio_path: Path, duration_sec: float, vocabulary: list[str] | None = None,
                       language: str | None = None, on_progress=None, title: str | None = None) -> dict:
    lang = config.WHISPER_LANGUAGE or language or None
    if lang == "auto":
        lang = None
    vocab = [v for v in (vocabulary or []) if v][:50]
    segments, info = _whisper_model().transcribe(
        _load_wav(audio_path),
        language=lang,
        word_timestamps=True,
        vad_filter=True,  # lewati bagian senyap/musik → lebih cepat, lebih sedikit halusinasi
        beam_size=5,
        # Judul video + kosakata workspace membantu ejaan nama (pemain, klub, merek). Tanpa kata pengantar
        # berbahasa tertentu supaya tidak membelokkan deteksi bahasa.
        initial_prompt=_prompt(title, vocab),
        hotwords=" ".join(vocab) if vocab else None,
        condition_on_previous_text=False,  # cegah pengulangan berantai di audio panjang
    )
    words: list[dict] = []
    total = max(1.0, duration_sec)
    for seg in segments:  # generator: transkripsi berjalan selama diiterasi
        for i, w in enumerate(seg.words or []):
            text = w.word.strip()
            if not text:
                continue
            s, e = int(w.start * 1000), int(w.end * 1000)
            # Token tanpa spasi di depan = lanjutan kata sebelumnya ("Saint" + "-Germain", "1" + "-0").
            if i and words and not w.word[:1].isspace():
                prev = words[-1]
                prev["w"] += text
                prev["e"] = max(prev["e"], e)
                prev["c"] = round(min(prev["c"], float(w.probability)), 2)
                continue
            if words and s < words[-1]["e"]:
                s = words[-1]["e"]
            words.append({"w": text, "s": s, "e": max(e, s + 40), "sp": 0, "c": round(float(w.probability), 2)})
        if on_progress:
            on_progress(min(1.0, seg.end / total))
    # Diarization belum dipasang: semua kata ditandai satu pembicara.
    return {"language": info.language, "words": words, "speakers": [{"id": 0, "label": "Pembicara"}]}


def mock_transcribe(duration_sec: float, seed: str) -> dict:
    rng = random.Random(seed)
    total_ms = int(duration_sec * 1000)
    words: list[dict] = []
    t = rng.randint(300, 900)
    speaker = 0
    order = list(range(len(CORPUS)))
    rng.shuffle(order)
    para_i = 0

    while t < total_ms - 1500:
        para = CORPUS[order[para_i % len(order)]]
        para_i += 1
        for sentence in para:
            t = _emit_sentence(sentence, t, speaker, rng, words, total_ms)
            if t >= total_ms - 1500:
                break
            t += rng.randint(280, 750)  # jeda antar kalimat
        if t >= total_ms - 1500:
            break
        # pergantian pembicara + kadang filler dari host
        speaker = 1 - speaker
        if rng.random() < 0.5:
            t = _emit_sentence(rng.choice(FILLERS), t, speaker, rng, words, total_ms) + rng.randint(400, 900)
            speaker = 1 - speaker
        t += rng.randint(500, 1400)

    return {"language": "id", "words": words, "speakers": [{"id": 0, "label": "Tamu"}, {"id": 1, "label": "Host"}]}


def _emit_sentence(sentence: str, t: int, speaker: int, rng: random.Random, out: list, limit_ms: int) -> int:
    for token in sentence.split():
        bare = re.sub(r"[^\w-]", "", token.lower())
        dur = int(110 + 58 * len(bare) * rng.uniform(0.8, 1.2))
        if t + dur > limit_ms:
            return limit_ms
        conf = rng.uniform(0.86, 0.99)
        if bare in SLANG_LOW_CONF and rng.random() < 0.35:
            conf = rng.uniform(0.45, 0.62)
        out.append({"w": token, "s": t, "e": t + dur, "sp": speaker, "c": round(conf, 2)})
        t += dur + rng.randint(25, 90)
    return t
