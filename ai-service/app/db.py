from typing import Any

from pgvector.psycopg import register_vector as _register_vector
from sqlalchemy import create_engine
from sqlalchemy.orm import sessionmaker

from app.core.config import get_settings

settings = get_settings()

# SQLAlchemy 2.x engine + sessionmaker. No tables are created here; the
# Laravel backend owns the primary schema.
engine = create_engine(settings.database_url, pool_pre_ping=True, future=True)
SessionLocal = sessionmaker(bind=engine, autoflush=False, autocommit=False, future=True)


def register_vector(dbapi_connection: Any) -> None:
    """Register the pgvector types on a raw psycopg (DBAPI) connection.

    Call this on a live connection after the `vector` extension exists in the
    database. Intentionally not wired to the engine's connect event so that a
    missing extension does not break unrelated health checks.
    """
    _register_vector(dbapi_connection)
