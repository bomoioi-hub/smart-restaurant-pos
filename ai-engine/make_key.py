"""Membuat ai-engine/.env berisi kunci API acak (dipanggil oleh scripts/setup-ai.bat).

Kunci lama tidak pernah ditimpa. Kunci yang sama harus disalin ke AI_ENGINE_KEY di .env Laravel.
"""

import secrets
from pathlib import Path

env = Path(__file__).resolve().parent / ".env"
if env.exists():
    print("ai-engine/.env sudah ada; kunci lama tetap dipakai.")
else:
    key = secrets.token_urlsafe(32)
    env.write_text(f"AI_ENGINE_API_KEY={key}\n", encoding="utf-8")
    print("Kunci API baru dibuat di ai-engine/.env")
    print("Salin baris berikut ke file .env Laravel (folder utama), lalu jalankan: php artisan config:clear")
    print(f"    AI_ENGINE_KEY={key}")
