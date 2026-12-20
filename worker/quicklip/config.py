import os
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent


def _load_dotenv() -> None:
    env = ROOT / ".env"
    if not env.exists():
        return
    for line in env.read_text().splitlines():
        line = line.strip()
        if line and not line.startswith("#") and "=" in line:
            k, v = line.split("=", 1)
            v = v.strip().strip('"')
            if v:  # nilai kosong diabaikan (ANTHROPIC_API_KEY kosong akan menutupi login `ant`)
                os.environ.setdefault(k.strip(), v)


_load_dotenv()

REDIS_URL = os.environ.get("REDIS_URL", "redis://127.0.0.1:6379/0")
API_URL = os.environ.get("API_URL", "http://127.0.0.1:8000").rstrip("/")
WORKER_SECRET = os.environ.get("QUICKLIP_WORKER_SECRET", "")
STREAM = os.environ.get("STREAM", "quicklip:jobs")
GROUP = os.environ.get("GROUP", "workers")
CONSUMER = os.environ.get("CONSUMER", f"worker-{os.getpid()}")
FFMPEG = os.environ.get("FFMPEG_BIN", "ffmpeg")
FFPROBE = os.environ.get("FFPROBE_BIN", "ffprobe")
FONTS_DIR = ROOT / "fonts"

# Provider AI. "mock" = hasil tiruan realistis tanpa biaya.
# TRANSCRIBE_PROVIDER: whisper | mock   ANALYZE_PROVIDER: claude | mock
TRANSCRIBE_PROVIDER = os.environ.get("TRANSCRIBE_PROVIDER", "mock")
ANALYZE_PROVIDER = os.environ.get("ANALYZE_PROVIDER", "mock")

# faster-whisper. Model: tiny | base | small | medium | large-v3 | large-v3-turbo (lebih besar = lebih akurat, lebih lambat).
WHISPER_MODEL = os.environ.get("WHISPER_MODEL", "small")
WHISPER_DEVICE = os.environ.get("WHISPER_DEVICE", "auto")  # cpu | cuda | mps (Apple Silicon, eksperimental) | auto
WHISPER_COMPUTE = os.environ.get("WHISPER_COMPUTE", "int8")  # int8 di CPU, float16 di GPU
WHISPER_LANGUAGE = os.environ.get("WHISPER_LANGUAGE", "")  # kosong = ikut setting job ("id"); "auto" = deteksi

# Claude (analisis momen). Kredensial: ANTHROPIC_API_KEY, atau profil `ant auth login`.
CLAUDE_MODEL = os.environ.get("CLAUDE_MODEL", "claude-opus-5-5")
# medium = keseimbangan kualitas & token untuk memilih momen; naikkan ke high bila hasil kurang tajam.
CLAUDE_EFFORT = os.environ.get("CLAUDE_EFFORT", "medium")  # low | medium | high | xhigh | max
CLAUDE_TRANSLATE_EFFORT = os.environ.get("CLAUDE_TRANSLATE_EFFORT", "low")  # terjemahan caption: tugas ringan
CLAUDE_NICHE_EFFORT = os.environ.get("CLAUDE_NICHE_EFFORT", "low")  # analisis niche + referensi judul
CLAUDE_DESCRIBE_EFFORT = os.environ.get("CLAUDE_DESCRIBE_EFFORT", "low")  # deskripsi otomatis per clip
CLAUDE_TIMEOUT = float(os.environ.get("CLAUDE_TIMEOUT", "600"))

# Import YouTube (yt-dlp). YouTube butuh runtime JavaScript untuk memecahkan tantangan unduhan.
YTDLP_JS_RUNTIME = os.environ.get("YTDLP_JS_RUNTIME", "node")  # node | deno | bun | "" (bawaan yt-dlp)
YTDLP_COOKIES = os.environ.get("YTDLP_COOKIES", "")  # opsional: file cookies.txt jika YouTube meminta login

# Pesan yang menggantung lebih lama dari ini (worker mati) diambil alih worker lain.
RECLAIM_IDLE_MS = int(os.environ.get("RECLAIM_IDLE_MS", str(10 * 60 * 1000)))
STEP_RETRIES = int(os.environ.get("STEP_RETRIES", "2"))
