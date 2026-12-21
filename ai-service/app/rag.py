"""The retrieval-augmented study assistant.

`/chat` differs from the other pipelines in what it owes the caller: they answer
once with a finished document, while this one answers as it is written. A
student asks a question, the service finds the passages in the library that bear
on it, and the provider's reply is streamed back as `text/event-stream`.

Three things make the answer *grounded* rather than merely generated:

* Only text extracted from a `ready` document is retrievable, and the search is
  scoped to the subject the student picked.
* The system prompt forbids outside knowledge and asks for an inline `[p. N]`
  citation, and the retrieved passages are attached to the prompt.
* When nothing clears the similarity floor the model is not called at all: a
  `no_answer` frame goes out instead, so "the sources do not cover this" is
  decided by retrieval rather than trusted to the model to admit.

Chunking is what makes any of it searchable. A page is a fine unit of reading
but a poor unit of retrieval — an idea spanning a page break would be missed,
and a page holding three unrelated sections would come back whole. `_chunk_page`
splits a page into windows that break on sentence ends where it can, with a
small overlap so a sentence cut in two still appears intact in one of them.
"""

from __future__ import annotations

import json
from enum import Enum
from typing import Any, Iterator

from pydantic import BaseModel, Field, model_validator
from sqlalchemy import text
from sqlalchemy.exc import SQLAlchemyError

from app.core.config import get_settings
from app.db import engine
from app.llm import LLMError, Usage, chat_stream, embed_vectors, price_usage


class RagError(Exception):
    """The request could not be grounded.

    Carries the HTTP status the endpoint should answer with, so "this document
    has no extracted text to index" (422) stays distinguishable from the
    provider being unreachable (502).
    """

    def __init__(self, message: str, status_code: int = 422) -> None:
        super().__init__(message)
        self.status_code = status_code


class ChatMode(str, Enum):
    """What the student is asking the assistant to do."""

    Answer = "answer"
    Explain = "explain"
    Summarize = "summarize"


class ChatTurn(BaseModel):
    """One earlier message, replayed so a follow-up reads in context."""

    role: str = Field(pattern="^(user|assistant)$")
    content: str = Field(min_length=1, max_length=8000)


class ChatRequest(BaseModel):
    """What Laravel posts to `/chat`.

    The conversation is not re-sent whole: Laravel keeps it and replays the
    recent turns as `history`, which the service trims again to `chat_history_turns`.
    `subject_id` is the student's scope picker (null means every ready document);
    `document_id` is required only for a summary, which is about one document by
    definition rather than a search.
    """

    mode: ChatMode = ChatMode.Answer
    message: str = Field(min_length=1, max_length=2000)
    subject_id: int | None = None
    document_id: int | None = None
    history: list[ChatTurn] = Field(default_factory=list, max_length=40)

    @model_validator(mode="after")
    def _summary_names_a_document(self) -> "ChatRequest":
        if self.mode is ChatMode.Summarize and self.document_id is None:
            raise ValueError("document_id is required to summarize a document.")
        return self


class SourceCitation(BaseModel):
    """A passage an answer rests on, carried to the UI as a citation chip."""

    chunk_id: int
    document_id: int
    document_title: str | None = None
    page_number: int
    excerpt: str
    similarity: float | None = None


class RetrievedChunk(BaseModel):
    """A passage as the prompt sees it: the full text, plus its provenance."""

    chunk_id: int
    document_id: int
    document_title: str | None = None
    page_number: int
    content: str
    similarity: float = 1.0


class EmbedDocumentRequest(BaseModel):
    """What Laravel posts to `/embed-document` after a document is extracted."""

    document_id: int


class EmbedDocumentResponse(BaseModel):
    provider: str
    model: str
    pages: int
    chunks: int
    usage: Usage


#: How much of a passage travels to the UI as a chip. The chip is a pointer, not
#: the reading; the page it opens is the reading.
_CITATION_CHAR_LIMIT = 320

#: How much of a document is sent to the model for a summary. A summary wants
#: the shape of the whole document, so this is far wider than a search window,
#: but still bounded — an unreasonably long PDF is summarised from its opening.
_SUMMARY_CHAR_BUDGET = 14000

#: The system brief for a question. Grounding is stated as a hard rule rather
#: than a preference, and the citation format is fixed so the chips in the UI
#: and the inline text agree.
_ANSWER_PROMPT = (
    "You are a study assistant for the Philippine Licensure Examination for "
    "Teachers (LET). Answer the student's question using ONLY the source "
    "passages given below, and ground every claim in them.\n"
    "- Cite the page each fact came from inline, like [p. 3].\n"
    "- If the passages do not contain the answer, say plainly that the provided "
    "sources do not cover it. Never fall back on outside knowledge.\n"
    "- Be direct and teach the point; a reviewee should be able to act on what "
    "you wrote.\n"
    "Reply in plain prose, with no JSON and no section headings."
)

_EXPLAIN_PROMPT = (
    "You are a study assistant for the Philippine Licensure Examination for "
    "Teachers (LET). The student has named a concept and wants it explained. "
    "Build the explanation ONLY from the source passages below.\n"
    "- Define the concept, then unpack how it works, using the passages as your "
    "evidence and citing the page inline, like [p. 3].\n"
    "- Where the passages are silent on part of the concept, say so rather than "
    "filling the gap from outside knowledge.\n"
    "- Prefer a concrete example drawn from the passages to an abstract one.\n"
    "Reply in plain prose, with no JSON and no section headings."
)

_SUMMARY_PROMPT = (
    "You are a study assistant for the Philippine Licensure Examination for "
    "Teachers (LET). Summarise the document whose passages are given below, so a "
    "reviewee can decide what to read.\n"
    "- Open with two or three sentences stating what the document covers.\n"
    "- Then list the key points it makes, each grounded in a passage and citing "
    "the page inline, like [p. 3].\n"
    "- Summarise only what is in the passages. If they are too fragmentary to "
    "summarise honestly, say so.\n"
    "Reply in plain prose, with no JSON and no section headings."
)

_PROMPTS = {
    ChatMode.Answer: _ANSWER_PROMPT,
    ChatMode.Explain: _EXPLAIN_PROMPT,
    ChatMode.Summarize: _SUMMARY_PROMPT,
}

#: What the student is told when retrieval comes back empty. Phrased as a
#: statement about the library, because that is what was actually checked.
_NO_ANSWER = (
    "I could not find anything in your study sources that answers this. "
    "Try rephrasing the question, or pick a subject that covers it."
)


def embed_document(payload: EmbedDocumentRequest) -> EmbedDocumentResponse:
    """Chunk a document's pages and store their vectors for retrieval.

    Called by Laravel's queued job once extraction has filled `document_pages`.
    The write replaces whatever was stored for the document before, so
    re-indexing after a re-extract leaves no stale passages behind.
    """
    settings = get_settings()

    pages = _load_pages(payload.document_id)

    if not pages:
        raise RagError("This document has no extracted text to index.")

    chunks = _chunks_for(pages, settings)

    vectors, raw_usage = _embed_all([content for _, _, content in chunks], settings)

    _store_chunks(payload.document_id, chunks, vectors, settings)

    return EmbedDocumentResponse(
        provider=settings.llm_provider,
        model=settings.embedding_model,
        pages=len(pages),
        chunks=len(chunks),
        usage=price_usage(raw_usage, settings),
    )


def stream_chat(payload: ChatRequest) -> Iterator[str]:
    """Answer a chat request as a stream of `text/event-stream` frames.

    The frames are the wire contract Laravel proxies and reads back:

    * ``{"type": "sources", "sources": [...]}`` — sent first, the citations the
      answer is allowed to use;
    * ``{"type": "delta", "text": "..."}`` — the next piece of the answer;
    * ``{"type": "no_answer", "message": "..."}`` — retrieval found nothing, so
      no answer was attempted;
    * ``{"type": "done", "provider": "...", "model": "...", "usage": {...}}`` —
      the stream closed, and this is what it cost. The provider and model name
      the call Laravel records in `ai_usage_logs`, the same way the other
      pipelines report them;
    * ``{"type": "error", "message": "..."}`` — the stream failed after it had
      already started and cannot be answered with an HTTP status any more.
    """
    settings = get_settings()

    try:
        chunks, embed_usage = _retrieve(payload, settings)
    except LLMError as exc:
        yield _frame({"type": "error", "message": str(exc)})
        return
    except SQLAlchemyError:
        yield _frame({"type": "error", "message": "The study library is unavailable."})
        return

    if not chunks:
        yield _frame({"type": "sources", "sources": []})
        yield _frame({"type": "no_answer", "message": _NO_ANSWER})
        yield _frame(
            {
                "type": "done",
                # Only the query was embedded, so this is the embeddings call.
                "provider": settings.llm_provider,
                "model": settings.embedding_model,
                "usage": price_usage(embed_usage, settings).model_dump(),
            }
        )
        return

    yield _frame({"type": "sources", "sources": [_citation(chunk) for chunk in chunks]})

    messages = _build_messages(payload, chunks, settings)

    chat_usage: dict[str, Any] = {}

    try:
        for delta, usage in chat_stream(
            messages, settings, temperature=settings.chat_temperature
        ):
            if delta:
                yield _frame({"type": "delta", "text": delta})

            if usage:
                chat_usage = usage
    except LLMError as exc:
        # The sources are already out, so the headers are long sent: the only
        # way left to report failure is a frame.
        yield _frame({"type": "error", "message": str(exc)})
        return

    usage = price_usage(_merge_usage(embed_usage, chat_usage), settings)

    yield _frame(
        {
            "type": "done",
            "provider": settings.llm_provider,
            "model": settings.llm_model,
            "usage": usage.model_dump(),
        }
    )


def _retrieve(
    payload: ChatRequest,
    settings: Any,
) -> tuple[list[RetrievedChunk], dict[str, Any]]:
    """The passages to ground on, and what finding them cost.

    A summary is not a search — it reads one document — so it skips the query
    embedding entirely and returns straight away.
    """
    if payload.mode is ChatMode.Summarize:
        return _document_chunks(payload.document_id or 0), {}

    vectors, usage = embed_vectors([payload.message.strip()], settings)

    return _search(vectors[0], payload.subject_id, settings), usage


def _search(
    vector: list[float],
    subject_id: int | None,
    settings: Any,
) -> list[RetrievedChunk]:
    """The closest stored passages, above the similarity floor, in rank order.

    Cosine distance is the ordering; the floor turns a weak neighbour into no
    neighbour, which is what lets an off-topic question land on `no_answer`
    instead of on the least-bad page in the library.
    """
    literal = _vector_literal(vector)

    statement = (
        "SELECT c.id AS chunk_id, c.document_id, c.page_number, c.content, "
        "d.title AS document_title, "
        "1 - (c.embedding <=> CAST(:embedding AS vector)) AS similarity "
        "FROM document_chunks c "
        "JOIN documents d ON d.id = c.document_id "
        "WHERE d.status = 'ready'"
    )
    parameters: dict[str, Any] = {"embedding": literal, "limit": settings.chat_retrieval_top_k}

    # A student who picked a subject is only owed answers from it; one who
    # picked "All" searches the whole ready library.
    if subject_id is not None:
        statement += " AND d.subject_id = :subject_id"
        parameters["subject_id"] = subject_id

    statement += " ORDER BY c.embedding <=> CAST(:embedding AS vector) LIMIT :limit"

    with engine.connect() as connection:
        rows = connection.execute(text(statement), parameters).all()

    return [
        _row_to_chunk(row)
        for row in rows
        if float(row.similarity) >= settings.chat_retrieval_min_similarity
    ]


def _document_chunks(document_id: int) -> list[RetrievedChunk]:
    """Every passage of one document, in reading order, within a char budget."""
    statement = text(
        "SELECT c.id AS chunk_id, c.document_id, c.page_number, c.content, "
        "d.title AS document_title "
        "FROM document_chunks c "
        "JOIN documents d ON d.id = c.document_id "
        "WHERE c.document_id = :document_id "
        "ORDER BY c.page_number, c.chunk_index"
    )

    with engine.connect() as connection:
        rows = connection.execute(statement, {"document_id": document_id}).all()

    chunks: list[RetrievedChunk] = []
    budget = _SUMMARY_CHAR_BUDGET

    for row in rows:
        content = str(row.content or "").strip()

        if not content:
            continue

        chunks.append(_row_to_chunk(row))
        budget -= len(content)

        if budget <= 0:
            break

    return chunks


def _row_to_chunk(row: Any) -> RetrievedChunk:
    similarity = getattr(row, "similarity", None)

    return RetrievedChunk(
        chunk_id=int(row.chunk_id),
        document_id=int(row.document_id),
        document_title=str(row.document_title) if row.document_title else None,
        page_number=int(row.page_number),
        content=str(row.content or "").strip(),
        similarity=round(float(similarity), 4) if similarity is not None else 1.0,
    )


def _citation(chunk: RetrievedChunk) -> dict[str, Any]:
    return SourceCitation(
        chunk_id=chunk.chunk_id,
        document_id=chunk.document_id,
        document_title=chunk.document_title,
        page_number=chunk.page_number,
        excerpt=_excerpt(chunk.content, _CITATION_CHAR_LIMIT),
        similarity=chunk.similarity,
    ).model_dump()


def _build_messages(
    payload: ChatRequest,
    chunks: list[RetrievedChunk],
    settings: Any,
) -> list[dict[str, str]]:
    """Assemble the prompt: the mode's brief, the recent turns, then the ask.

    Only the current turn carries passages. Earlier turns are replayed as bare
    question and answer so a follow-up like "and why?" reads in context, without
    re-sending the pages an earlier answer was grounded on.
    """
    passages = "\n\n".join(
        f"[p. {chunk.page_number}] {chunk.content}" for chunk in chunks
    )

    messages: list[dict[str, str]] = [
        {"role": "system", "content": _PROMPTS[payload.mode]}
    ]

    for turn in _history(payload.history, settings.chat_history_turns):
        messages.append({"role": turn.role, "content": turn.content})

    instruction = payload.message.strip()

    messages.append(
        {
            "role": "user",
            "content": f"Source passages:\n{passages}\n\n{instruction}",
        }
    )

    return messages


def _history(turns: list[ChatTurn], limit: int) -> list[ChatTurn]:
    """The tail of the conversation, trimmed to whole recent turns.

    A `limit` of N means N student turns, so the window is the last 2N messages.
    """
    if limit <= 0 or not turns:
        return []

    return [turn for turn in turns[-limit * 2 :] if turn.content.strip()]


def _load_pages(document_id: int) -> list[tuple[int, str]]:
    """The document's extracted pages, in order, with their text."""
    statement = text(
        "SELECT page_number, text FROM document_pages "
        "WHERE document_id = :document_id "
        "ORDER BY page_number"
    )

    with engine.connect() as connection:
        rows = connection.execute(statement, {"document_id": document_id}).all()

    return [
        (int(row.page_number), str(row.text).strip())
        for row in rows
        if str(row.text or "").strip()
    ]


def _chunks_for(
    pages: list[tuple[int, str]],
    settings: Any,
) -> list[tuple[int, int, str]]:
    """Split pages into ``(page_number, chunk_index, content)`` rows.

    `chunk_index` is the document's own running count rather than a per-page
    one, which keeps retrieval order and re-indexing unambiguous: a chunk's
    identity is the document it came from and where it sits in that document.
    """
    chunks: list[tuple[int, int, str]] = []
    index = 0

    for page_number, page_text in pages:
        for content in _chunk_page(
            page_text, settings.chunk_chars, settings.chunk_overlap_chars
        ):
            chunks.append((page_number, index, content))
            index += 1

    return chunks


def _chunk_page(text_value: str, size: int, overlap: int) -> list[str]:
    """Split one page's text into overlapping windows that end on a boundary.

    Whitespace is collapsed first so the windows count characters of content
    rather than of layout. Each window is then extended to the nearest sentence
    end, falling back to a word boundary and finally to a hard cut — and the
    next window starts `overlap` characters back, so a sentence spanning the cut
    is whole in at least one of the two.
    """
    collapsed = " ".join(text_value.split())

    if not collapsed:
        return []

    if len(collapsed) <= size:
        return [collapsed]

    chunks: list[str] = []
    start = 0
    length = len(collapsed)

    while start < length:
        end = min(start + size, length)

        if end < length:
            end = start + _break_point(collapsed[start:end])

        chunk = collapsed[start:end].strip()

        if chunk:
            chunks.append(chunk)

        if end >= length:
            break

        start = max(end - overlap, start + 1)

    return chunks


def _break_point(window: str) -> int:
    """Where to cut `window`, preferring a sentence end over a word end.

    A terminator only counts if it sits past the window's midpoint: cutting near
    the start would produce a sliver of a chunk and leave the next window
    carrying almost the whole thing.
    """
    for terminator in (". ", "? ", "! ", "; ", "\n"):
        index = window.rfind(terminator)

        if index >= len(window) // 2:
            return index + len(terminator)

    space = window.rfind(" ")

    return space + 1 if space > 0 else len(window)


def _embed_all(
    texts: list[str],
    settings: Any,
) -> tuple[list[list[float]], dict[str, Any]]:
    """Embed every passage, in batches, summing what the batches cost.

    A long document has more passages than one embeddings request should carry,
    so the work is chunked the same way the text is and the usage is added up.
    """
    if not texts:
        return [], {}

    batch_size = 100
    vectors: list[list[float]] = []
    usages: list[dict[str, Any]] = []

    for start in range(0, len(texts), batch_size):
        batch = texts[start : start + batch_size]
        batch_vectors, usage = embed_vectors(batch, settings)
        vectors.extend(batch_vectors)
        usages.append(usage)

    return vectors, _merge_usage(*usages)


def _store_chunks(
    document_id: int,
    chunks: list[tuple[int, int, str]],
    vectors: list[list[float]],
    settings: Any,
) -> None:
    """Replace the document's stored passages with this run's.

    Delete-then-insert rather than upsert: a re-extract can shorten a document
    or change where its sections fall, and an upsert would leave the passages
    that no longer exist behind for retrieval to find.
    """
    statement = text(
        "INSERT INTO document_chunks "
        "(document_id, page_number, chunk_index, content, model, embedding, created_at, updated_at) "
        "VALUES (:document_id, :page_number, :chunk_index, :content, :model, "
        "CAST(:embedding AS vector), NOW(), NOW())"
    )

    with engine.begin() as connection:
        connection.execute(
            text("DELETE FROM document_chunks WHERE document_id = :document_id"),
            {"document_id": document_id},
        )

        for (page_number, chunk_index, content), vector in zip(chunks, vectors):
            connection.execute(
                statement,
                {
                    "document_id": document_id,
                    "page_number": page_number,
                    "chunk_index": chunk_index,
                    "content": content,
                    "model": settings.embedding_model,
                    "embedding": _vector_literal(vector),
                },
            )


def _vector_literal(vector: list[float]) -> str:
    """Render a vector as pgvector's text form.

    `register_vector` is deliberately not wired to the engine, so psycopg is not
    adapting lists into `vector` for us; the column cast does the work instead.
    """
    return "[" + ",".join(f"{value:.8f}" for value in vector) + "]"


def _merge_usage(*usages: dict[str, Any]) -> dict[str, Any]:
    """Add up token counts across the calls one answer spent."""
    total = {"prompt_tokens": 0, "completion_tokens": 0, "total_tokens": 0}

    for usage in usages:
        for key in total:
            total[key] += int(usage.get(key) or 0)

    return total


def _excerpt(text_value: str, limit: int) -> str:
    """Trim a passage for display, on a word boundary."""
    collapsed = " ".join(text_value.split())

    if len(collapsed) <= limit:
        return collapsed

    return collapsed[:limit].rsplit(" ", 1)[0] + "…"


def _frame(payload: dict[str, Any]) -> str:
    """One server-sent event. Laravel reads these frames line by line."""
    return "data: " + json.dumps(payload, ensure_ascii=False) + "\n\n"
