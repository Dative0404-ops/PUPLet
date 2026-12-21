from functools import lru_cache
from typing import Optional

from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    """Application settings loaded from environment / .env file."""

    model_config = SettingsConfigDict(
        env_file=".env",
        env_file_encoding="utf-8",
        extra="ignore",
    )

    database_url: str = (
        "postgresql+psycopg://postgres:postgres@127.0.0.1:5432/let_reviewer"
    )
    openai_api_key: Optional[str] = None
    embedding_model: str = "text-embedding-3-small"
    port: int = 8001
    frontend_url: str = "http://localhost:5173"

    # The LLM that drafts questions. Provider-agnostic on purpose: anything that
    # speaks the OpenAI chat-completions wire format works by pointing
    # `llm_base_url` at it, so the provider is a deployment choice, not a
    # code change.
    llm_provider: str = "openai"
    llm_api_key: Optional[str] = None
    llm_base_url: str = "https://api.openai.com/v1"
    llm_model: str = "gpt-4o-mini"
    llm_timeout: float = 90.0
    # USD per 1,000 tokens, used to price each request for `ai_usage_logs`.
    llm_input_cost_per_1k: float = 0.00015
    llm_output_cost_per_1k: float = 0.0006

    # Duplicate detection. Stored question vectors sit in `question_embeddings`,
    # and a neighbour at or above this cosine similarity is reported as a probable
    # duplicate — the check Laravel surfaces beside the manual verdict.
    duplicate_similarity_threshold: float = 0.9
    duplicate_top_k: int = 5

    # The RAG study assistant. Chunking decides how a page becomes the retrievable
    # passages an answer is grounded on, so the window is wide enough to hold an
    # idea whole while the overlap keeps a sentence split across two chunks from
    # being lost to either. Retrieval decides how many passages reach the model and
    # how weak a match can be before the assistant says the sources hold nothing —
    # a floor low enough to admit a paraphrase, high enough to refuse a guess.
    chunk_chars: int = 1200
    chunk_overlap_chars: int = 200
    chat_retrieval_top_k: int = 6
    chat_retrieval_min_similarity: float = 0.15
    # How many prior turns of the conversation are replayed for context.
    chat_history_turns: int = 8
    # Grounded answers are a reading of supplied passages, not a composition, so
    # they are asked for coolly.
    chat_temperature: float = 0.2

    @property
    def resolved_llm_api_key(self) -> Optional[str]:
        """The key to send, preferring the generation-specific one.

        `openai_api_key` is kept as a fallback so an environment that only ever
        set the OpenAI key keeps working untouched.
        """
        return self.llm_api_key or self.openai_api_key


@lru_cache
def get_settings() -> Settings:
    """Return a cached Settings instance."""
    return Settings()
