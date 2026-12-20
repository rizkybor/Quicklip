"""Client webhook internal Laravel. Worker tidak pernah menyentuh database langsung."""
import time

import requests

from . import config, llm

_session = requests.Session()
_session.headers.update({"X-Worker-Secret": config.WORKER_SECRET, "Accept": "application/json"})


def _req(method: str, path: str, **kw):
    url = f"{config.API_URL}/api/internal{path}"
    for attempt in range(4):
        try:
            r = _session.request(method, url, timeout=60, **kw)
            if r.status_code >= 500:
                raise requests.HTTPError(f"{r.status_code} {r.text[:300]}")
            r.raise_for_status()
            return r.json() if r.content else {}
        except (requests.ConnectionError, requests.Timeout, requests.HTTPError) as e:
            resp = getattr(e, "response", None)
            if resp is not None and 400 <= resp.status_code < 500:
                raise  # kesalahan permanen (404 dihapus, 409 sudah tidak aktif): jangan diulang
            if attempt == 3:
                raise
            time.sleep(2**attempt)


def job_context(job_id: str) -> dict:
    data = _req("GET", f"/jobs/{job_id}")
    llm.set_ai(data.get("ai"))  # pengaturan AI workspace untuk job ini
    return data


def job_event(job_id: str, type_: str, **data) -> dict:
    return _req("POST", f"/jobs/{job_id}/events", json={"type": type_, **data})


def clip_context(clip_id: str) -> dict:
    data = _req("GET", f"/clips/{clip_id}")
    llm.set_ai(data.get("ai"))  # pengaturan AI workspace untuk job ini
    return data


def clip_event(clip_id: str, type_: str, **data) -> dict:
    return _req("POST", f"/clips/{clip_id}/events", json={"type": type_, **data})


def import_context(video_id: str) -> dict:
    return _req("GET", f"/imports/{video_id}")


def import_event(video_id: str, type_: str, **data) -> dict:
    return _req("POST", f"/imports/{video_id}/events", json={"type": type_, **data})


def niche_context(video_id: str) -> dict:
    data = _req("GET", f"/videos/{video_id}/niche")
    llm.set_ai(data.get("ai"))  # pengaturan AI workspace untuk job ini
    return data


def niche_event(video_id: str, type_: str, **data) -> dict:
    return _req("POST", f"/videos/{video_id}/niche", json={"type": type_, **data})


class StepReporter:
    """Kirim progress tahap ke Laravel, dibatasi supaya tidak membanjiri API."""

    def __init__(self, job_id: str, step: str):
        self.job_id, self.step, self._last = job_id, step, 0.0

    def running(self, progress: int = 0, **meta):
        job_event(self.job_id, "step", step=self.step, status="running", progress=progress, meta=meta)
        self._last = time.monotonic()

    def progress(self, progress: int, **meta):
        if time.monotonic() - self._last >= 1.0:
            self.running(min(99, max(0, int(progress))), **meta)

    def done(self, **meta):
        job_event(self.job_id, "step", step=self.step, status="succeeded", progress=100, meta=meta)

    def failed(self, error: str):
        job_event(self.job_id, "step", step=self.step, status="failed", meta={"error": error[:500]})
