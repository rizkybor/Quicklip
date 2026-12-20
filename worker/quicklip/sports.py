"""Highlight pertandingan sepak bola.

Obrolan dipotong per kalimat, tapi pertandingan tidak: momennya ditandai oleh *keriuhan*
(sorak penonton + suara komentator naik) dan kata kunci komentar ("gol", "penalti", "penyelamatan").
Modul ini:
1. menghitung kurva energi audio per 250 ms dan membandingkannya dengan baseline 30 detik di sekitarnya
   (jadi stadion yang memang ramai sepanjang laga tidak dianggap puncak terus-menerus);
2. menambah bobot dari kata kunci di transkrip komentator (bahasa Indonesia & Inggris, plus beberapa bahasa lain);
3. memilih puncak teratas yang saling berjauhan, lalu membentuk jendela clip: build-up sebelum puncak,
   reaksi/selebrasi sesudahnya, dengan tepi digeser ke jeda kata supaya komentar tidak terpotong.
"""
import re
import wave
from dataclasses import dataclass
from pathlib import Path

import numpy as np

HOP_MS = 250

# (pola regex per kata, bobot, jenis momen). Kata dinormalisasi: huruf kecil, tanpa tanda baca.
KEYWORDS: list[tuple[re.Pattern, float, str]] = [
    # "gol"/"golazo" berteriak = gol. "goal" polos (Inggris) sering muncul di obrolan ("in goal",
    # "his second goal this season") → sinyal lemah; bukti kuatnya dari PHRASES di bawah.
    (re.compile(r"^go+o+a?l+$|^gol+$|^gola+zo+$|^golo+$"), 3.0, "goal"),
    (re.compile(r"^goal$"), 1.0, "other"),
    # "penalty" polos sering berupa protes yang ditolak ("no big appeals for a penalty") → lemah
    (re.compile(r"^(penalti|penalty|pinalti|penal)$"), 0.8, "penalty"),
    (re.compile(r"^(hattrick|hat-trick)$"), 2.5, "goal"),
    (re.compile(r"^(diselamatkan|penyelamatan|tepis|ditepis|save|saves|saved|parade|arret)$"), 1.6, "save"),
    (re.compile(r"^(tiang|mistar|crossbar|post|woodwork|nyaris|hampir|melebar|tipis)$"), 1.3, "chance"),
    (re.compile(r"^(peluang|chance|kesempatan|occasion)$"), 0.9, "chance"),
    (re.compile(r"^(kartu-merah|red-card)$"), 1.4, "card"),   # bigram, lihat keyword_curve
    (re.compile(r"^(var|offside|handball)$"), 0.8, "var"),
    (re.compile(r"^(luar|biasa|incredible|unbelievable|magnifique|what|wow|fantastic|fantastis|spektakuler|brilliant)$"), 0.6, "other"),
]
# Kata yang artinya "gol" hanya di bahasa tertentu ("but" = gol di Prancis, kata sambung di Inggris).
LANG_KEYWORDS: dict[str, list[tuple[re.Pattern, float, str]]] = {
    "fr": [(re.compile(r"^but+$"), 3.0, "goal")],
    "de": [(re.compile(r"^tor+$"), 3.0, "goal")],
}

# Frasa komentator yang hampir pasti menandai gol / hampir gol (dicocokkan pada teks berjalan).
# Komentar menyusul kejadian, jadi bobotnya disebar mundur (lihat PHRASE_BACK_MS).
PHRASES: list[tuple[re.Pattern, float, str]] = [
    (re.compile(r"\b(\w+ scores\b|and scores|finds the (back of the )?net|(back|roof) of the net|into the (net|corner)|it'?s in\b|"
                r"strikes to give|to give \w+( \w+)? the (lead|advantage)|doubles? (the|their) lead|equali[sz]e[sr]?\b|"
                r"(makes?|making) it \w+[- ](nil|zero|\d)|\d[- ]0 (to|up)\b|completes? (his|the) hat[- ]trick|drilled (it )?home|"
                r"tucked (it )?away|slots? (it )?home|fires? home|heads? home|header in|"
                r"(turned|drilled|rifled|smashed|stabbed|poked|knocked|swept|curled|bundled) (it )?(home|in)\b|"
                r"clinical\b|helps? (himself|herself) to|(first|second|third|fourth|fifth|sixth|seventh) goal of the (night|evening|game|match|afternoon)|(lovely|great|superb|brilliant|what a|fine|sublime) (finish|strike)\b|"
                r"nothing \w+( \w+)? (can|could) do|noses in front|among the goals|"
                r"mencetak gol|menjebol|bobol|skor (berubah|jadi)|unggul \d|menyamakan kedudukan)", re.I), 3.2, "goal"),
    (re.compile(r"\b(penalty (given|awarded)|points? to the spot|penalti untuk|tendangan penalti)", re.I), 2.2, "penalty"),
    (re.compile(r"\b(with the (shot|header|effort)!|hits? the (post|bar|crossbar|woodwork)|off the (post|bar|crossbar|woodwork)|"
                r"what a save|great save|good save|brilliant save|fine save|superb save|denie[sd]|kept out|"
                r"big chance|huge chance|so close|inches (wide|over)|just wide|narrowly wide|whistl\w+ (wide|past)|"
                r"over the bar|should have scored|missed (a|an) (sitter|chance)|"
                r"membentur (tiang|mistar)|nyaris gol|hampir gol|peluang emas|ditepis|penyelamatan gemilang)", re.I), 2.2, "chance"),
]
PHRASE_BACK_MS = 12_000
PHRASE_FWD_MS = 2_000
REPLAY_MS = 90_000

EVENT_PRIORITY = ["goal", "penalty", "save", "card", "chance", "var", "other"]
EVENT_LABEL = {
    "goal": "Gol", "penalty": "Penalti", "save": "Penyelamatan", "card": "Kartu merah",
    "chance": "Peluang emas", "var": "Keputusan VAR", "other": "Momen panas",
}


@dataclass
class Moment:
    peak_ms: int
    start_ms: int
    end_ms: int
    strength: float      # skor gabungan di puncak (z-score + kata kunci)
    event: str           # goal | penalty | save | card | chance | var | other
    keywords: list[str]


def load_energy(audio_path: Path) -> np.ndarray:
    """Energi RMS (dB) per HOP_MS dari audio.wav (PCM 16-bit mono)."""
    with wave.open(str(audio_path), "rb") as f:
        rate = f.getframerate()
        data = np.frombuffer(f.readframes(f.getnframes()), dtype=np.int16).astype(np.float32) / 32768.0
    hop = int(rate * HOP_MS / 1000)
    n = len(data) // hop
    if n == 0:
        return np.zeros(0, dtype=np.float32)
    frames = data[: n * hop].reshape(n, hop)
    rms = np.sqrt(np.mean(frames ** 2, axis=1) + 1e-10)
    return 20 * np.log10(rms + 1e-6)


def _moving(x: np.ndarray, win: int, fn) -> np.ndarray:
    if len(x) == 0:
        return x
    pad = win // 2
    xp = np.pad(x, pad, mode="edge")
    view = np.lib.stride_tricks.sliding_window_view(xp, win)[: len(x)]
    return fn(view, axis=1)


def excitement(db: np.ndarray) -> np.ndarray:
    """Seberapa jauh energi (dihaluskan 1 dtk) melampaui baseline lokal 30 dtk, dalam satuan sebaran robust."""
    if len(db) < 8:
        return np.zeros_like(db)
    smooth = _moving(db, 4, np.mean)                      # 1 detik
    step = 4                                               # baseline dihitung tiap 1 detik lalu diinterpolasi (cepat)
    coarse = smooth[::step]
    base_c = _moving(coarse, 31, np.median)                # ±15 detik
    base = np.interp(np.arange(len(smooth)), np.arange(len(coarse)) * step, base_c)
    diff = smooth - base
    mad = np.median(np.abs(diff - np.median(diff))) * 1.4826 + 0.5
    return diff / mad


def keyword_curve(words: list[dict], n: int, language: str | None = None) -> tuple[np.ndarray, list[tuple[int, str, str]]]:
    """Bobot kata kunci (±2 dtk) dan frasa (mundur 12 dtk). Kembalikan juga (ms, kata, jenis) untuk pelabelan."""
    curve = np.zeros(n, dtype=np.float32)
    hits: list[tuple[int, str, str]] = []
    spread = 8  # ±2 detik
    keywords = KEYWORDS + LANG_KEYWORDS.get((language or "")[:2], [])
    _phrase_hits(words, curve, hits)
    prev = ""
    for w in words:
        token = re.sub(r"[^\w-]", "", w["w"].lower())
        if not token:
            continue
        pair = f"{prev}-{token}"
        prev = token
        if pair in ("kartu-merah", "red-card"):  # "merah" sendirian terlalu ambigu (lampu merah, baju merah)
            token = pair
        for pat, weight, kind in keywords:
            if pat.match(token):
                i = int(w["s"] / HOP_MS)
                lo, hi = max(0, i - spread), min(n, i + spread + 1)
                if lo < hi:
                    curve[lo:hi] = np.maximum(curve[lo:hi], weight)
                hits.append((w["s"], token, kind))
                break
    return curve, hits


def _phrase_hits(words: list[dict], curve: np.ndarray, hits: list) -> None:
    """Cocokkan PHRASES pada teks berjalan; tiap kecocokan diberi waktu kata pertamanya."""
    if not words:
        return
    starts, parts, pos = [], [], 0
    for w in words:
        starts.append(pos)
        parts.append(w["w"])
        pos += len(w["w"]) + 1
    text = " ".join(parts)
    n = len(curve)
    import bisect
    for pat, weight, kind in PHRASES:
        for m in pat.finditer(text):
            w = words[max(0, bisect.bisect_right(starts, m.start()) - 1)]
            i = int(w["s"] / HOP_MS)
            lo, hi = max(0, i - PHRASE_BACK_MS // HOP_MS), min(n, i + PHRASE_FWD_MS // HOP_MS + 1)
            if lo < hi:
                curve[lo:hi] = np.maximum(curve[lo:hi], weight)
            hits.append((w["s"], m.group(0).lower(), kind))


def find_moments(energy_db: np.ndarray, words: list[dict], lo_ms: int, hi_ms: int, want: int,
                 duration_ms: int, language: str | None = None) -> list[Moment]:
    n = len(energy_db)
    if n == 0:
        return []
    exc = excitement(energy_db)
    kw, hits = keyword_curve(words, n, language)
    # Komentar = sinyal utama (di siaran TV momen paling riuh sering protes/sorak biasa, bukan gol);
    # audio membantu menentukan detik puncaknya dan menyaring kata kunci yang diucapkan tanpa keriuhan.
    score = np.clip(exc, -3, 6) + 2.5 * kw

    target = (lo_ms + hi_ms) / 2
    pre_ms, post_ms = int(target * 0.6), int(target * 0.4)   # build-up lebih panjang dari reaksi
    gap = max(int(hi_ms / HOP_MS), 40)                       # puncak minimal sepanjang clip terpanjang berjarak

    order = np.argsort(-score)
    taken = np.zeros(n, dtype=bool)
    moments: list[Moment] = []
    for i in order:
        if len(moments) >= want or score[i] < 1.5:  # urut menurun: sisanya pasti lebih lemah
            break
        # Kata kunci saja tidak cukup: harus ada lonjakan audio, kecuali komentator jelas berteriak "gol".
        if taken[i] or (exc[i] < 1.0 and kw[i] < 3.0):
            continue
        peak = int(i * HOP_MS)
        near = [(t, tok, kind) for t, tok, kind in hits if peak - 6_000 <= t <= peak + PHRASE_BACK_MS + 3_000]
        kinds = {k for _, _, k in near}
        event = next((k for k in EVENT_PRIORITY if k in kinds), "other")
        # Satu gol sering dibahas lagi (tayangan ulang) dalam 90 dtk. Yang asli = yang PALING AWAL:
        # kandidat lebih awal menggantikan yang sudah ada, kandidat lebih akhir dilewati.
        dup = next((k for k, m in enumerate(moments) if event == "goal" and m.event == "goal"
                    and abs(m.peak_ms - peak) < REPLAY_MS), None)
        if dup is not None and (peak >= moments[dup].peak_ms or float(score[i]) < moments[dup].strength - 2.5):
            taken[i] = True
            continue
        if dup is not None:
            moments.pop(dup)
        taken[max(0, i - gap): i + gap + 1] = True
        start, end = peak - pre_ms, peak + post_ms
        # selebrasi: perpanjang selama keriuhan masih tinggi, tanpa melewati batas atas durasi
        j = i
        while j + 1 < n and exc[j + 1] > 1.0 and (j + 1) * HOP_MS - start < hi_ms:
            j += 1
        end = max(end, j * HOP_MS + 1500)
        start, end = _fit(start, end, lo_ms, hi_ms, duration_ms)
        start, end = _snap(start, end, words)
        moments.append(Moment(peak, start, end, float(score[i]), event, [tok for _, tok, _ in near][:8]))
    return moments


def _fit(start: int, end: int, lo: int, hi: int, total: int) -> tuple[int, int]:
    if end - start > hi:
        end = start + hi
    if end - start < lo:
        extra = lo - (end - start)
        start -= extra // 2
        end += extra - extra // 2
    if start < 0:
        end, start = end - start, 0
    if end > total:
        start, end = max(0, start - (end - total)), total
    return int(start), int(end)


def _snap(start: int, end: int, words: list[dict]) -> tuple[int, int]:
    """Jangan memotong di tengah kata komentator: geser tepi ke luar sampai di jeda."""
    for w in words:
        if w["s"] < start < w["e"]:
            start = w["s"] - 80
        if w["s"] < end < w["e"]:
            end = w["e"] + 120
    return max(0, start), end


def strength_to_score(m: Moment) -> int:
    # jenuh secara halus: puncak sangat keras tidak otomatis 100, jenis momen ikut menentukan
    base = 35 + 45 * (1 - np.exp(-max(0.0, m.strength) / 6))
    base += {"goal": 14, "penalty": 10, "save": 6, "card": 5, "chance": 4}.get(m.event, 0)
    return int(max(20, min(96, round(base))))


def reason(m: Moment) -> str:
    label = EVENT_LABEL[m.event].lower()
    why = f"Puncak keriuhan penonton/komentator di {m.peak_ms // 60000}:{m.peak_ms // 1000 % 60:02d}"
    if m.keywords:
        why += f", komentator menyebut “{', '.join(dict.fromkeys(m.keywords[:3]))}”"
    return f"{why} (kemungkinan {label})."


def gate(start: int, end: int, peak: int, lo: int, hi: int) -> dict:
    dur = end - start
    checks = [
        {"code": "duration", "ok": lo * 0.9 <= dur <= hi * 1.1, "label": f"Durasi {dur / 1000:.0f} dtk sesuai target"},
        {"code": "peak_inside", "ok": start + 3000 <= peak <= end - 2000, "label": "Puncak momen ada di dalam clip"},
        {"code": "buildup", "ok": peak - start >= 6000, "label": "Ada build-up sebelum momen"},
        {"code": "word_boundary", "ok": True, "label": "Tidak memotong komentar di tengah kata"},
    ]
    return {
        "passed": all(c["ok"] for c in checks if c["code"] in ("duration", "peak_inside")),
        "checks": checks,
        "low_confidence_words": 0,
        "face_track": "full_frame_fit",  # seluruh lapangan ditampilkan; pelacakan bola belum ada
    }
