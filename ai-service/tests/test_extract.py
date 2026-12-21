import pymupdf
import pytest
from fastapi.testclient import TestClient

from app.extraction import ExtractionError, extract
from app.main import app

client = TestClient(app)


def _pdf_bytes(pages: list[str | None]) -> bytes:
    """Build a PDF with one page per entry; ``None`` leaves the page blank.

    A blank page has no text layer, which is exactly what a scanned page looks
    like to the extractor and therefore triggers the OCR path.
    """
    document = pymupdf.open()

    for text in pages:
        page = document.new_page()

        if text is not None:
            page.insert_text((72, 72), text)

    data = document.tobytes()
    document.close()

    return data


def test_extract_reads_the_text_layer_of_every_page():
    response = client.post(
        "/extract",
        files={"file": ("sample.pdf", _pdf_bytes(["First page body.", "Second page body."]), "application/pdf")},
    )

    assert response.status_code == 200

    body = response.json()

    assert body["page_count"] == 2
    assert [page["page_number"] for page in body["pages"]] == [1, 2]
    assert body["pages"][0]["text"] == "First page body."
    assert body["pages"][0]["used_ocr"] is False


def test_a_page_with_no_text_layer_falls_back_to_ocr(monkeypatch):
    # Patching the OCR call keeps the test independent of a system Tesseract
    # install; the rasterise-then-read path still runs.
    monkeypatch.setattr("app.extraction.pytesseract.image_to_string", lambda image: "OCR TEXT")

    response = client.post(
        "/extract",
        files={"file": ("scan.pdf", _pdf_bytes([None, "Typed page."]), "application/pdf")},
    )

    assert response.status_code == 200

    pages = response.json()["pages"]

    assert pages[0]["text"] == "OCR TEXT"
    assert pages[0]["used_ocr"] is True
    assert pages[1]["text"] == "Typed page."
    assert pages[1]["used_ocr"] is False


def test_an_unreadable_page_is_kept_with_no_text(monkeypatch):
    monkeypatch.setattr("app.extraction.pytesseract.image_to_string", lambda image: "   ")

    page_count, pages = extract(_pdf_bytes([None]))

    assert page_count == 1
    assert pages[0]["text"] is None
    assert pages[0]["used_ocr"] is True


def test_a_file_that_is_not_a_pdf_is_rejected():
    response = client.post("/extract", files={"file": ("notes.txt", b"not a pdf at all", "application/pdf")})

    assert response.status_code == 422
    assert "PDF" in response.json()["detail"]


def test_the_endpoint_requires_a_file():
    assert client.post("/extract").status_code == 422


def test_extract_rejects_empty_input():
    with pytest.raises(ExtractionError):
        extract(b"")
