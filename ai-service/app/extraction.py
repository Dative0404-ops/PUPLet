"""Per-page text extraction for the PDF pipeline.

Laravel owns the schema and does the writing; this module only turns a PDF's
bytes into the per-page text the backend then stores in `document_pages`. That
split is deliberate — the AI service reads files, it does not own tables.

Two passes per page: the embedded text layer first (fast, exact), and OCR only
when that yields nothing, which is what a scan looks like. `used_ocr` is returned
so a reviewer can tell a machine-read page from a text one.
"""

from __future__ import annotations

import io
from typing import Any

import pymupdf
import pytesseract
from PIL import Image


class ExtractionError(Exception):
    """The uploaded bytes could not be read as a PDF."""


def extract(data: bytes) -> tuple[int, list[dict[str, Any]]]:
    """Return ``(page_count, pages)`` for a PDF.

    Each page is ``{"page_number", "text", "used_ocr"}``. ``text`` is ``None``
    for a page that neither the text layer nor OCR could read — a real page with
    no text, kept so the page numbering stays contiguous.
    """
    if not data:
        raise ExtractionError("The uploaded file was empty.")

    try:
        document = pymupdf.open(stream=data, filetype="pdf")
    except Exception as exc:  # pymupdf raises several types for malformed input
        raise ExtractionError(f"The file could not be opened as a PDF: {exc}") from exc

    try:
        if document.needs_pass:
            raise ExtractionError("The PDF is password protected.")

        pages = [_read_page(page, number) for number, page in enumerate(document, start=1)]

        return document.page_count, pages
    finally:
        document.close()


def _read_page(page: pymupdf.Page, page_number: int) -> dict[str, Any]:
    """Read one page, falling back to OCR when it has no text layer."""
    text = page.get_text("text").strip()

    if text:
        return {"page_number": page_number, "text": text, "used_ocr": False}

    return {"page_number": page_number, "text": _ocr(page) or None, "used_ocr": True}


def _ocr(page: pymupdf.Page) -> str:
    """Rasterise the page and read it with Tesseract.

    A page with no text layer is a scan, so it has to be drawn to pixels before
    OCR can see it. 300 dpi is the usual point where text recognition stops
    improving; higher only costs time.
    """
    pixmap = page.get_pixmap(dpi=300)
    image = Image.open(io.BytesIO(pixmap.tobytes("png")))

    return pytesseract.image_to_string(image).strip()
