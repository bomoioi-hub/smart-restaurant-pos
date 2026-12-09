"""Pengaturan dari environment variable atau file ai-engine/.env (tidak pernah di-commit)."""

from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path

ENV_FILE = Path(__file__).resolve().parent.parent / ".env"


@dataclass(frozen=True)
class Settings:
    api_key: str


def _read_env_file(path: Path) -> dict[str, str]:
    """Pembaca .env sederhana (KEY=VALUE per baris) agar tidak perlu paket tambahan."""
    values: dict[str, str] = {}
    if path.is_file():
        for line in path.read_text(encoding="utf-8").splitlines():
            line = line.strip()
            if line and not line.startswith("#") and "=" in line:
                key, _, value = line.partition("=")
                values[key.strip()] = value.strip().strip('"').strip("'")
    return values


def load_settings() -> Settings:
    key = os.environ.get("AI_ENGINE_API_KEY") or _read_env_file(ENV_FILE).get("AI_ENGINE_API_KEY", "")
    if len(key) < 24:
        raise RuntimeError("AI_ENGINE_API_KEY wajib diisi (minimal 24 karakter) sebelum layanan dijalankan.")
    return Settings(api_key=key)
