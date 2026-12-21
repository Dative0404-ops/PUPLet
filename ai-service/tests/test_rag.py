"""The RAG study-assistant endpoints.

`/embed-document` and `/chat` both talk to the database and the provider, and
both are patched out here for the same reason as the other pipeline tests: what
is under test is the contract — how a page becomes chunks, what the prompt is
grounded on, what a stream emits when retrieval finds nothing, and which
failures travel as frames rather than status codes.
"""

import json
from typing import Any, Iterator

import pytest
from fastapi.testclient import TestClient

from app import rag
from app.core.config import get_settings
from app.main import app
from app.rag import ChatRequest, RetrievedChunk

client = TestClient(app)


def _frames(response: Any) -> list[dict[str, Any]]:
    """Read an SSE body back into the frames the stream emitted."""
    frames: list[dict[str, Any]] = []

    for block in response.text.split("\n\n"):
        block = block.strip()

        if block.startswith("data:"):
            frames.append(json.loads(block[len("data:") :].strip()))

    return frames


def _chunk(**overrides: Any) -> RetrievedChunk:
    item: dict[str, Any] = {
        "chunk_id": 11,
        "document_id": 7,
        "document_title": "Child Development",
        "page_number": 3,
        "content": "Piaget described four stages of cognitive development.",
        "similarity": 0.82,
    }
    item.update(overrides)
    return RetrievedChunk(**item)


def _ground(
    monkeypatch: pytest.MonkeyPatch,
    *,
    chunks: list[RetrievedChunk] | None = None,
    usage: dict[str, Any] | None = None,
) -> None:
    monkeypatch.setattr(
        rag,
        "_retrieve",
        lambda payload, settings: (chunks if chunks is not None else [_chunk()], usage or {}),
    )


# --- chunking -------------------------------------------------------------


def test_a_short_page_is_one_chunk():
    assert rag._chunk_page("  just a line  ", 1200, 200) == ["just a line"]


def test_a_blank_page_yields_no_chunks():
    assert rag._chunk_page("   \n  ", 1200, 200) == []


def test_a_long_page_splits_into_overlapping_windows():
    text = " ".join(f"w{index}" for index in range(200))

    chunks = rag._chunk_page(text, 120, 30)

    assert len(chunks) > 1
    assert all(len(chunk) <= 120 for chunk in chunks)
    assert chunks[0].startswith("w0")
    assert chunks[-1].endswith("w199")
    # The overlap is real: some word sits in two consecutive windows.
    assert set(chunks[0].split()) & set(chunks[1].split())


def test_a_window_prefers_to_end_on_a_sentence():
    text = "First idea is complete here. Second idea runs on and on and on."

    assert rag._chunk_page(text, 30, 5)[0].endswith("here.")


# --- indexing -------------------------------------------------------------


def test_indexing_a_document_reports_its_pages_and_chunks(monkeypatch):
    stored: dict[str, Any] = {}

    monkeypatch.setattr(rag, "_load_pages", lambda document_id: [(1, "A" * 40), (2, "B" * 40)])
    monkeypatch.setattr(
        rag,
        "embed_vectors",
        lambda texts, settings: ([[0.1, 0.2] for _ in texts], {"prompt_tokens": 9, "total_tokens": 9}),
    )
    monkeypatch.setattr(
        rag,
        "_store_chunks",
        lambda document_id, chunks, vectors, settings: stored.update(
            document_id=document_id, chunks=chunks, vectors=len(vectors)
        ),
    )

    response = client.post("/embed-document", json={"document_id": 9})

    assert response.status_code == 200

    body = response.json()

    assert body["pages"] == 2
    assert body["chunks"] == 2
    assert body["usage"]["total_tokens"] == 9
    assert stored["document_id"] == 9
    # chunk_index is the document's running count, not a per-page one.
    assert [chunk[1] for chunk in stored["chunks"]] == [0, 1]


def test_indexing_a_document_with_no_text_is_refused(monkeypatch):
    monkeypatch.setattr(rag, "_load_pages", lambda document_id: [])

    assert client.post("/embed-document", json={"document_id": 9}).status_code == 422


# --- retrieval ------------------------------------------------------------


def test_retrieval_is_scoped_to_the_subject_the_student_picked(monkeypatch):
    captured: dict[str, Any] = {}

    monkeypatch.setattr(rag, "embed_vectors", lambda texts, settings: ([[0.1, 0.2]], {}))
    monkeypatch.setattr(
        rag,
        "_search",
        lambda vector, subject_id, settings: captured.update(subject_id=subject_id) or [],
    )

    rag._retrieve(ChatRequest(message="What is X?", subject_id=5), get_settings())

    assert captured["subject_id"] == 5


def test_a_summary_reads_one_document_and_embeds_no_query(monkeypatch):
    monkeypatch.setattr(
        rag, "embed_vectors", lambda texts, settings: pytest.fail("should not embed")
    )
    monkeypatch.setattr(rag, "_document_chunks", lambda document_id: [_chunk()])

    chunks, usage = rag._retrieve(
        ChatRequest(mode="summarize", message="Summarize this.", document_id=7), get_settings()
    )

    assert len(chunks) == 1
    assert usage == {}


# --- the stream -----------------------------------------------------------


def _stream(
    *,
    deltas: list[str] | None = None,
    usage: dict[str, Any] | None = None,
) -> Any:
    def generator(messages, settings, *, temperature=0.2) -> Iterator[tuple[str, dict[str, Any]]]:
        generator.messages = messages  # type: ignore[attr-defined]

        for text in deltas if deltas is not None else ["Photosynthesis ", "converts light."]:
            yield text, {}

        yield "", usage if usage is not None else {
            "prompt_tokens": 100,
            "completion_tokens": 20,
            "total_tokens": 120,
        }

    return generator


def test_a_grounded_answer_streams_sources_then_text(monkeypatch):
    _ground(monkeypatch, usage={"prompt_tokens": 4, "total_tokens": 4})
    monkeypatch.setattr(rag, "chat_stream", _stream())

    frames = _frames(client.post("/chat", json={"message": "What is photosynthesis?"}))
    kinds = [frame["type"] for frame in frames]

    assert kinds[0] == "sources"
    assert kinds[-1] == "done"
    assert "delta" in kinds

    assert frames[0]["sources"][0]["page_number"] == 3
    assert frames[0]["sources"][0]["document_id"] == 7

    answer = "".join(frame["text"] for frame in frames if frame["type"] == "delta")

    assert answer == "Photosynthesis converts light."

    # 4 tokens to embed the question, 120 to answer it.
    assert frames[-1]["usage"]["total_tokens"] == 124
    assert frames[-1]["usage"]["cost_usd"] > 0
    # The close names the call, so Laravel can file it in the usage ledger.
    assert frames[-1]["provider"] == get_settings().llm_provider
    assert frames[-1]["model"] == get_settings().llm_model


def test_the_answer_is_grounded_in_the_retrieved_passages(monkeypatch):
    stream = _stream()
    _ground(monkeypatch)
    monkeypatch.setattr(rag, "chat_stream", stream)

    client.post("/chat", json={"message": "What is photosynthesis?"})

    messages = stream.messages  # type: ignore[attr-defined]
    system_turn = messages[0]["content"]
    user_turn = messages[-1]["content"]

    assert "Piaget described four stages" in user_turn
    assert "[p. 3]" in user_turn
    assert "ONLY the source passages" in system_turn


def test_a_follow_up_is_replayed_after_the_system_brief(monkeypatch):
    stream = _stream()
    _ground(monkeypatch)
    monkeypatch.setattr(rag, "chat_stream", stream)

    client.post(
        "/chat",
        json={
            "message": "And why does that matter?",
            "history": [
                {"role": "user", "content": "Who was Piaget?"},
                {"role": "assistant", "content": "A developmental psychologist."},
            ],
        },
    )

    roles = [message["role"] for message in stream.messages]  # type: ignore[attr-defined]

    assert roles == ["system", "user", "assistant", "user"]
    assert stream.messages[1]["content"] == "Who was Piaget?"  # type: ignore[attr-defined]


def test_no_retrieval_above_the_floor_answers_with_the_no_answer_state(monkeypatch):
    _ground(monkeypatch, chunks=[], usage={"prompt_tokens": 6, "total_tokens": 6})
    monkeypatch.setattr(
        rag, "chat_stream", lambda *args, **kwargs: pytest.fail("should not call the model")
    )

    frames = _frames(client.post("/chat", json={"message": "What is the answer to life?"}))
    kinds = [frame["type"] for frame in frames]

    assert kinds == ["sources", "no_answer", "done"]
    assert frames[0]["sources"] == []
    assert "could not find" in frames[1]["message"]
    # The question was still embedded, and that is what the stream cost.
    assert frames[-1]["usage"]["total_tokens"] == 6


def test_a_summary_uses_its_own_brief(monkeypatch):
    stream = _stream()
    _ground(monkeypatch)
    monkeypatch.setattr(rag, "chat_stream", stream)

    client.post(
        "/chat",
        json={"mode": "summarize", "message": "Summarize this.", "document_id": 7},
    )

    assert "Summarise the document" in stream.messages[0]["content"]  # type: ignore[attr-defined]


def test_a_summary_needs_a_document():
    assert client.post("/chat", json={"mode": "summarize", "message": "Summarize this."}).status_code == 422


def test_a_provider_failure_before_any_text_is_reported_as_an_error(monkeypatch):
    def exploding(messages, settings, *, temperature=0.2):
        raise rag.LLMError("The LLM provider answered 500.")
        yield  # pragma: no cover - makes this a generator

    _ground(monkeypatch)
    monkeypatch.setattr(rag, "chat_stream", exploding)

    frames = _frames(client.post("/chat", json={"message": "What is X?"}))

    assert [frame["type"] for frame in frames] == ["sources", "error"]
    assert "500" in frames[-1]["message"]


def test_a_retrieval_failure_is_reported_as_an_error(monkeypatch):
    def exploding(payload, settings):
        raise rag.LLMError("The embeddings provider answered 500.")

    monkeypatch.setattr(rag, "_retrieve", exploding)

    frames = _frames(client.post("/chat", json={"message": "What is X?"}))

    assert [frame["type"] for frame in frames] == ["error"]
    assert "500" in frames[0]["message"]
