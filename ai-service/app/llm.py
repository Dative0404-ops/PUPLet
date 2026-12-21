"""The provider client the AI pipelines share.

Drafting and verification both need the same things from the provider: one
JSON-mode chat-completions call, a text embedding, and the price of the tokens a
call reported. Keeping them here means the wire contract is written once, and
"which vendor" stays a matter of pointing LLM_BASE_URL at an OpenAI-compatible
endpoint.
"""

from __future__ import annotations

import json
from typing import Any, Iterator

import httpx
from pydantic import BaseModel

from app.core.config import get_settings


class LLMError(Exception):
    """The provider could not be reached, or answered with something unusable.

    Carries the HTTP status the endpoint should answer with, so an unconfigured
    service and an upstream outage stay distinguishable from a bad request.
    """

    def __init__(self, message: str, status_code: int = 502) -> None:
        super().__init__(message)
        self.status_code = status_code


class Usage(BaseModel):
    """What a provider call cost, in the currency `ai_usage_logs` records."""

    prompt_tokens: int = 0
    completion_tokens: int = 0
    total_tokens: int = 0
    cost_usd: float = 0.0


def chat_json(
    messages: list[dict[str, str]],
    settings: Any = None,
    *,
    temperature: float = 0.4,
) -> tuple[dict[str, Any], dict[str, Any]]:
    """POST the chat-completions call and return ``(json_body, usage)``.

    `response_format: json_object` asks the provider to emit JSON rather than
    prose; the parse still happens defensively because a proxy or a model without
    that mode will happily return text.
    """
    settings = settings or get_settings()
    api_key = settings.resolved_llm_api_key

    if not api_key:
        raise LLMError("No LLM API key is configured.")

    try:
        response = httpx.post(
            f"{settings.llm_base_url.rstrip('/')}/chat/completions",
            headers={
                "Authorization": f"Bearer {api_key}",
                "Content-Type": "application/json",
            },
            json={
                "model": settings.llm_model,
                "messages": messages,
                "temperature": temperature,
                "response_format": {"type": "json_object"},
            },
            timeout=settings.llm_timeout,
        )
    except httpx.HTTPError as exc:
        raise LLMError(f"The LLM provider could not be reached: {exc}") from exc

    if response.status_code >= 400:
        raise LLMError(f"The LLM provider answered {response.status_code}.")

    try:
        payload = response.json()
        content = payload["choices"][0]["message"]["content"]
        parsed = json.loads(content)
    except (KeyError, IndexError, TypeError, ValueError) as exc:
        raise LLMError("The LLM provider returned an unreadable response.") from exc

    if not isinstance(parsed, dict):
        raise LLMError("The LLM provider returned an unexpected payload.")

    usage = payload.get("usage")

    return parsed, usage if isinstance(usage, dict) else {}


def chat_stream(
    messages: list[dict[str, str]],
    settings: Any = None,
    *,
    temperature: float = 0.2,
) -> Iterator[tuple[str, dict[str, Any]]]:
    """Stream a chat-completions call, yielding ``(delta_text, usage)`` frames.

    The study assistant answers are meant to appear as they are written, so this
    is the one provider call that is not asked for a JSON object: it is the prose
    read straight off the wire. Each frame carries the next few characters; the
    final frame carries no text but the usage the request spent, which is what
    Laravel writes to `ai_usage_logs` once the stream closes.

    Failure is raised before the first frame — a missing key, an unreachable
    provider, a non-200 — so a caller can turn it into a clean error response
    rather than a stream that dies halfway with a broken sentence already sent.
    """
    settings = settings or get_settings()
    api_key = settings.resolved_llm_api_key

    if not api_key:
        raise LLMError("No LLM API key is configured.")

    try:
        with httpx.stream(
            "POST",
            f"{settings.llm_base_url.rstrip('/')}/chat/completions",
            headers={
                "Authorization": f"Bearer {api_key}",
                "Content-Type": "application/json",
            },
            json={
                "model": settings.llm_model,
                "messages": messages,
                "temperature": temperature,
                "stream": True,
                # Ask for a closing usage frame; a provider that ignores this
                # simply reports no usage, which prices as zero.
                "stream_options": {"include_usage": True},
            },
            timeout=settings.llm_timeout,
        ) as response:
            if response.status_code >= 400:
                raise LLMError(f"The LLM provider answered {response.status_code}.")

            for line in response.iter_lines():
                text, usage = _parse_stream_line(line)

                if text:
                    yield text, {}

                if usage:
                    # The usage frame has no choices, so it is the last thing
                    # worth emitting; the caller records it and stops.
                    yield "", usage
    except httpx.HTTPError as exc:
        raise LLMError(f"The LLM provider could not be reached: {exc}") from exc


def _parse_stream_line(line: str) -> tuple[str, dict[str, Any]]:
    """Pull ``(delta_text, usage)`` out of one SSE line of a chat stream.

    A blank line, the SSE framing itself, an unparseable fragment and the
    terminal ``[DONE]`` sentinel all answer with nothing rather than raising:
    one malformed frame must not cut off an otherwise good answer.
    """
    if not line or not line.startswith("data:"):
        return "", {}

    payload = line[len("data:"):].strip()

    if payload == "" or payload == "[DONE]":
        return "", {}

    try:
        chunk = json.loads(payload)
    except ValueError:
        return "", {}

    if not isinstance(chunk, dict):
        return "", {}

    usage = chunk.get("usage")

    choices = chunk.get("choices")

    if isinstance(choices, list) and choices:
        delta = choices[0].get("delta")

        if isinstance(delta, dict) and isinstance(delta.get("content"), str):
            return delta["content"], {}

    return "", usage if isinstance(usage, dict) else {}


def embed_vectors(
    texts: list[str],
    settings: Any = None,
) -> tuple[list[list[float]], dict[str, Any]]:
    """Embed strings, returning ``(vectors, usage)`` in the order asked for.

    Used for duplicate detection: the question under test is embedded, and the
    vector is compared against the bank's stored vectors. The caller decides what
    to persist; this only talks to the provider.
    """
    settings = settings or get_settings()
    api_key = settings.resolved_llm_api_key

    if not api_key:
        raise LLMError("No LLM API key is configured.")

    try:
        response = httpx.post(
            f"{settings.llm_base_url.rstrip('/')}/embeddings",
            headers={
                "Authorization": f"Bearer {api_key}",
                "Content-Type": "application/json",
            },
            json={"model": settings.embedding_model, "input": texts},
            timeout=settings.llm_timeout,
        )
    except httpx.HTTPError as exc:
        raise LLMError(f"The embeddings provider could not be reached: {exc}") from exc

    if response.status_code >= 400:
        raise LLMError(f"The embeddings provider answered {response.status_code}.")

    try:
        payload = response.json()
        # The API is not required to return the vectors in request order, so the
        # index it reports is what puts them back in step with `texts`.
        rows = sorted(payload["data"], key=lambda row: row["index"])
        vectors = [[float(value) for value in row["embedding"]] for row in rows]
    except (KeyError, TypeError, ValueError) as exc:
        raise LLMError("The embeddings provider returned an unreadable response.") from exc

    if len(vectors) != len(texts):
        raise LLMError("The embeddings provider returned the wrong number of vectors.")

    usage = payload.get("usage")

    return vectors, usage if isinstance(usage, dict) else {}


def price_usage(raw_usage: dict[str, Any], settings: Any = None) -> Usage:
    """Turn the provider's token counts into the numbers `ai_usage_logs` keeps.

    Embedding calls report no completion tokens, so pricing them through the same
    formula charges them at the input rate, which is what they cost.
    """
    settings = settings or get_settings()

    prompt = int(raw_usage.get("prompt_tokens") or 0)
    completion = int(raw_usage.get("completion_tokens") or 0)
    total = int(raw_usage.get("total_tokens") or (prompt + completion))

    cost = (
        prompt / 1000 * settings.llm_input_cost_per_1k
        + completion / 1000 * settings.llm_output_cost_per_1k
    )

    return Usage(
        prompt_tokens=prompt,
        completion_tokens=completion,
        total_tokens=total,
        cost_usd=round(cost, 6),
    )
