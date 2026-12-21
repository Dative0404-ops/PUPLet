"""The question-generation endpoint.

The LLM call and the grounding query are both patched out: these tests are about
the contract — what the prompt is grounded on, what a valid reply looks like, and
which failures answer 422 versus 502 — not about a live provider.
"""

from typing import Any

import pytest
from fastapi.testclient import TestClient

from app import generation
from app.generation import GenerationError
from app.main import app

client = TestClient(app)


def _payload(**overrides: Any) -> dict[str, Any]:
    body: dict[str, Any] = {
        "document_id": 7,
        "page_from": 1,
        "page_to": 3,
        "subject_id": 2,
        "topic_id": None,
        "count": 1,
        "difficulty": "medium",
        "question_type": "standard",
        "bloom_level": "apply",
    }
    body.update(overrides)
    return body


def _question(**overrides: Any) -> dict[str, Any]:
    item: dict[str, Any] = {
        "body": "What is photosynthesis?",
        "options": ["Option A", "Option B", "Option C", "Option D"],
        "correct_index": 1,
        "explanation": "It converts light into chemical energy.",
        "difficulty": "medium",
        "bloom_level": "apply",
        "source_page": 2,
    }
    item.update(overrides)
    return item


def _ground(monkeypatch: pytest.MonkeyPatch, llm) -> None:
    monkeypatch.setattr(
        generation, "_load_pages", lambda payload: [(1, "Text about photosynthesis.")]
    )
    monkeypatch.setattr(generation, "_load_taxonomy", lambda payload: ("Science", None))
    monkeypatch.setattr(generation, "_call_llm", llm)


def test_generate_returns_validated_questions_with_usage(monkeypatch):
    def llm(messages, settings):
        return (
            {"questions": [_question()]},
            {"prompt_tokens": 100, "completion_tokens": 50, "total_tokens": 150},
        )

    _ground(monkeypatch, llm)

    response = client.post("/generate-questions", json=_payload())

    assert response.status_code == 200

    body = response.json()

    assert body["questions"][0]["body"] == "What is photosynthesis?"
    assert body["questions"][0]["correct_index"] == 1
    assert body["usage"]["total_tokens"] == 150
    assert body["usage"]["cost_usd"] > 0
    assert body["model"] == "gpt-4o-mini"


def test_the_prompt_is_grounded_in_the_requested_pages(monkeypatch):
    captured: dict[str, Any] = {}

    def llm(messages, settings):
        captured["messages"] = messages
        return ({"questions": [_question()]}, {})

    _ground(monkeypatch, llm)

    client.post("/generate-questions", json=_payload())

    user_turn = captured["messages"][-1]["content"]

    assert "Text about photosynthesis." in user_turn
    assert "[page 1]" in user_turn
    assert "Science" in user_turn


def test_items_that_fail_validation_are_dropped(monkeypatch):
    def llm(messages, settings):
        return (
            {
                "questions": [
                    _question(body="A good item."),
                    # Three choices: not a scorable question.
                    _question(options=["only", "three", "options"]),
                ]
            },
            {},
        )

    _ground(monkeypatch, llm)

    response = client.post("/generate-questions", json=_payload(count=2))

    assert response.status_code == 200

    questions = response.json()["questions"]

    assert len(questions) == 1
    assert questions[0]["body"] == "A good item."


def test_a_reply_with_no_questions_answers_bad_gateway(monkeypatch):
    def llm(messages, settings):
        return ({"questions": []}, {})

    _ground(monkeypatch, llm)

    assert client.post("/generate-questions", json=_payload()).status_code == 502


def test_pages_without_text_are_refused(monkeypatch):
    def no_text(payload):
        raise GenerationError("The selected pages have no extracted text.")

    monkeypatch.setattr(generation, "_load_pages", no_text)
    monkeypatch.setattr(generation, "_load_taxonomy", lambda payload: (None, None))

    assert client.post("/generate-questions", json=_payload()).status_code == 422


def test_a_provider_failure_answers_bad_gateway(monkeypatch):
    def llm(messages, settings):
        raise GenerationError("The LLM provider answered 500.", status_code=502)

    _ground(monkeypatch, llm)

    assert client.post("/generate-questions", json=_payload()).status_code == 502


def test_the_page_range_must_be_ordered():
    response = client.post("/generate-questions", json=_payload(page_from=5, page_to=2))

    assert response.status_code == 422
