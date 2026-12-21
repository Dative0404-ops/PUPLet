from fastapi import FastAPI, File, HTTPException, UploadFile
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse, StreamingResponse
from sqlalchemy import text

from app.core.config import get_settings
from app.db import engine
from app.extraction import ExtractionError, extract
from app.generation import (
    GenerateQuestionsRequest,
    GenerateQuestionsResponse,
    GenerationError,
    generate_questions,
)
from app.llm import LLMError
from app.rag import (
    ChatRequest,
    EmbedDocumentRequest,
    EmbedDocumentResponse,
    RagError,
    embed_document,
    stream_chat,
)
from app.verification import (
    EmbedQuestionsRequest,
    EmbedQuestionsResponse,
    VerificationError,
    VerifyQuestionRequest,
    VerifyQuestionResponse,
    embed_questions,
    verify_question,
)

settings = get_settings()

app = FastAPI(title="PUP LET Reviewer AI Service")

app.add_middleware(
    CORSMiddleware,
    allow_origins=[
        "http://localhost:5173",
        "http://127.0.0.1:5173",
        settings.frontend_url,
    ],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)


@app.get("/health")
def health() -> dict:
    return {"status": "ok", "service": "ai-service"}


@app.get("/health/db")
def health_db():
    try:
        with engine.connect() as conn:
            conn.execute(text("SELECT 1"))
        return {"database": "ok", "detail": "connection successful"}
    except Exception as exc:  # noqa: BLE001 - report errors instead of crashing
        return JSONResponse(
            status_code=503,
            content={"database": "error", "detail": str(exc)},
        )


# Deliberately a sync `def`, not `async def`: OCR is CPU-bound and can run for a
# minute on a scanned PDF, so FastAPI must hand it to its threadpool rather than
# block the event loop while it works.
@app.post("/extract")
def extract_pdf(file: UploadFile = File(...)) -> dict:
    """Turn an uploaded PDF into per-page text.

    Answers ``{"page_count", "pages": [{"page_number", "text", "used_ocr"}]}``.
    Laravel posts each stored document here from a queued job and persists the
    result; a document that cannot be read answers 422 so the backend can record
    a reason instead of a bare failure.
    """
    try:
        page_count, pages = extract(file.file.read())
    except ExtractionError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc

    return {"page_count": page_count, "pages": pages}


# Drafting is I/O-bound — one HTTP call to the provider — so it is a sync `def`
# like `/extract`: FastAPI runs it in its threadpool rather than blocking the
# event loop for the length of a generation.
@app.post("/generate-questions", response_model=GenerateQuestionsResponse)
def generate(payload: GenerateQuestionsRequest) -> GenerateQuestionsResponse:
    """Draft multiple-choice questions grounded in a document's pages.

    Laravel posts the document id, the page range and the taxonomy here from a
    queued job. The grounded text is read from `document_pages` by this service,
    so the request stays small. A reply carries the validated items plus the
    tokens and cost the request spent, which the backend logs.
    """
    try:
        return generate_questions(payload)
    except GenerationError as exc:
        raise HTTPException(status_code=exc.status_code, detail=str(exc)) from exc


# Verification is the same shape of work as drafting — read the source, make one
# provider call — so it is a sync `def` for the same reason.
@app.post("/verify-question", response_model=VerifyQuestionResponse)
def verify(payload: VerifyQuestionRequest) -> VerifyQuestionResponse:
    """Review one question and answer with a structured verdict.

    Laravel posts the item and its provenance from a queued job, files the
    verdict in `question_verifications`, and shows it beside the manual
    Approve/Reject buttons. The service also stores the item's embedding, so a
    later check of a similar question can find it. A reply carries the checks,
    a 0–100 quality score, the confidence, the cited pages and the tokens the
    review cost.
    """
    try:
        return verify_question(payload)
    except (VerificationError, LLMError) as exc:
        raise HTTPException(status_code=exc.status_code, detail=str(exc)) from exc


@app.post("/embed-questions", response_model=EmbedQuestionsResponse)
def embed(payload: EmbedQuestionsRequest) -> EmbedQuestionsResponse:
    """Vectorise a batch of existing questions for duplicate detection.

    Drafting stores an embedding per item as it verifies, so a bank that has
    never been verified has nothing to compare against. The `questions:embed`
    command streams the existing bank here in chunks; the write is an upsert, so
    running it again only refreshes what it already stored.
    """
    try:
        return embed_questions(payload)
    except LLMError as exc:
        raise HTTPException(status_code=exc.status_code, detail=str(exc)) from exc


# Indexing a document is the same shape of work as the question backfill — embed
# a batch of text — so it is a sync `def` too. Laravel calls it from a queued job
# once extraction has filled `document_pages`, and from `documents:embed` to
# backfill a library that predates the study assistant.
@app.post("/embed-document", response_model=EmbedDocumentResponse)
def embed_document_route(payload: EmbedDocumentRequest) -> EmbedDocumentResponse:
    """Chunk a document's pages and store their vectors in `document_chunks`.

    This is what makes the document retrievable: `/chat` reads back only text
    that was indexed here. A document whose pages carry no readable text is
    refused with 422 rather than indexed as empty.
    """
    try:
        return embed_document(payload)
    except RagError as exc:
        raise HTTPException(status_code=exc.status_code, detail=str(exc)) from exc
    except LLMError as exc:
        raise HTTPException(status_code=exc.status_code, detail=str(exc)) from exc


@app.post("/chat")
def chat(payload: ChatRequest) -> StreamingResponse:
    """Answer a study question, streaming the reply as it is written.

    The answer is grounded on passages retrieved from the ready library — the
    whole of it, or the subject the student picked — and travels back as
    `text/event-stream` frames that Laravel proxies to the browser. When
    retrieval finds nothing worth grounding on, the stream carries a
    `no_answer` frame instead of a model reply.
    """
    return StreamingResponse(
        stream_chat(payload),
        media_type="text/event-stream",
        # `no-cache` keeps a proxy from holding the stream; `X-Accel-Buffering`
        # does the same for nginx, which otherwise buffers the whole body.
        headers={
            "Cache-Control": "no-cache",
            "X-Accel-Buffering": "no",
            "Connection": "keep-alive",
        },
    )
