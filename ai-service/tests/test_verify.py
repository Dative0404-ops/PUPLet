"""The question-verification endpoint.

As with `/generate-questions`, the provider call, the grounding read and the
vector search are all patched out: these tests are about the contract — what the
verdict is grounded on, how the checks become a score, and which failures answer
502 — not about a live provider or a live pgvector table.
"""

from typing import Any

import pytest
from fastapi.testclient import TestClient

from app import verification
from app.main import app
from app.verification import DuplicateMatch, VerificationError

client = TestClient(app)


def _payload(**overrides: Any) -> dict[str, Any]:
    body: dict[str, Any] = {
        "question_id": 41,
        "body": "What is photosynthesis?",
        "options": ["Alpha", "Beta", "Gamma", "Delta"],
        "correct_index": 1,
        "explanation": "It converts light into chemical energy.",
        "subject_id": 2,
        "source_document_id": 7,
        "source_page": 3,
    }
    body.update(overrides)
    return body


def _verdict(**overrides: Any) -> dict[str, Any]:
    item: dict[str, Any] = {
        "answer_correct": True,
        "explanation_accurate": True,
        "relevant_to_source": True,
        "ambiguous": False,
        "unsupported_info": False,
        "recommended_index": 1,
        "cited_pages": [3],
        "issues": [],
        "confidence": 0.9,
    }
    item.update(overrides)
    return item


def _ground(
    monkeypatch: pytest.MonkeyPatch,
    llm,
    *,
    source: list[tuple[int, str]] | None = None,
    duplicates: list[DuplicateMatch] | None = None,
) -> None:
    monkeypatch.setattr(
        verification,
        "_load_source",
        lambda payload: ([(3, "Photosynthesis turns light into sugar.")] if source is None else source),
    )
    monkeypatch.setattr(verification, "_call_llm", llm)
    monkeypatch.setattr(
        verification,
        "_find_duplicates",
        lambda payload, settings: (duplicates or [], None),
    )


def test_a_clean_item_scores_full_marks(monkeypatch):
    def llm(messages, settings):
        return (_verdict(), {"prompt_tokens": 900, "completion_tokens": 120, "total_tokens": 1020})

    _ground(monkeypatch, llm)

    response = client.post("/verify-question", json=_payload())

    assert response.status_code == 200

    body = response.json()

    assert body["question_id"] == 41
    assert body["checks"]["answer_correct"] is True
    assert body["quality_score"] == 100
    assert body["confidence"] == 0.9
    assert body["source_available"] is True
    assert body["usage"]["total_tokens"] == 1020
    assert body["usage"]["cost_usd"] > 0
    assert body["model"] == "gpt-4o-mini"


def test_the_review_is_grounded_in_the_source_page(monkeypatch):
    captured: dict[str, Any] = {}

    def llm(messages, settings):
        captured["messages"] = messages
        return (_verdict(), {})

    _ground(monkeypatch, llm)

    client.post("/verify-question", json=_payload())

    system_turn = captured["messages"][0]["content"]
    user_turn = captured["messages"][1]["content"]

    assert "Photosynthesis turns light into sugar." in user_turn
    assert "[page 3]" in user_turn
    assert "Stored answer key: B" in user_turn
    assert "quality reviewer" in system_turn


def test_each_failed_check_costs_part_of_the_score(monkeypatch):
    def llm(messages, settings):
        return (
            _verdict(
                answer_correct=False,
                explanation_accurate=False,
                unsupported_info=True,
            ),
            {},
        )

    _ground(monkeypatch, llm)

    body = client.post("/verify-question", json=_payload()).json()

    # 100 − 35 − 20 − 15
    assert body["quality_score"] == 30
    assert body["checks"]["relevant_to_source"] is True


def test_a_probable_duplicate_costs_the_score_and_is_reported(monkeypatch):
    def llm(messages, settings):
        return (_verdict(), {})

    _ground(
        monkeypatch,
        llm,
        duplicates=[
            DuplicateMatch(question_id=12, similarity=0.97, body="What is photosynthesis?")
        ],
    )

    body = client.post("/verify-question", json=_payload()).json()

    assert body["quality_score"] == 85
    assert body["duplicates"][0]["question_id"] == 12
    assert body["duplicates"][0]["similarity"] == 0.97


def test_an_item_without_a_source_leaves_the_grounded_checks_unassessed(monkeypatch):
    def llm(messages, settings):
        return (
            _verdict(
                explanation_accurate=None,
                relevant_to_source=None,
                unsupported_info=None,
                cited_pages=[],
            ),
            {},
        )

    _ground(monkeypatch, llm, source=[])

    body = client.post("/verify-question", json=_payload()).json()

    assert body["source_available"] is False
    assert body["checks"]["relevant_to_source"] is None
    assert body["checks"]["answer_correct"] is True
    # Not assessed is not a defect, so nothing is deducted for it.
    assert body["quality_score"] == 100
    assert body["cited_pages"] == []


def test_the_cited_pages_come_from_the_material_that_was_shown(monkeypatch):
    def llm(messages, settings):
        # Page 9 was never sent: a citation the reviewer cannot open is dropped.
        return (_verdict(cited_pages=[9, 3]), {})

    _ground(monkeypatch, llm)

    body = client.post("/verify-question", json=_payload()).json()

    cited = body["cited_pages"]

    assert len(cited) == 1
    assert cited[0]["page_number"] == 3
    assert "Photosynthesis" in cited[0]["excerpt"]


def test_a_provider_failure_answers_bad_gateway(monkeypatch):
    def llm(messages, settings):
        raise VerificationError("The LLM provider answered 500.", status_code=502)

    _ground(monkeypatch, llm)

    assert client.post("/verify-question", json=_payload()).status_code == 502


def test_an_unusable_verdict_answers_bad_gateway(monkeypatch):
    def llm(messages, settings):
        # No answer_correct: there is no verdict here to record.
        return ({"ambiguous": False}, {})

    _ground(monkeypatch, llm)

    assert client.post("/verify-question", json=_payload()).status_code == 502


def test_an_item_with_the_wrong_number_of_choices_is_refused():
    response = client.post("/verify-question", json=_payload(options=["only", "three"]))

    assert response.status_code == 422


def test_embedding_a_batch_reports_what_it_stored(monkeypatch):
    stored: dict[str, Any] = {}

    def embed(texts, settings):
        return ([[0.1, 0.2, 0.3] for _ in texts], {"prompt_tokens": 40, "total_tokens": 40})

    def store(rows, settings):
        stored["rows"] = rows

    monkeypatch.setattr(verification, "embed_vectors", embed)
    monkeypatch.setattr(verification, "_store_embeddings", store)

    response = client.post(
        "/embed-questions",
        json={
            "questions": [
                {"question_id": 1, "body": "One?", "options": ["a", "b", "c", "d"]},
                {"question_id": 2, "body": "Two?", "options": ["a", "b", "c", "d"]},
            ]
        },
    )

    assert response.status_code == 200
    assert response.json()["embedded"] == 2
    assert [row[0] for row in stored["rows"]] == [1, 2]


def test_a_broken_vector_store_does_not_sink_the_review(monkeypatch):
    def llm(messages, settings):
        return (_verdict(), {})

    monkeypatch.setattr(
        verification,
        "_load_source",
        lambda payload: [(3, "Photosynthesis turns light into sugar.")],
    )
    monkeypatch.setattr(verification, "_call_llm", llm)
    monkeypatch.setattr(
        verification,
        "_find_duplicates",
        lambda payload, settings: ([], "Duplicate detection was unavailable for this check."),
    )

    body = client.post("/verify-question", json=_payload()).json()

    assert body["duplicates"] == []
    assert any("Duplicate detection was unavailable" in issue for issue in body["issues"])
