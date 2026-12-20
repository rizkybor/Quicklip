"""Consumer Redis Streams. Jalankan beberapa proses untuk scale horizontal; pesan yang menggantung
(worker mati) diambil alih lewat XAUTOCLAIM setelah RECLAIM_IDLE_MS (PRD NFR Ketersediaan)."""
import json
import logging
import signal
import sys

import redis

from . import config
from .pipeline import handle_clip_job, handle_render
from . import llm
from .translate import handle_translate
from .importer import handle_import
from .niche import handle_niche
from .dub import handle_dub
from .describe import handle_describe
from .cover import handle_cover

log = logging.getLogger("quicklip.worker")
_stop = False


def _on_signal(*_):
    global _stop
    _stop = True
    log.info("berhenti setelah pesan saat ini selesai…")


def dispatch(fields: dict) -> None:
    payload = json.loads(fields.get("payload", "{}"))
    kind = payload.get("type")
    llm.set_ai(None)  # pengaturan AI job sebelumnya tidak boleh terbawa
    if kind == "clip_job":
        log.info("clip_job %s", payload["job_id"])
        handle_clip_job(payload["job_id"])
    elif kind == "render_clip":
        log.info("render_clip %s (%s)", payload["clip_id"], payload["quality"])
        handle_render(payload["clip_id"], payload["quality"])
    elif kind == "translate_clip":
        log.info("translate_clip %s", payload["clip_id"])
        handle_translate(payload["clip_id"])
    elif kind == "dub_clip":
        log.info("dub_clip %s", payload["clip_id"])
        handle_dub(payload["clip_id"])
    elif kind == "describe_clip":
        log.info("describe_clip %s", payload["clip_id"])
        handle_describe(payload["clip_id"], payload.get("template") or "")
    elif kind == "cover_clip":
        log.info("cover_clip %s", payload["clip_id"])
        handle_cover(payload["clip_id"])
    elif kind == "niche_video":
        log.info("niche_video %s (%s)", payload["video_id"], payload.get("mode"))
        handle_niche(payload["video_id"], payload.get("mode", "local"))
    elif kind == "import_video":
        log.info("import_video %s", payload["video_id"])
        handle_import(payload["video_id"])
    else:
        log.warning("pesan tidak dikenal: %s", payload)


def main() -> None:
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
    if not config.WORKER_SECRET:
        sys.exit("QUICKLIP_WORKER_SECRET belum di-set (lihat worker/.env.example).")
    signal.signal(signal.SIGINT, _on_signal)
    signal.signal(signal.SIGTERM, _on_signal)

    r = redis.Redis.from_url(config.REDIS_URL, decode_responses=True)
    try:
        r.xgroup_create(config.STREAM, config.GROUP, id="0", mkstream=True)
    except redis.ResponseError as e:
        if "BUSYGROUP" not in str(e):
            raise
    log.info("worker %s siap: stream=%s group=%s api=%s", config.CONSUMER, config.STREAM, config.GROUP, config.API_URL)

    while not _stop:
        msgs = []
        _, claimed, _ = r.xautoclaim(config.STREAM, config.GROUP, config.CONSUMER, config.RECLAIM_IDLE_MS, "0-0", count=1)
        if claimed:
            log.info("mengambil alih pesan menggantung %s", claimed[0][0])
            msgs = claimed
        else:
            res = r.xreadgroup(config.GROUP, config.CONSUMER, {config.STREAM: ">"}, count=1, block=5000)
            msgs = res[0][1] if res else []

        for msg_id, fields in msgs:
            try:
                dispatch(fields)
            except Exception:  # noqa: BLE001 - jangan matikan loop; handler sudah melapor gagal
                log.exception("pesan %s gagal", msg_id)
            r.xack(config.STREAM, config.GROUP, msg_id)


if __name__ == "__main__":
    main()
