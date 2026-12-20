"""Guard anti AI slop untuk metadata (FR-META-01/02). Sama dengan api/app/Services/SlopGuard.php."""
import re

BANNED = [
    "tidak akan percaya", "gak akan percaya", "nggak akan percaya", "rahasia yang jarang diketahui",
    "jarang orang tahu", "wajib tonton", "wajib nonton", "bikin merinding", "bikin melongo",
    "game changer", "game-changer", "unleash", "dive into", "revolusioner", "kamu harus tahu",
    "viral banget", "auto viral", "ke level berikutnya", "you won't believe", "mind blowing", "mind-blowing",
]
EMOJI = re.compile("[\U0001F300-\U0001FAFF\u2600-\u27BF]")


def title_issues(title: str) -> list[str]:
    issues = []
    low = title.lower()
    issues += [f"banned:{p}" for p in BANNED if p in low]
    caps = [w for w in title.split() if len(re.sub(r"[^A-Za-z]", "", w)) >= 3 and re.sub(r"[^A-Za-z]", "", w).isupper()]
    if len(caps) > 1:
        issues.append("all_caps")
    if re.search(r"[!?]{2,}", title):
        issues.append("repeated_punctuation")
    if len(EMOJI.findall(title)) > 1:
        issues.append("emoji")
    if len(title) > 100:
        issues.append("too_long")
    return issues
