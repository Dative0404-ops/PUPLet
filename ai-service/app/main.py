from fastapi import FastAPI, File, HTTPException, UploadFile
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse
from sqlalchemy import text

from app.core.config import get_settings
from app.db import engine
from app.extraction import ExtractionError, extract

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
