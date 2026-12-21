"""AI review of a question the bank already holds.

`/verify-question` is the mirror image of `/generate-questions`: drafting reads
the source pages and writes items, verification reads an item, re-reads the page
it claims to come from, and asks a model to argue with it. The verdict is
advisory — Laravel files it in `question_verifications` beside the manual
Approve/Reject buttons and leaves the decision to the reviewer, so a wrong call
here can never move a question into the examinable pool on its own.

Two of the answers are deliberately not the model's to give:

* **Duplicate detection** is a vector search. The question is embedded, its
  vector is stored in `question_embeddings`, and the nearest stored vectors are
  compared by cosine distance — the same two questions score the same way
  twice, which a model's opinion would not.
* **The quality score** is arithmetic over the model's own findings, so the
  number printed next to the checks can never disagree with them.
"""

from __future__ import annotations

from typing import Any

from pydantic import BaseModel, Field, ValidationError, model_validator
from sqlalchemy import text
from sqlalchemy.exc import SQLAlchemyError

from app.core.config import get_settings
from app.db import engine
from app.llm import LLMError, Usage, chat_json, embed_vectors, price_usage


class VerificationError(Exception):
    """The question could not be reviewed.

    Carries the HTTP status the endpoint should answer with, so "the provider
    could not be reached" (502) stays distinguishable from a bad request (422).
    """

    def __init__(self, message: str, status_code: int = 422) -> None:
        super().__init__(message)
        self.status_code = status_code


class VerifyQuestionRequest(BaseModel):
    """What Laravel posts to `/verify-question`.

    The question travels whole — body, choices and answer key — because the
    service has no reason to read the bank back for something Laravel already
    holds. The provenance ids are what let it re-read the grounding page.
    """

    question_id: int
    body: str = Field(min_length=1, max_length=5000)
    options: list[str] = Field(min_length=4, max_length=4)
    correct_index: int = Field(ge=0, le=3)
    explanation: str | None = Field(default=None, max_length=5000)
    subject_id: int | None = None
    source_document_id: int | None = None
    source_page: int | None = None


class VerificationChecks(BaseModel):
    """The five judgements, stored as five columns.

    The three that depend on the source material are nullable: an item with no
    page behind it cannot be judged for relevance or for unsupported claims, and
    reporting `false` for them would read as a finding rather than as "not
    assessed".
    """

    answer_correct: bool
    explanation_accurate: bool | None = None
    relevant_to_source: bool | None = None
    ambiguous: bool = False
    unsupported_info: bool | None = None


class CitedPage(BaseModel):
    """A page the verdict rests on, with the text it rests on."""

    page_number: int
    excerpt: str


class DuplicateMatch(BaseModel):
    """A question already in the bank that reads like this one."""

    question_id: int
    similarity: float
    body: str


class VerifyQuestionResponse(BaseModel):
    question_id: int
    provider: str
    model: str
    checks: VerificationChecks
    recommended_index: int | None = None
    quality_score: int = Field(ge=0, le=100)
    confidence: float = Field(ge=0, le=1)
    cited_pages: list[CitedPage] = Field(default_factory=list)
    duplicates: list[DuplicateMatch] = Field(default_factory=list)
    issues: list[str] = Field(default_factory=list)
    source_available: bool = False
    usage: Usage


class EmbedQuestionItem(BaseModel):
    """One question the backfill asks to have vectorised."""

    question_id: int
    body: str = Field(min_length=1, max_length=5000)
    options: list[str] = Field(default_factory=list, max_length=4)


class EmbedQuestionsRequest(BaseModel):
    questions: list[EmbedQuestionItem] = Field(min_length=1, max_length=100)


class EmbedQuestionsResponse(BaseModel):
    provider: str
    model: str
    embedded: int
    usage: Usage


class _ModelVerdict(BaseModel):
    """The shape the model is asked to answer in.

    Every field but `answer_correct` has a default, so a model that omits an
    aside still produces a usable verdict instead of failing the whole review.
    """

    answer_correct: bool
    explanation_accurate: bool | None = None
    relevant_to_source: bool | None = None
    ambiguous: bool = False
    unsupported_info: bool | None = None
    recommended_index: int | None = None
    cited_pages: list[int] = Field(default_factory=list)
    issues: list[str] = Field(default_factory=list)
    confidence: float = 0.5

    @model_validator(mode="after")
    def _sane(self) -> "_ModelVerdict":
        if self.recommended_index is not None and not 0 <= self.recommended_index <= 3:
            self.recommended_index = None

        self.confidence = min(max(self.confidence, 0.0), 1.0)
        self.issues = [str(issue).strip() for issue in self.issues if str(issue).strip()]

        return self


_SYSTEM_PROMPT = (
    "You are a quality reviewer for the Philippine Licensure Examination for "
    "Teachers question bank. You are given one multiple-choice item and, when "
    "available, the source page it was drafted from. Judge the item and reply "
    "with a single JSON object and nothing else, shaped exactly like: "
    '{"answer_correct": true, "explanation_accurate": true, '
    '"relevant_to_source": true, "ambiguous": false, "unsupported_info": false, '
    '"recommended_index": 2, "cited_pages": [3], '
    '"issues": ["a short note about anything wrong"], "confidence": 0.85}. '
    "`answer_correct` says whether the stored key really is the best answer; "
    "`recommended_index` is the zero-based choice you would key instead. "
    "`explanation_accurate` says whether the explanation matches the source. "
    "`relevant_to_source` says whether the item is answerable from the source "
    "page. `ambiguous` says whether more than one choice could be defended. "
    "`unsupported_info` says whether the item depends on facts the source does "
    "not contain. `cited_pages` lists the source page numbers you actually used. "
    "`confidence` is your own certainty from 0 to 1. When no source page is "
    "given, set the three source-dependent fields to null and cite no pages. "
    "Never invent facts that are not in the source, and never soften a real "
    "problem to be agreeable."
)

#: How much of a page is sent for grounding. A page of prose is enough to judge
#: an item; sending more only spends tokens.
_SOURCE_CHAR_LIMIT = 6000

#: Cited pages to fall back on when the model names none but was shown some.
_FALLBACK_CITED = 3

#: What each failed check costs the quality score, paired with the value that
#: counts as a failure. The weights are deliberately front-loaded on
#: correctness: an item with the wrong answer key is unusable no matter how well
#: written it is.
#:
#: The direction differs by check. `answer_correct` and its neighbours are
#: qualities, so they fail when they come back `False`; `ambiguous` and
#: `unsupported_info` are faults, so they only cost anything when they are
#: `True`. A `None` (the check was never assessed) matches neither and is free.
_PENALTIES = {
    "answer_correct": (35, False),
    "explanation_accurate": (20, False),
    "relevant_to_source": (15, False),
    "ambiguous": (15, True),
    "unsupported_info": (15, True),
}

#: Taken off once a near-duplicate exists in the bank. Redundant items waste
#: exam slots rather than mislead anyone, so this costs less than a wrong key.
_DUPLICATE_PENALTY = 15


def verify_question(payload: VerifyQuestionRequest) -> VerifyQuestionResponse:
    """Ground a question in its own source page, ask the provider, score the reply."""
    settings = get_settings()

    source = _load_source(payload)
    content, raw_usage = _call_llm(_build_messages(payload, source), settings)
    verdict = _parse_verdict(content)

    duplicates, availability_issue = _find_duplicates(payload, settings)

    issues = list(verdict.issues)

    if availability_issue is not None:
        issues.append(availability_issue)

    return VerifyQuestionResponse(
        question_id=payload.question_id,
        provider=settings.llm_provider,
        model=settings.llm_model,
        checks=VerificationChecks(
            answer_correct=verdict.answer_correct,
            explanation_accurate=verdict.explanation_accurate,
            relevant_to_source=verdict.relevant_to_source,
            ambiguous=verdict.ambiguous,
            unsupported_info=verdict.unsupported_info,
        ),
        recommended_index=verdict.recommended_index,
        quality_score=_score(verdict, duplicates),
        confidence=round(verdict.confidence, 3),
        cited_pages=_cited(verdict.cited_pages, source),
        duplicates=duplicates,
        issues=issues,
        source_available=bool(source),
        usage=price_usage(raw_usage, settings),
    )


def embed_questions(payload: EmbedQuestionsRequest) -> EmbedQuestionsResponse:
    """Vectorise a batch of questions and store the vectors for duplicate checks.

    This is what the `questions:embed` backfill calls: verification only ever
    compares against what is already stored, so the existing bank has to be
    seeded once. Re-running is harmless — the write is an upsert keyed on the
    question id.
    """
    settings = get_settings()

    texts = [_item_text(item.body, item.options) for item in payload.questions]
    vectors, raw_usage = embed_vectors(texts, settings)

    _store_embeddings(
        [(item.question_id, vector) for item, vector in zip(payload.questions, vectors)],
        settings,
    )

    return EmbedQuestionsResponse(
        provider=settings.llm_provider,
        model=settings.embedding_model,
        embedded=len(vectors),
        usage=price_usage(raw_usage, settings),
    )


def _load_source(payload: VerifyQuestionRequest) -> list[tuple[int, str]]:
    """The extracted text of the page the item claims to come from.

    An item with no provenance — authored by hand, never tied to a document —
    simply has no source, which is not a failure: its verdict is just narrower.
    """
    if payload.source_document_id is None:
        return []

    statement = "SELECT page_number, text FROM document_pages WHERE document_id = :document_id"
    parameters: dict[str, Any] = {"document_id": payload.source_document_id}

    # Without a named page the whole document is the grounding, which is the
    # honest reading: the item did not say which page it came from.
    if payload.source_page is not None:
        statement += " AND page_number = :page_number"
        parameters["page_number"] = payload.source_page

    statement += " ORDER BY page_number"

    with engine.connect() as connection:
        rows = connection.execute(text(statement), parameters).all()

    return [
        (int(row.page_number), _excerpt(str(row.text)))
        for row in rows
        if str(row.text or "").strip()
    ]


def _build_messages(
    payload: VerifyQuestionRequest,
    source: list[tuple[int, str]],
) -> list[dict[str, str]]:
    letters = ["A", "B", "C", "D"]
    choices = "\n".join(
        f"{letters[index]}. {choice}" for index, choice in enumerate(payload.options)
    )

    lines = [
        f"Question: {payload.body.strip()}",
        f"Choices:\n{choices}",
        f"Stored answer key: {letters[payload.correct_index]}",
    ]

    if payload.explanation:
        lines.append(f"Author's explanation: {payload.explanation.strip()}")

    if source:
        excerpts = "\n\n".join(f"[page {number}]\n{body}" for number, body in source)
        lines.append(
            "Source material this item is supposed to come from. Judge relevance "
            "and unsupported claims ONLY against it:\n" + excerpts
        )
    else:
        lines.append(
            "No source page is available for this item, so leave "
            "explanation_accurate, relevant_to_source and unsupported_info null "
            "and cite no pages."
        )

    return [
        {"role": "system", "content": _SYSTEM_PROMPT},
        {"role": "user", "content": "\n\n".join(lines)},
    ]


def _call_llm(
    messages: list[dict[str, str]],
    settings: Any,
) -> tuple[dict[str, Any], dict[str, Any]]:
    """The review call, with the provider's failures restated as our own.

    A verification is a judgement, not a draft, so it is asked for at a low
    temperature: the same item should come back with the same verdict.
    """
    try:
        return chat_json(messages, settings, temperature=0.1)
    except LLMError as exc:
        raise VerificationError(str(exc), status_code=exc.status_code) from exc


def _parse_verdict(content: dict[str, Any]) -> _ModelVerdict:
    try:
        return _ModelVerdict.model_validate(content)
    except ValidationError as exc:
        raise VerificationError(
            "The LLM provider returned an unusable verdict.", status_code=502
        ) from exc


def _score(verdict: _ModelVerdict, duplicates: list[DuplicateMatch]) -> int:
    """Turn the findings into one number between 0 and 100.

    Arithmetic, not an opinion: the same findings always produce the same score,
    and the reviewer can read exactly which check cost what. Only a *failed*
    check is charged — `null` means the question was never assessed on that
    axis, which is not a defect in the item.
    """
    score = 100

    for field, (penalty, failing_value) in _PENALTIES.items():
        if getattr(verdict, field) is failing_value:
            score -= penalty

    if duplicates:
        score -= _DUPLICATE_PENALTY

    return max(0, min(100, score))


def _cited(pages: list[int], source: list[tuple[int, str]]) -> list[CitedPage]:
    """The pages behind the verdict, restricted to the ones actually shown.

    A page number the model invented is dropped: a citation the reviewer cannot
    open is worse than no citation. When the model names none but was shown
    material, the material itself is cited — the verdict rests on it either way.
    """
    available = {number: body for number, body in source}

    numbers = sorted({page for page in pages if page in available}) or sorted(available)[
        :_FALLBACK_CITED
    ]

    return [CitedPage(page_number=number, excerpt=available[number]) for number in numbers]


def _find_duplicates(
    payload: VerifyQuestionRequest,
    settings: Any,
) -> tuple[list[DuplicateMatch], str | None]:
    """Store this item's vector, then look for the closest ones already stored.

    Returns the matches and, when the vector store could not be reached, a note
    for the review to carry. Duplicate detection failing must not fail the
    review: the other checks still stand, and a silent `[]` would claim the bank
    was searched when it was not.
    """
    try:
        vectors, _ = embed_vectors([_item_text(payload.body, payload.options)], settings)

        _store_embeddings([(payload.question_id, vectors[0])], settings)

        return _nearest(
            vectors[0],
            payload.question_id,
            settings.duplicate_similarity_threshold,
            settings.duplicate_top_k,
        ), None
    except (LLMError, SQLAlchemyError):
        return [], "Duplicate detection was unavailable for this check."


def _store_embeddings(rows: list[tuple[int, list[float]]], settings: Any) -> None:
    """Upsert vectors keyed on the question id, so a re-check refreshes them."""
    statement = text(
        "INSERT INTO question_embeddings (question_id, model, embedding, created_at, updated_at) "
        "VALUES (:question_id, :model, CAST(:embedding AS vector), NOW(), NOW()) "
        "ON CONFLICT (question_id) DO UPDATE SET "
        "embedding = EXCLUDED.embedding, model = EXCLUDED.model, updated_at = NOW()"
    )

    with engine.begin() as connection:
        for question_id, vector in rows:
            connection.execute(
                statement,
                {
                    "question_id": question_id,
                    "model": settings.embedding_model,
                    "embedding": _vector_literal(vector),
                },
            )


def _nearest(
    vector: list[float],
    question_id: int,
    threshold: float,
    limit: int,
) -> list[DuplicateMatch]:
    """The stored questions closest to this vector, above the similarity floor."""
    literal = _vector_literal(vector)

    statement = text(
        "SELECT e.question_id, q.body, 1 - (e.embedding <=> CAST(:embedding AS vector)) AS similarity "
        "FROM question_embeddings e "
        "JOIN questions q ON q.id = e.question_id "
        "WHERE e.question_id <> :question_id "
        "ORDER BY e.embedding <=> CAST(:embedding AS vector) "
        "LIMIT :limit"
    )

    with engine.connect() as connection:
        rows = connection.execute(
            statement,
            {"embedding": literal, "question_id": question_id, "limit": limit},
        ).all()

    return [
        DuplicateMatch(
            question_id=int(row.question_id),
            similarity=round(float(row.similarity), 4),
            body=_excerpt(str(row.body), limit=200),
        )
        for row in rows
        if float(row.similarity) >= threshold
    ]


def _item_text(body: str, options: list[str]) -> str:
    """What gets embedded for duplicate detection: the stem and its choices.

    Comparing whole items rather than stems alone is what catches a question
    that was reworded but reuses the same four options.
    """
    return "\n".join([body.strip(), *[option.strip() for option in options]]).strip()


def _vector_literal(vector: list[float]) -> str:
    """Render a vector as pgvector's text form.

    `register_vector` is deliberately not wired to the engine, so psycopg is not
    adapting lists into `vector` for us; the column cast does the work instead.
    """
    return "[" + ",".join(f"{value:.8f}" for value in vector) + "]"


def _excerpt(text_value: str, limit: int = _SOURCE_CHAR_LIMIT) -> str:
    """Trim a page to what is worth sending or showing, on a word boundary."""
    collapsed = " ".join(text_value.split())

    if len(collapsed) <= limit:
        return collapsed

    return collapsed[:limit].rsplit(" ", 1)[0] + "…"
