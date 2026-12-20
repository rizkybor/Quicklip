"""Analisis niche video + referensi judul per clip.

Mode "local": klasifikasi kata kunci tanpa AI, dengan formula judul yang terbukti umum dipakai
di tiap niche Shorts. Mode "ai": satu panggilan Claude (effort rendah) dengan konteks ringkas:
judul video, cuplikan transkrip yang tersebar, dan maksimal 8 clip teratas.
"""
from __future__ import annotations

import logging
import re

from . import api, llm

log = logging.getLogger("quicklip.niche")

# key -> definisi niche. Kata kunci lintas bahasa (id/en + istilah sepak bola Eropa).
NICHES: dict[str, dict] = {
    "sepak_bola": {
        "name": "Sepak bola",
        "audience": "Penggemar sepak bola yang ingin melihat gol dan momen penting tanpa menonton 90 menit.",
        "keywords": ["gol", "goal", "golazo", "penalti", "penalty", "pénalty", "striker", "liga", "league", "ligue",
                     "piala", "cup", "coupe", "copa", "timnas", "offside", "hors-jeu", "kiper", "keeper", "gardien",
                     "corner", "tendangan", "assist", "pertandingan", "match", "stadion", "stadium", "champions",
                     "premier league", "serie a", "la liga", "psg", "madrid", "barcelona", "manchester", "liverpool",
                     "bayern", "juventus", "arsenal", "chelsea", "persib", "persija", "frappe", "tir", "ballon"],
        "hashtags": ["#sepakbola", "#football", "#highlight"],
        "formulas": [
            ("Gol [pemain] | [laga]", "Gol {pemain} | {laga}"),
            ("[Pemain] cetak gol di [kompetisi]", "{pemain} cetak gol di {kompetisi}"),
            ("Aksi [pemain] di laga [laga]", "Aksi {pemain} di laga {laga}"),
            ("[Laga]: highlight [kompetisi]", "{laga}: highlight {kompetisi}"),
        ],
    },
    "gaming": {
        "name": "Gaming",
        "audience": "Pemain game yang mencari momen seru, trik, dan highlight gameplay.",
        "keywords": ["game", "gaming", "gameplay", "mabar", "ranked", "rank", "mobile legends", "pubg", "free fire",
                     "valorant", "minecraft", "roblox", "boss", "savage", "maniac", "hero", "skin", "push rank",
                     "player", "level", "clutch"],
        "hashtags": ["#gaming", "#gameplay"],
        "formulas": [
            ("Momen [aksi] di [game]", "Momen {topik}"),
            ("Cara [trik] di [game] dalam [waktu]", "Cara {topik}"),
            ("[Pemain] [aksi] saat [situasi]", "{topik} di detik terakhir"),
        ],
    },
    "bisnis": {
        "name": "Bisnis & keuangan",
        "audience": "Pekerja muda dan calon pengusaha yang ingin belajar mengelola uang dan usaha.",
        "keywords": ["bisnis", "usaha", "investasi", "saham", "uang", "cuan", "profit", "untung", "rugi", "startup",
                     "marketing", "jualan", "omzet", "kripto", "crypto", "finansial", "keuangan", "gaji", "modal",
                     "business", "invest", "money", "founder", "ceo", "karyawan", "umkm"],
        "hashtags": ["#bisnis", "#keuangan", "#investasi"],
        "formulas": [
            ("[Angka] pelajaran [topik] dari [narasumber]", "Pelajaran {topik}"),
            ("Kenapa [masalah] dan cara mengatasinya", "Kenapa {topik}?"),
            ("[Narasumber]: [kutipan singkat]", "{topik}, menurut praktisi"),
        ],
    },
    "teknologi": {
        "name": "Teknologi",
        "audience": "Pengguna gadget dan pekerja digital yang mengikuti perkembangan teknologi.",
        "keywords": ["teknologi", "technology", "gadget", "smartphone", "laptop", "aplikasi", "app", "coding",
                     "programmer", "software", "iphone", "android", "chip", "kecerdasan buatan", "ai", "robot",
                     "internet", "server", "website", "data"],
        "hashtags": ["#teknologi", "#tech"],
        "formulas": [
            ("[Produk/teknologi]: [fakta utama]", "{topik}: yang perlu kamu tahu"),
            ("Cara kerja [teknologi] dalam [waktu]", "Cara kerja {topik}"),
            ("[Teknologi] vs [teknologi]: mana yang lebih [kriteria]", "{topik}, dijelaskan singkat"),
        ],
    },
    "edukasi": {
        "name": "Edukasi & pengetahuan",
        "audience": "Pelajar dan penonton umum yang suka fakta dan penjelasan singkat.",
        "keywords": ["belajar", "sains", "sejarah", "fakta", "ilmu", "penjelasan", "penelitian", "riset", "teori",
                     "tutorial", "cara", "kenapa", "bagaimana", "science", "history", "fisika", "biologi", "kimia"],
        "hashtags": ["#edukasi", "#faktaunik"],
        "formulas": [
            ("Kenapa [fenomena]? Ini penjelasannya", "Kenapa {topik}?"),
            ("[Angka] fakta tentang [topik]", "Fakta tentang {topik}"),
            ("Cara [hasil] tanpa [hambatan]", "Cara memahami {topik}"),
        ],
    },
    "pengembangan_diri": {
        "name": "Pengembangan diri",
        "audience": "Anak muda yang ingin lebih produktif, disiplin, dan percaya diri.",
        "keywords": ["sukses", "mindset", "motivasi", "mimpi", "disiplin", "kebiasaan", "produktif", "mental",
                     "percaya diri", "gagal", "karier", "tujuan", "habit", "fokus", "malas"],
        "hashtags": ["#pengembangandiri", "#produktif"],
        "formulas": [
            ("Kebiasaan [hasil] yang [jarang dilakukan]", "Kebiasaan {topik}"),
            ("Kalau kamu [masalah], coba [solusi]", "{topik}: coba cara ini"),
            ("[Narasumber] tentang [topik]", "{topik}, dari pengalaman nyata"),
        ],
    },
    "religi": {
        "name": "Religi & kajian",
        "audience": "Penonton yang mencari pengingat dan kajian singkat untuk sehari-hari.",
        "keywords": ["allah", "nabi", "islam", "quran", "al-quran", "ustadz", "ustaz", "sholat", "salat", "doa",
                     "dakwah", "kajian", "iman", "sedekah", "puasa", "ramadhan", "tuhan", "gereja", "rohani"],
        "hashtags": ["#kajian", "#pengingat"],
        "formulas": [
            ("[Topik] menurut [sumber]", "{topik}, pengingat singkat"),
            ("Amalan [hasil] yang sering terlupa", "Amalan {topik}"),
            ("Pesan [narasumber] tentang [topik]", "Pesan tentang {topik}"),
        ],
    },
    "kuliner": {
        "name": "Kuliner",
        "audience": "Pencinta makanan yang mencari resep, review, dan tempat makan.",
        "keywords": ["makan", "masak", "resep", "makanan", "kuliner", "enak", "restoran", "rasa", "pedas", "bumbu",
                     "food", "cooking", "recipe", "warung", "mukbang"],
        "hashtags": ["#kuliner", "#resep"],
        "formulas": [
            ("Resep [makanan] [keunggulan]", "Resep {topik}"),
            ("Review jujur [tempat/makanan]", "Review jujur: {topik}"),
            ("[Makanan] seharga [harga], worth it?", "{topik}, worth it?"),
        ],
    },
    "komedi": {
        "name": "Komedi & hiburan",
        "audience": "Penonton yang mencari tawa ringan di sela aktivitas.",
        "keywords": ["lucu", "ngakak", "prank", "komedi", "lawak", "stand up", "bercanda", "kocak", "receh",
                     "funny", "comedy", "roasting", "parodi"],
        "hashtags": ["#komedi", "#lucu"],
        "formulas": [
            ("Saat [situasi] tapi [twist]", "Saat {topik}"),
            ("Reaksi [orang] waktu [kejadian]", "Reaksi waktu {topik}"),
            ("[Komika] soal [topik]", "{topik}"),
        ],
    },
    "otomotif": {
        "name": "Otomotif",
        "audience": "Penggemar mobil dan motor, dari perawatan sampai modifikasi.",
        "keywords": ["mobil", "motor", "mesin", "modifikasi", "balap", "otomotif", "car", "engine", "bengkel",
                     "turbo", "knalpot", "f1", "motogp", "sirkuit"],
        "hashtags": ["#otomotif", "#mobil"],
        "formulas": [
            ("[Kendaraan] [keunggulan/masalah]", "{topik}"),
            ("Cara merawat [komponen] supaya [hasil]", "Cara merawat {topik}"),
            ("[Kendaraan] vs [kendaraan]: [kriteria]", "{topik}, dibandingkan"),
        ],
    },
    "musik": {
        "name": "Musik",
        "audience": "Pendengar musik yang suka cover, cerita di balik lagu, dan momen konser.",
        "keywords": ["lagu", "musik", "konser", "nyanyi", "band", "cover", "song", "music", "album", "vokal",
                     "gitar", "piano", "panggung", "lirik"],
        "hashtags": ["#musik", "#cover"],
        "formulas": [
            ("[Penyanyi] - [lagu] ([versi])", "{topik} (live)"),
            ("Cerita di balik lagu [judul]", "Cerita di balik {topik}"),
            ("Momen [penyanyi] di [acara]", "Momen {topik}"),
        ],
    },
    "berita": {
        "name": "Berita & isu publik",
        "audience": "Penonton yang ingin memahami isu terkini secara ringkas.",
        "keywords": ["presiden", "pemerintah", "politik", "berita", "dpr", "menteri", "pemilu", "kebijakan",
                     "undang-undang", "rakyat", "negara", "harga", "ekonomi", "news", "polisi"],
        "hashtags": ["#berita", "#isuterkini"],
        "formulas": [
            ("[Tokoh] soal [isu]: [poin utama]", "{topik}: poin utamanya"),
            ("[Isu] dijelaskan dalam [waktu]", "{topik}, dijelaskan singkat"),
            ("Apa dampak [kebijakan] untuk [kelompok]?", "Dampak {topik}"),
        ],
    },
    "kesehatan": {
        "name": "Kesehatan & kebugaran",
        "audience": "Penonton yang ingin hidup lebih sehat dengan tips praktis.",
        "keywords": ["sehat", "kesehatan", "diet", "gym", "workout", "dokter", "penyakit", "nutrisi", "kalori",
                     "olahraga", "tidur", "fitness", "otot", "lemak"],
        "hashtags": ["#kesehatan", "#hidupsehat"],
        "formulas": [
            ("[Kebiasaan] yang diam-diam [dampak]", "{topik}"),
            ("Kata dokter soal [topik]", "Kata dokter soal {topik}"),
            ("[Angka] cara [hasil] tanpa [hambatan]", "Cara {topik}"),
        ],
    },
}
FALLBACK = {
    "name": "Hiburan & obrolan",
    "audience": "Penonton umum yang suka potongan obrolan menarik.",
    "keywords": [],
    "hashtags": ["#shortsindonesia"],
    "formulas": [
        ("[Narasumber] soal [topik]", "{topik}"),
        ("Momen [kejadian] di [acara]", "Momen {topik}"),
        ("Kenapa [topik]? Ini jawabannya", "Kenapa {topik}?"),
    ],
}
STOPWORDS = {"the", "and", "dan", "yang", "di", "ke", "dari", "vs", "round", "of", "full", "match", "highlights",
             "video", "official", "episode", "eps", "part", "untuk", "dengan", "ini", "itu", "le", "la", "les", "de"}


def _count(text: str, kw: str) -> int:
    return len(re.findall(rf"(?<![\w-]){re.escape(kw)}(?![\w-])", text))


def classify(ctx: dict) -> tuple[str | None, dict, list[str]]:
    """Kembalikan (key, definisi, kata kunci yang cocok). Judul video berbobot 3×."""
    title = (ctx.get("video", {}).get("title") or "").lower()
    body = " ".join([ctx.get("transcript_sample") or ""] +
                    [f"{c.get('hook') or ''} {c.get('title') or ''} {c.get('text') or ''}" for c in ctx.get("clips", [])]).lower()
    best, best_score, best_hits = None, 0.0, []
    for key, n in NICHES.items():
        hits = []
        score = 0.0
        for kw in n["keywords"]:
            c = _count(title, kw) * 3 + _count(body, kw)
            if c:
                hits.append((c, kw))
                score += c
        if key == "sepak_bola" and ctx.get("content_type") == "sports":
            score += 10
        if score > best_score:
            best, best_score, best_hits = key, score, [k for _, k in sorted(hits, reverse=True)]
    if best_score < 3:
        return None, FALLBACK, []
    return best, NICHES[best], best_hits


NAME_STOP = {
    "that", "that's", "this", "the", "and", "now", "what", "what's", "here", "there", "it", "it's", "he", "he's",
    "she", "they", "we", "you", "oh", "good", "great", "goal", "but", "brilliant", "well", "yes", "no", "so",
    "and", "in", "on", "for", "with", "from", "off", "up", "hello", "welcome", "good", "lovely", "superb",
    "le", "la", "les", "il", "et", "un", "une", "quel", "quelle", "c'est", "allez", "jadi", "nah", "yang", "ini",
    "itu", "dan", "tapi", "kita", "saya", "aku", "kamu", "dia", "mereka", "ya", "oke", "wow", "ayo",
    "corner", "penalty", "free", "kick", "france", "french", "english", "round",
}
GOAL_WORDS = r"(finish|goal|scores?|gol|golazo|but|tor|net|header|strike)"


def title_parts(title: str) -> dict:
    """Pecah judul video: "Kompetisi: Tim A (x) - Tim B (y) I Babak" → kompetisi, laga, tim, istilah."""
    t = re.sub(r"\([^)]*\)|\[[^\]]*\]", "", title or "")
    head, sep, rest = t.partition(":")
    kompetisi = head.strip() if sep and len(head.strip()) <= 40 else ""
    body = rest if sep else t
    segments = [x.strip() for x in re.split(r"\s+(?:I|\||•)\s+", body) if x.strip()]
    main = segments[0] if segments else ""
    teams = [x.strip(" .") for x in re.split(r"\s+(?:-|–|—|vs\.?|v)\s+", main, flags=re.I) if x.strip()]
    laga = f"{teams[0]} vs {teams[1]}" if len(teams) == 2 else ""
    terms = [x for x in [kompetisi, *(teams if laga else [])] if x]
    if not terms:  # judul biasa: ambil frasa berhuruf kapital berurutan ("Raditya Dika", "Bank Indonesia")
        for m in re.finditer(r"(?:[A-ZÀ-Þ][\wÀ-ÿ'.-]+(?:\s+(?:de|da|di|van|von|bin)\s+|\s+)?){1,4}", t):
            phrase = m.group(0).strip()
            if phrase.lower() not in STOPWORDS and len(phrase) > 2 and phrase not in terms:
                terms.append(phrase)
    return {"kompetisi": kompetisi, "laga": laga, "teams": teams if laga else [], "terms": terms[:6]}


def player_name(text: str, exclude: set[str]) -> str:
    """Nama pemain di komentar: nama terakhir sebelum kata gol/finish, kalau tidak ada nama terakhir."""
    names = [(m.start(), m.group(0)) for m in re.finditer(r"\b[A-ZÀ-Þ][a-zà-ÿ'’-]{2,}\b", text or "")
             if m.group(0).lower() not in NAME_STOP and m.group(0).lower() not in exclude]
    if not names:
        return ""
    goal = re.search(GOAL_WORDS, text, flags=re.I)
    if goal:
        before = [n for pos, n in names if pos < goal.start()]
        if before:
            return before[-1]
    return names[-1][1]


def _topic(clip: dict) -> str:
    """Topik singkat clip: judulnya kalau ada, kalau tidak hook, dipotong di batas kata (≤ 48 karakter)."""
    text = (clip.get("title") or clip.get("summary") or clip.get("hook") or "").strip().strip("“”\"'")
    text = re.split(r"[.!?|:]", text)[0].strip()
    if len(text) > 48:
        text = text[:48].rsplit(" ", 1)[0]
    return text.rstrip(",;- ") or "momen ini"


def _fill(example: str, values: dict) -> str | None:
    """Isi contoh formula; None jika ada variabel yang tidak punya nilai."""
    keys = re.findall(r"\{(\w+)\}", example)
    if any(not values.get(k) for k in keys):
        return None
    out = example.format(**{k: values[k] for k in keys})
    return out[0].upper() + out[1:]


def local_niche(ctx: dict) -> dict:
    key, n, hits = classify(ctx)
    parts = title_parts(ctx.get("video", {}).get("title") or "")
    exclude = {w.lower() for t in parts["teams"] + [parts["kompetisi"]] for w in re.split(r"[\s-]+", t)}
    base = {"kompetisi": parts["kompetisi"], "laga": parts["laga"]}

    clip_titles, players = {}, []
    for c in ctx.get("clips", []):
        values = {**base, "topik": _topic(c), "pemain": player_name(f"{c.get('hook') or ''} {c.get('text') or ''}", exclude)}
        if values["pemain"] and values["pemain"] not in players:
            players.append(values["pemain"])
        titles = []
        for _, example in n["formulas"]:
            prefix = example.split("{", 1)[0].strip()
            topic = values["topik"]
            v = dict(values)
            if prefix and topic.lower().startswith(prefix.lower()):
                v["topik"] = topic[len(prefix):].strip() or topic  # "Gol " + "Gol Dembélé" tidak jadi "Gol Gol"
            t = _fill(example, v)
            if t and t not in [x["title"] for x in titles]:
                titles.append({"style": "pola " + n["name"].split(" ")[0].lower(), "title": t[:100]})
        clip_titles[c["id"]] = titles[:3]

    sample = {**base, "topik": parts["terms"][0] if parts["terms"] else "topik", "pemain": players[0] if players else ""}
    formulas = [{"pattern": p, "example": _fill(e, sample) or p} for p, e in n["formulas"]]
    keywords = []
    for k in parts["terms"] + players[:3] + hits:
        if k and k.lower() not in [x.lower() for x in keywords]:
            keywords.append(k)
    sub = " · ".join(x for x in [parts["kompetisi"], parts["laga"]] if x) or " · ".join(parts["terms"][:2])
    return {
        "niche": n["name"],
        "sub_niche": f"{n['name']} · {sub}"[:120] if sub else None,
        "audience": n["audience"],
        "why": (f"Kata kunci yang paling sering muncul: {', '.join(hits[:5])}." if hits
                else "Tidak ada niche yang dominan dari kata kunci; pakai analisis AI untuk hasil lebih tajam."),
        "keywords": keywords[:8],
        "hashtags": n["hashtags"],
        "title_formulas": formulas,
        "clip_titles": clip_titles,
    }


def ai_niche(ctx: dict) -> dict:
    clips = ctx.get("clips", [])
    res = llm.analyze_niche(ctx)
    clip_titles = {}
    for item in res.get("clip_titles", []):
        i = item.get("index")
        if isinstance(i, int) and 0 <= i < len(clips):
            clip_titles[clips[i]["id"]] = [t for t in item.get("titles", []) if t.get("title")][:3]
    return {
        "niche": res["niche"][:80],
        "sub_niche": (res.get("sub_niche") or "")[:120] or None,
        "audience": (res.get("audience") or "")[:300] or None,
        "why": (res.get("why") or "")[:500] or None,
        "keywords": [k[:60] for k in res.get("keywords", [])][:10],
        "hashtags": ["#" + h.lstrip("#")[:39] for h in res.get("hashtags", [])][:6],
        "title_formulas": [{"pattern": f["pattern"][:120], "example": f["example"][:100]} for f in res.get("title_formulas", [])][:5],
        "clip_titles": clip_titles,
    }


def handle_niche(video_id: str, mode: str) -> None:
    try:
        ctx = api.niche_context(video_id)
        result = ai_niche(ctx) if mode == "ai" else local_niche(ctx)
        clip_titles = result.pop("clip_titles")
        api.niche_event(video_id, "niche_done", mode=mode, niche=result, clip_titles=clip_titles)
    except llm.LLMError as e:
        api.niche_event(video_id, "niche_failed", error=str(e))
    except Exception:  # noqa: BLE001 - selalu lapor supaya status di UI tidak menggantung
        log.exception("analisis niche %s gagal", video_id)
        api.niche_event(video_id, "niche_failed", error="Analisis niche gagal. Coba lagi sebentar lagi.")
