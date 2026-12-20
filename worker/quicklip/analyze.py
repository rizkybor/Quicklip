"""Pencarian momen + quality gate + metadata (FR-AI-02/03/04, FR-QUAL, FR-META).

Provider "claude" meminta Claude memilih rentang kalimat + skor + judul (lihat llm.py).
Provider "mock" memakai heuristik transparan (hook, angka, kontras, topik, konteks mandiri)
supaya hasilnya masuk akal tanpa LLM. Keduanya menghasilkan Candidate yang sama, lalu melewati
dedupe + quality gate + slop guard yang sama di sini.
"""
import random
import re
from dataclasses import dataclass, field

from . import config
from .slop import title_issues

TARGETS = {"15-30": (15_000, 30_000), "30-60": (30_000, 60_000), "60-90": (60_000, 90_000), "90-180": (90_000, 180_000)}
MAX_CLIP_MS = 180_000  # batas keras setiap clip: 3 menit
CONNECTIVES = {"jadi", "nah", "terus", "karena", "dan", "itu", "tapi", "makanya", "iya", "oke", "hmm", "setelah"}
CONTRAST = {"salah", "padahal", "jangan", "bukan", "jujur", "gagal", "jarang", "takut", "panik", "alarm"}
TOPICS = {
    "dana darurat": ("Dana darurat", "#danadarurat"), "reksa dana": ("Reksa dana", "#reksadana"),
    "investasi": ("Investasi", "#investasi"), "gaji": ("Gaji", "#gaji"), "resign": ("Resign", "#karier"),
    "subscriber": ("Subscriber", "#youtuber"), "algoritma": ("Algoritma YouTube", "#youtube"),
    "shorts": ("YouTube Shorts", "#youtubeshorts"), "utang": ("Utang", "#keuangan"), "cicilan": ("Cicilan", "#keuangan"),
    "bisnis": ("Bisnis", "#bisnis"), "pelanggan": ("Pelanggan", "#bisnis"), "ai": ("AI", "#ai"),
    "editor": ("Editor video", "#editing"), "pajak": ("Pajak", "#pajak"), "freelancer": ("Freelancer", "#freelance"),
    "olahraga": ("Olahraga", "#kebiasaan"), "kalender": ("Kebiasaan", "#produktif"), "tabungan": ("Tabungan", "#keuangan"),
}
NUMBER_WORDS = {"satu", "dua", "tiga", "lima", "enam", "delapan", "seratus", "seribu", "puluh", "juta", "ribu", "persen", "kali"}


@dataclass
class Sentence:
    words: list
    first: int  # index kata pertama di transkrip
    @property
    def text(self): return " ".join(w["w"] for w in self.words)
    @property
    def s(self): return self.words[0]["s"]
    @property
    def e(self): return self.words[-1]["e"]


@dataclass
class Candidate:
    sentences: list
    score: int = 0
    reason: str = ""
    standalone: bool = True
    quality: dict = field(default_factory=dict)
    meta: dict | None = None  # judul/hashtag/deskripsi dari LLM (None = buat dengan heuristik)
    # Mode olahraga: jendela waktu bebas (bukan per kalimat)
    start_ms: int | None = None
    end_ms: int | None = None
    span_words: list | None = None
    event: str | None = None
    peak_ms: int | None = None
    @property
    def s(self): return self.start_ms if self.start_ms is not None else self.sentences[0].s
    @property
    def e(self): return self.end_ms if self.end_ms is not None else self.sentences[-1].e
    @property
    def text(self): return " ".join(w["w"] for w in self.words)
    @property
    def words(self):
        return self.span_words if self.span_words is not None else [w for x in self.sentences for w in x.words]
    @property
    def is_sports(self): return self.start_ms is not None


def split_sentences(words: list) -> list[Sentence]:
    out, cur, first = [], [], 0
    for i, w in enumerate(words):
        if not cur:
            first = i
        cur.append(w)
        nxt = words[i + 1] if i + 1 < len(words) else None
        boundary = re.search(r"[.?!]$", w["w"]) or nxt is None or nxt["s"] - w["e"] > 700 or nxt["sp"] != w["sp"]
        if boundary:
            out.append(Sentence(cur, first))
            cur = []
    return out


def provider(settings: dict) -> str:
    """Penganalisis per job: "ai" → claude, "local" → heuristik lokal (audio + kata kunci, tanpa API).
    Job lama tanpa pilihan mengikuti ANALYZE_PROVIDER di .env."""
    mode = settings.get("analysis")
    if mode == "ai":
        return "claude"
    if mode == "local":
        return "mock"
    if config.ANALYZE_PROVIDER not in ("claude", "mock"):
        raise ValueError(f"ANALYZE_PROVIDER tidak dikenal: '{config.ANALYZE_PROVIDER}' (pilih claude atau mock).")
    return config.ANALYZE_PROVIDER


def find_candidates(words: list, settings: dict, seed: str, video_title: str | None = None,
                    audio_path=None, duration_ms: int | None = None) -> list[Candidate]:
    lo, hi = TARGETS.get(settings.get("duration", "30-60"), TARGETS["30-60"])
    if settings.get("content_type") == "sports":
        return sports_candidates(words, settings, lo, hi, video_title, audio_path, duration_ms)
    if provider(settings) == "claude":
        return claude_candidates(words, settings, lo, hi, video_title)

    sentences = split_sentences(words)
    stop = {"cari", "cariin", "momen", "bahas", "tentang", "soal", "yang", "waktu", "bintang", "tamu", "pas", "saat", "ngomongin", "bagian"}
    prompt_terms = [t for t in re.findall(r"\w+", (settings.get("prompt") or "").lower()) if len(t) > 2 and t not in stop]
    rng = random.Random(seed)
    cands: list[Candidate] = []

    for i in range(len(sentences)):
        group: list[Sentence] = []
        for j in range(i, len(sentences)):
            group.append(sentences[j])
            dur = group[-1].e - group[0].s
            if dur > hi:
                break
            if dur >= lo:
                cands.append(score(Candidate(list(group)), prompt_terms, rng))
                # beberapa panjang alternatif dari titik awal yang sama
                if dur >= (lo + hi) / 2:
                    break

    return select(cands, lo, hi, int(settings.get("max_clips", 10)))


def claude_candidates(words: list, settings: dict, lo: int, hi: int, video_title: str | None) -> list[Candidate]:
    from . import llm

    sentences = split_sentences(words)
    max_clips = int(settings.get("max_clips", 10))
    raw = llm.pick_moments(sentences, lo, hi, max_clips + 4, prompt=settings.get("prompt"),
                           vocabulary=settings.get("vocabulary"), video_title=video_title)
    cands = [
        Candidate(sentences[r["start_sentence"]: r["end_sentence"] + 1], score=r["viral_score"],
                  reason=r["reason"].strip()[:300], standalone=bool(r["standalone_context"]), meta=r)
        for r in raw
    ]
    return select(cands, lo, hi, max_clips)


def sports_candidates(words: list, settings: dict, lo: int, hi: int, video_title: str | None,
                      audio_path, duration_ms: int | None = None) -> list[Candidate]:
    from . import sports

    max_clips = int(settings.get("max_clips", 10))
    energy = sports.load_energy(audio_path)
    total = duration_ms or len(energy) * sports.HOP_MS
    use_claude = provider(settings) == "claude" and bool(words)
    # Dengan Claude sebagai penyaring, kumpulan kandidat dibuat lebar supaya gol tidak terlewat
    # (biaya tetap kecil: hanya potongan komentar di sekitar tiap puncak yang dikirim).
    pool = max(3 * max_clips, 18) if use_claude else max(2 * max_clips, max_clips + 4)
    moments = sports.find_moments(energy, words, lo, hi, pool, total, settings.get("detected_language"))
    cands = []
    for m in moments:
        span = [w for w in words if w["s"] >= m.start_ms and w["e"] <= m.end_ms]
        c = Candidate([], score=sports.strength_to_score(m), reason=sports.reason(m), standalone=True,
                      start_ms=m.start_ms, end_ms=m.end_ms, span_words=span, event=m.event, peak_ms=m.peak_ms)
        c.meta = {"event": m.event, "keywords": m.keywords, "strength": round(m.strength, 2)}
        cands.append(c)

    # Tanpa komentar sama sekali tidak ada yang bisa dinilai Claude: pakai heuristik saja (0 token).
    if use_claude and any(c.words for c in cands):
        from . import llm

        reviews = llm.review_sports(cands, video_title, settings.get("vocabulary"), settings.get("prompt"))
        for c, r in zip(cands, reviews):
            if r is None:
                continue
            if not r["keep"]:
                c.score = min(c.score, 30)
            else:
                c.score = r["viral_score"]
            c.reason = r["reason"].strip()[:300] or c.reason
            c.event = r.get("event") or c.event
            c.meta = {**c.meta, **r, "event": c.event}
    return select(cands, lo, hi, max_clips)


def score(c: Candidate, prompt_terms: list[str], rng: random.Random) -> Candidate:
    first = c.sentences[0]
    first_words = [re.sub(r"[^\w]", "", w["w"].lower()) for w in first.words]
    low = c.text.lower()
    tokens = set(re.findall(r"[\w-]+", low))
    reasons, s = [], 30.0

    if first.text.endswith("?") or any(w in first_words for w in ("kenapa", "gimana", "kapan", "apa")):
        s += 14; reasons.append("dibuka dengan pertanyaan")
    opening = set(re.findall(r"[\w-]+", " ".join(x.text for x in c.sentences[:2]).lower()))
    if set(first_words) & CONTRAST:
        s += 16; reasons.append("hook berisi kontras/pengakuan")
    elif tokens & CONTRAST:
        s += 5; reasons.append("ada kontras")
    if opening & NUMBER_WORDS or re.search(r"\d", " ".join(first_words)):
        s += 9; reasons.append("angka konkret di awal")
    elif tokens & NUMBER_WORDS:
        s += 3
    topics = topics_in(low)
    if topics:
        s += 8 if len(topics) <= 2 else 2
        reasons.append("topik jelas: " + TOPICS[topics[0]][0])
    # Clip yang menyeberang ke topik/pembicara lain terasa seperti potongan acak.
    breaks = sum(1 for a, b in zip(c.sentences, c.sentences[1:]) if b.s - a.e > 1000 or b.words[0]["sp"] != a.words[-1]["sp"])
    if breaks:
        s -= 16 * breaks; reasons.append("pindah topik/pembicara di tengah")
    c.standalone = first_words[0] not in CONNECTIVES and len(first.words) >= 4
    if not c.standalone:
        s -= 22; reasons.append("butuh konteks sebelumnya")
    if not c.text.rstrip().endswith((".", "?", "!")):
        s -= 8
    if prompt_terms and any(re.search(rf"\b{re.escape(t)}\b", low) for t in prompt_terms):
        s += 18; reasons.append("cocok dengan prompt")
    s += rng.uniform(-6, 6)

    c.score = int(max(5, min(97, round(s))))
    c.reason = "; ".join(reasons).capitalize() or "Segmen percakapan biasa"
    return c


def select(cands: list[Candidate], lo: int, hi: int, max_clips: int) -> list[Candidate]:
    """Dedupe (overlap waktu > 50% atau kemiripan kata > 0,85) + quality gate (FR-QUAL-01/03)."""
    chosen: list[Candidate] = []
    for c in sorted(cands, key=lambda x: -x.score):
        dup = False
        for k in chosen:
            overlap = max(0, min(c.e, k.e) - max(c.s, k.s))
            if overlap > 0.5 * min(c.e - c.s, k.e - k.s) or jaccard(c.text, k.text) > 0.85:
                dup = True
                break
        if dup:
            continue
        c.quality = sports_gate(c, lo, hi) if c.is_sports else quality_gate(c, lo, hi)
        if not c.quality["passed"]:
            continue
        chosen.append(c)
        # tampilkan max_clips terbaik + beberapa kandidat lain untuk tab "Kandidat lain"
        if len(chosen) >= max_clips + 4:
            break
    return chosen


def sports_gate(c: Candidate, lo: int, hi: int) -> dict:
    from .sports import gate

    return gate(c.s, c.e, c.peak_ms if c.peak_ms is not None else (c.s + c.e) // 2, lo, hi)


def quality_gate(c: Candidate, lo: int, hi: int) -> dict:
    words = c.words
    dur = c.e - c.s
    max_gap = max((b["s"] - a["e"] for a, b in zip(words, words[1:])), default=0)
    low_conf = sum(1 for w in words if w["c"] < 0.65)
    checks = [
        {"code": "word_boundary", "ok": True, "label": "Mulai & berhenti di batas kalimat"},
        {"code": "duration", "ok": lo * 0.9 <= dur <= hi * 1.1, "label": f"Durasi {dur / 1000:.0f} dtk sesuai target"},
        {"code": "silence", "ok": max_gap <= 2000, "label": "Tidak ada senyap > 2 dtk"},
        {"code": "hook", "ok": c.sentences[0].e - c.s <= 6000 or c.score >= 70, "label": "Hook muncul di awal"},
        {"code": "standalone", "ok": c.standalone, "label": "Bisa dipahami tanpa video asli"},
    ]
    hard = {"word_boundary", "duration", "silence"}
    return {
        "passed": all(x["ok"] for x in checks if x["code"] in hard),
        "checks": checks,
        "low_confidence_words": low_conf,
        "face_track": "center_fallback",  # deteksi wajah belum dipasang: crop tengah (PRD fallback)
    }


def topics_in(low: str) -> list[str]:
    """Topik urut dari yang paling sering disebut (cocok per kata utuh, jadi "ai" tidak cocok di "pakai")."""
    counts = {k: len(re.findall(rf"\b{re.escape(k)}\b", low)) for k in TOPICS}
    return [k for k, n in sorted(counts.items(), key=lambda x: -x[1]) if n > 0]


def jaccard(a: str, b: str) -> float:
    sa, sb = set(re.findall(r"\w+", a.lower())), set(re.findall(r"\w+", b.lower()))
    return len(sa & sb) / max(1, len(sa | sb))


def metadata(c: Candidate, video_title: str) -> dict:
    """FR-META-02/03/04: 3 opsi judul berbeda gaya, 3–5 hashtag dengan #Shorts, kredit video asli."""
    if c.is_sports:
        return sports_metadata(c, video_title)
    if c.meta:
        llm_meta = _llm_metadata(c, video_title)
        if llm_meta:
            return llm_meta
    low = c.text.lower()
    topics = topics_in(low)
    topic_label = TOPICS[topics[0]][0] if topics else "Obrolan"
    first = c.sentences[0].text.rstrip(".")
    question = next((s.text for s in c.sentences if s.text.endswith("?")), None)
    quote = first if len(first) <= 70 else " ".join(first.split()[:10]) + "…"

    options = [
        {"style": "informatif", "title": _cap(f"{topic_label}: {_gist(c)}")},
        {"style": "pertanyaan", "title": _cap(question or f"Kenapa {topic_label.lower()} perlu dipikirkan dari awal?")},
        {"style": "kutipan", "title": f"“{quote}”"},
    ]
    options = [o for o in options if not title_issues(o["title"])] or options[:1]
    tags = ["#Shorts"] + list(dict.fromkeys(TOPICS[t][1] for t in topics))[:3]
    if len(tags) < 3:
        tags += [t for t in ["#podcast", "#ngobrol"] if t not in tags][: 3 - len(tags)]

    return {
        "title": options[0]["title"][:100],
        "title_options": [{**o, "title": o["title"][:100]} for o in options],
        "description": f"{first}.\n\nPotongan dari: {video_title}",
        "hashtags": tags[:5],
    }


def sports_metadata(c: Candidate, video_title: str) -> dict:
    """Metadata highlight. Judul dari Claude bila ada (lewat slop guard), selain itu templat jujur per jenis momen."""
    from .sports import EVENT_LABEL

    m = c.meta or {}
    if m.get("titles"):
        llm_meta = _llm_metadata(c, video_title)
        if llm_meta:
            llm_meta["hashtags"] = list(dict.fromkeys(llm_meta["hashtags"] + ["#sepakbola"]))[:5]
            return llm_meta
    label = EVENT_LABEL.get(c.event or "other", "Momen panas")
    match = _short_title(video_title)
    minute = f"{c.peak_ms // 60000}'" if c.peak_ms is not None else ""
    shout = next((k for k in (m.get("keywords") or []) if len(k) >= 3), None)
    options = [
        {"style": "informatif", "title": f"{label} {match}".strip()},
        {"style": "pertanyaan", "title": f"Bagaimana {label.lower()} ini terjadi?"},
        {"style": "kutipan", "title": f"“{shout.capitalize()}!” — {label} menit {minute}" if shout and minute else f"Detik-detik {label.lower()} {match}".strip()},
    ]
    options = [{**o, "title": o["title"][:100]} for o in options if not title_issues(o["title"])] or options[:1]
    tag = {"goal": "#gol", "penalty": "#penalti", "save": "#kiper", "card": "#kartumerah"}.get(c.event or "", "#highlight")
    return {
        "title": options[0]["title"],
        "title_options": options,
        "description": f"{label} {('pada menit ' + minute) if minute else ''} dari {video_title}.".replace("  ", " "),
        "hashtags": ["#Shorts", "#sepakbola", "#football", tag][:5],
    }


def _short_title(title: str | None) -> str:
    t = re.split(r"\s+[|I]\s+|\s+–\s+", title or "")[0].strip()
    return ("— " + t[:60]) if t else ""


def _llm_metadata(c: Candidate, video_title: str) -> dict | None:
    """Metadata dari Claude, tetap lewat slop guard. None jika tidak ada judul yang lolos (pakai heuristik)."""
    m = c.meta or {}
    options, seen = [], set()
    for o in m.get("titles", []):
        title = " ".join(str(o.get("title", "")).split())[:100]
        if title and title.lower() not in seen and not title_issues(title):
            seen.add(title.lower())
            options.append({"style": o.get("style", "informatif"), "title": title})
    if not options:
        return None

    tags = ["#Shorts"]
    for t in m.get("hashtags", []):
        t = "#" + re.sub(r"[^\w]", "", str(t).lstrip("#"))
        if len(t) > 2 and t.lower() not in (x.lower() for x in tags):
            tags.append(t)
    if len(tags) < 3:
        tags += [t for t in ["#podcast", "#ngobrol"] if t not in tags][: 3 - len(tags)]
    desc = " ".join(str(m.get("description", "")).split())[:400] or c.sentences[0].text

    return {
        "title": options[0]["title"],
        "title_options": options,
        "description": f"{desc}\n\nPotongan dari: {video_title}",
        "hashtags": tags[:5],
    }


def _gist(c: Candidate) -> str:
    # kalimat terakhir biasanya berisi kesimpulan; pakai versi pendeknya
    last = c.sentences[-1].text.rstrip(".")
    words = last.split()
    if words and words[0].lower().strip(",") in CONNECTIVES:
        words = words[1:]
    gist = " ".join(words[:11])
    return gist[0].lower() + gist[1:] if gist else ""


def _cap(s: str) -> str:
    return s[0].upper() + s[1:] if s else s
