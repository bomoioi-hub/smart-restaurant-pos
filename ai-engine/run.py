"""Menjalankan layanan AI: `python run.py` (mendengarkan 127.0.0.1:8001).

Kunci API diperiksa sebelum server dinyalakan agar layanan tidak pernah berjalan
tanpa pengaman.
"""

import os

import uvicorn

from app.config import load_settings

if __name__ == "__main__":
    load_settings()
    host = os.environ.get("AI_ENGINE_HOST", "127.0.0.1")
    port = int(os.environ.get("AI_ENGINE_PORT", "8001"))
    uvicorn.run("app.main:app", host=host, port=port, workers=1, log_level="info")
