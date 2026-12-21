-- Runs once, the first time the container starts against an empty pgdata volume.
-- pgvector backs the AI service's embedding similarity search.
CREATE EXTENSION IF NOT EXISTS vector;
