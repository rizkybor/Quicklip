"""Panggilan AI ke penyedia non-Claude (Gemini, OpenAI, kompatibel OpenAI) — HTTP di-mock."""
import json
from unittest import mock

import pytest

from quicklip import llm

SCHEMA = {"type": "object", "properties": {"ok": {"type": "boolean"}}, "required": ["ok"], "additionalProperties": False}


class Resp:
    def __init__(self, status, data):
        self.status_code, self._data = status, data
        self.text = json.dumps(data)
        self.ok = 200 <= status < 300

    def json(self):
        return self._data


@pytest.fixture(autouse=True)
def reset_ai():
    yield
    llm.set_ai(None)


def test_openai_uses_json_schema_and_bearer_key():
    llm.set_ai({"provider": "openai", "model": "gpt-x", "api_key": "sk-1"})
    out = Resp(200, {"choices": [{"message": {"content": '{"ok": true}'}, "finish_reason": "stop"}], "usage": {}})
    with mock.patch.object(llm.requests, "post", return_value=out) as post:
        assert llm._ask("sys", "user", SCHEMA) == {"ok": True}
    url, kw = post.call_args.args[0], post.call_args.kwargs
    assert url == "https://api.openai.com/v1/chat/completions"
    assert kw["headers"]["Authorization"] == "Bearer sk-1"
    assert kw["json"]["response_format"]["json_schema"]["schema"] == SCHEMA
    assert kw["allow_redirects"] is False


def test_compatible_falls_back_to_json_object_and_strips_fences():
    llm.set_ai({"provider": "compatible", "model": "llama", "api_key": "k", "base_url": "https://ai.example.com/v1"})
    bad = Resp(400, {"error": {"message": "response_format json_schema not supported"}})
    good = Resp(200, {"choices": [{"message": {"content": 'Berikut:\n```json\n{"ok": false}\n```'}, "finish_reason": "stop"}]})
    with mock.patch.object(llm, "ensure_public_url") as guard, \
            mock.patch.object(llm.requests, "post", side_effect=[bad, good]) as post:
        assert llm._ask("sys", "user", SCHEMA) == {"ok": False}
    guard.assert_called_once_with("https://ai.example.com/v1")
    second = post.call_args.kwargs["json"]
    assert second["response_format"] == {"type": "json_object"} and "JSON Schema" in second["messages"][0]["content"]


def test_gemini_request_and_response_parsing():
    llm.set_ai({"provider": "gemini", "model": "models/gemini-pro-latest", "api_key": "AIza"})
    out = Resp(200, {"candidates": [{"content": {"parts": [{"text": "…", "thought": True}, {"text": '{"ok": true}'}]},
                                     "finishReason": "STOP"}]})
    with mock.patch.object(llm.requests, "post", return_value=out) as post:
        assert llm._ask("sys", "user", SCHEMA) == {"ok": True}
    assert post.call_args.args[0].endswith("/v1beta/models/gemini-pro-latest:generateContent")
    body = post.call_args.kwargs["json"]
    assert post.call_args.kwargs["headers"]["x-goog-api-key"] == "AIza"
    assert body["generationConfig"]["responseJsonSchema"] == SCHEMA


@pytest.mark.parametrize("status,phrase", [(401, "ditolak"), (404, "Model tidak ditemukan"), (429, "Kuota")])
def test_permanent_http_errors_become_llm_errors(status, phrase):
    llm.set_ai({"provider": "openai", "model": "gpt-x", "api_key": "sk-secret-777"})
    with mock.patch.object(llm.requests, "post", return_value=Resp(status, {"error": {"message": "nope"}})):
        with pytest.raises(llm.LLMError) as e:
            llm._ask("sys", "user", SCHEMA)
    assert phrase in str(e.value) and "sk-secret" not in str(e.value)


def test_server_error_is_retryable_not_permanent():
    llm.set_ai({"provider": "gemini", "model": "g", "api_key": "k"})
    with mock.patch.object(llm.requests, "post", return_value=Resp(503, {})):
        with pytest.raises(RuntimeError) as e:
            llm._ask("sys", "user", SCHEMA)
    assert not isinstance(e.value, llm.LLMError)


@pytest.mark.parametrize("url", ["http://ai.example.com/v1", "https://127.0.0.1/v1", "https://10.1.2.3/v1", "https://169.254.169.254/x"])
def test_custom_base_url_must_be_public_https(url):
    with pytest.raises(llm.LLMError):
        llm.ensure_public_url(url)


def test_without_workspace_key_claude_server_default_is_used():
    llm.set_ai({"provider": "openai", "model": "m", "api_key": ""})  # tanpa kunci = bawaan server
    with mock.patch.object(llm, "_ask_claude", return_value={"ok": True}) as claude:
        assert llm._ask("s", "u", SCHEMA) == {"ok": True}
    assert claude.call_args.args[0] is None
