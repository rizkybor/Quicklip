from quicklip import llm, niche

PSG = {
    "video": {"title": "French Cup: Saint Pierre de Milizac (N2) - Paris-SG (L1) I Round of 64", "source_channel_title": "FFF"},
    "language": "fr",
    "content_type": "sports",
    "transcript_sample": "but de Dembélé … frappe du gauche … le gardien",
    "clips": [
        {"id": "c1", "hook": "Dembélé ouvre le score", "title": "Gol Dembélé buka keunggulan PSG", "summary": "Dembélé mencetak gol.", "text": "but"},
        {"id": "c2", "hook": "La frappe sur le poteau", "title": None, "summary": None, "text": "poteau"},
    ],
}

PODCAST = {
    "video": {"title": "Ngobrol soal investasi saham untuk pemula"},
    "transcript_sample": "investasi saham itu soal modal dan disiplin, jangan cuma cari cuan cepat, saham",
    "clips": [{"id": "x", "hook": "Kenapa banyak orang rugi di saham", "title": None, "text": "rugi saham"}],
}


def test_sports_video_is_football():
    out = niche.local_niche(PSG)
    assert out["niche"] == "Sepak bola"
    assert out["keywords"][:3] == ["French Cup", "Saint Pierre de Milizac", "Paris-SG"]
    assert out["sub_niche"] == "Sepak bola · French Cup · Saint Pierre de Milizac vs Paris-SG"
    assert set(out["clip_titles"]) == {"c1", "c2"}
    assert all(len(t["title"]) <= 100 for ts in out["clip_titles"].values() for t in ts)
    assert out["clip_titles"]["c1"][0]["title"] == "Gol Dembélé | Saint Pierre de Milizac vs Paris-SG"
    assert all("Gol Gol" not in t["title"] for t in out["clip_titles"]["c1"])


def test_player_is_the_name_before_the_finish():
    hook = "Beraldo now. That's a good ball, Ackliouche. Fernandez, Ackliouche, brilliant finish. Manias"
    assert niche.player_name(hook, set()) == "Ackliouche"
    assert niche.player_name("What a save!", set()) == ""


def test_podcast_is_business():
    out = niche.local_niche(PODCAST)
    assert out["niche"] == "Bisnis & keuangan"
    assert "saham" in out["keywords"]
    assert len(out["title_formulas"]) == 3


def test_unknown_falls_back():
    out = niche.local_niche({"video": {"title": "vlog"}, "clips": []})
    assert out["niche"] == niche.FALLBACK["name"]


def test_ai_request_is_compact_and_maps_indexes(monkeypatch):
    req = llm.build_niche_request(PSG)
    assert "[0] Gol Dembélé" in req and "[1] La frappe" in req and len(req) < 2500

    monkeypatch.setattr(llm, "analyze_niche", lambda ctx: {
        "niche": "Sepak bola", "sub_niche": "Coupe de France PSG", "audience": "a", "why": "b",
        "keywords": ["PSG"], "hashtags": ["psg"], "title_formulas": [{"pattern": "[x]", "example": "y"}],
        "clip_titles": [{"index": 1, "titles": [{"style": "seo", "title": "PSG membentur tiang"}]}, {"index": 9, "titles": []}],
    })
    out = niche.ai_niche(PSG)
    assert out["clip_titles"] == {"c2": [{"style": "seo", "title": "PSG membentur tiang"}]}
    assert out["hashtags"] == ["#psg"]
