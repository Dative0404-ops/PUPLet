"""LLM-backed question drafting for the generation pipeline.

Laravel owns the schema and the queue; this module does the two things the
backend cannot do for itself: read the grounded page text out of
`document_pages`, and ask an LLM to turn it into multiple-choice items. The
provider is whatever OpenAI-compatible endpoint the environment points
`LLM_BASE_URL` at, so the service is not tied to one vendor.

The output is validated with Pydantic before it ever leaves the process: a model
that returns five options, an out-of-range answer key or prose wrapped around the
JSON is a 422 the backend can record, not a corrupt question in the bank.
"""

from __future__ import annotations

from enum import Enum
from typing import Any

from pydantic import BaseModel, Field, ValidationError, field_validator, model_validator
from sqlalchemy import text

from app.core.config import get_settings
from app.db import engine
from app.llm import LLMError, Usage, chat_json, price_usage


class GenerationError(Exception):
    """The request could not be grounded, or the provider could not be reached.

    Carries the HTTP status the endpoint should answer with, so "these pages
    have no text" (422) and "the provider is down" (502) stay distinguishable.
    """

    def __init__(self, message: str, status_code: int = 422) -> None:
        super().__init__(message)
        self.status_code = status_code


class QuestionType(str, Enum):
    Standard = "standard"
    ScenarioBased = "scenario_based"


class Difficulty(str, Enum):
    Easy = "easy"
    Medium = "medium"
    Hard = "hard"


class BloomLevel(str, Enum):
    Remember = "remember"
    Understand = "understand"
    Apply = "apply"
    Analyze = "analyze"
    Evaluate = "evaluate"
    Create = "create"


class GenerateQuestionsRequest(BaseModel):
    """What Laravel posts to `/generate-questions`.

    `subject_id` / `topic_id` are ids, not names: this service reads the
    taxonomy from the same database, so the caller does not have to know what the
    rows are called.
    """

    document_id: int
    page_from: int = Field(ge=1)
    page_to: int = Field(ge=1)
    subject_id: int | None = None
    topic_id: int | None = None
    count: int = Field(default=5, ge=1, le=20)
    difficulty: Difficulty | None = None
    question_type: QuestionType = QuestionType.Standard
    bloom_level: BloomLevel | None = None

    @model_validator(mode="after")
    def _ordered_pages(self) -> "GenerateQuestionsRequest":
        if self.page_to < self.page_from:
            raise ValueError("page_to must not be before page_from.")
        return self


class GeneratedQuestion(BaseModel):
    """One drafted item. Mirrors `StoreQuestionRequest`'s contract."""

    body: str = Field(min_length=1, max_length=5000)
    options: list[str] = Field(min_length=4, max_length=4)
    correct_index: int = Field(ge=0, le=3)
    explanation: str = Field(default="", max_length=5000)
    difficulty: Difficulty
    bloom_level: BloomLevel | None = None
    source_page: int = Field(ge=1)

    @field_validator("body", "explanation")
    @classmethod
    def _strip(cls, value: str) -> str:
        return value.strip()

    @field_validator("options")
    @classmethod
    def _choices(cls, options: list[str]) -> list[str]:
        cleaned = [option.strip() for option in options]

        if any(option == "" for option in cleaned):
            raise ValueError("every choice must be non-empty.")

        return cleaned


class GenerateQuestionsResponse(BaseModel):
    provider: str
    model: str
    usage: Usage
    questions: list[GeneratedQuestion]


_SYSTEM_PROMPT = (
    "You are an exam item writer for the Philippine Licensure Examination for "
    "Teachers. You draft multiple-choice questions grounded strictly in the "
    "source material you are given, and you never use outside knowledge. "
    "Reply with a single JSON object and nothing else, shaped exactly like: "
    '{"questions": [{"body": "the question", "options": ["a", "b", "c", "d"], '
    '"correct_index": 0, "explanation": "why the answer is right", '
    '"difficulty": "easy" | "medium" | "hard", '
    '"bloom_level": "remember" | "understand" | "apply" | "analyze" | "evaluate" '
    '| "create" | null, "source_page": 1}]}. '
    "Every item has exactly four distinct, plausible choices and one correct "
    "answer. `correct_index` is the zero-based position of the right choice."
)


def generate_questions(payload: GenerateQuestionsRequest) -> GenerateQuestionsResponse:
    """Ground a request in the source pages, ask the provider, validate the reply."""
    settings = get_settings()

    pages = _load_pages(payload)
    subject, topic = _load_taxonomy(payload)
    messages = _build_messages(payload, pages, subject, topic)

    content, raw_usage = _call_llm(messages, settings)

    return GenerateQuestionsResponse(
        provider=settings.llm_provider,
        model=settings.llm_model,
        usage=price_usage(raw_usage, settings),
        questions=_parse_questions(content, payload.count),
    )


def _load_pages(payload: GenerateQuestionsRequest) -> list[tuple[int, str]]:
    """The extracted text of the requested pages, in page order.

    Grounding is the whole point, so a request whose pages carry no readable text
    is refused rather than answered from the model's own knowledge.
    """
    statement = text(
        "SELECT page_number, text FROM document_pages "
        "WHERE document_id = :document_id "
        "AND page_number BETWEEN :page_from AND :page_to "
        "ORDER BY page_number"
    )

    with engine.connect() as connection:
        rows = connection.execute(
            statement,
            {
                "document_id": payload.document_id,
                "page_from": payload.page_from,
                "page_to": payload.page_to,
            },
        ).all()

    pages = [
        (int(row.page_number), str(row.text).strip())
        for row in rows
        if str(row.text or "").strip()
    ]

    if not pages:
        raise GenerationError(
            "The selected pages have no extracted text to ground questions on."
        )

    return pages


def _load_taxonomy(payload: GenerateQuestionsRequest) -> tuple[str | None, str | None]:
    """Resolve the subject and topic names the prompt should mention."""
    with engine.connect() as connection:
        subject = None
        if payload.subject_id is not None:
            subject = connection.execute(
                text("SELECT name FROM subjects WHERE id = :id"),
                {"id": payload.subject_id},
            ).scalar()

        topic = None
        if payload.topic_id is not None:
            topic = connection.execute(
                text("SELECT name FROM topics WHERE id = :id"),
                {"id": payload.topic_id},
            ).scalar()

    return subject, topic


def _build_messages(
    payload: GenerateQuestionsRequest,
    pages: list[tuple[int, str]],
    subject: str | None,
    topic: str | None,
) -> list[dict[str, str]]:
    excerpts = "\n\n".join(f"[page {number}]\n{body}" for number, body in pages)

    directives = [
        f"Write exactly {payload.count} multiple-choice questions.",
        "Ground every question ONLY in the excerpts below — never use outside "
        "knowledge, and set source_page to the page the item came from.",
    ]

    if subject:
        directives.append(f'The questions are for the subject "{subject}".')
    if topic:
        directives.append(f'They should target the topic "{topic}".')
    if payload.difficulty:
        directives.append(
            f"Every question must be {payload.difficulty.value} difficulty."
        )
    if payload.bloom_level:
        directives.append(
            f"Every question must sit at Bloom's {payload.bloom_level.value} level."
        )
    if payload.question_type is QuestionType.ScenarioBased:
        directives.append(
            "Phrase each item as an applied scenario that a teacher would face, "
            "not a rote recall of a definition."
        )

    return [
        {"role": "system", "content": _SYSTEM_PROMPT},
        {"role": "user", "content": "\n".join(directives) + "\n\nExcerpts:\n" + excerpts},
    ]


def _call_llm(
    messages: list[dict[str, str]],
    settings: Any,
) -> tuple[dict[str, Any], dict[str, Any]]:
    """POST the chat-completions call and return ``(json_body, usage)``.

    The wire contract lives in `app.llm`, shared with the verification pipeline.
    The provider's failures are re-raised as `GenerationError` so `/generate-questions`
    keeps answering 502 for an upstream problem rather than a bare 500.
    """
    try:
        return chat_json(messages, settings, temperature=0.4)
    except LLMError as exc:
        raise GenerationError(str(exc), status_code=exc.status_code) from exc


def _parse_questions(content: dict[str, Any], count: int) -> list[GeneratedQuestion]:
    """Validate the model's items, dropping any that fail and keeping the rest."""
    raw = content.get("questions")

    if not isinstance(raw, list) or not raw:
        raise GenerationError("The LLM provider returned no questions.", status_code=502)

    questions: list[GeneratedQuestion] = []

    for item in raw[:count]:
        try:
            questions.append(GeneratedQuestion.model_validate(item))
        except ValidationError:
            continue

    if not questions:
        raise GenerationError(
            "None of the generated questions passed validation.", status_code=502
        )

    return questions
