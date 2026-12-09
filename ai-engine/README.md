# ai-engine

Layanan prakiraan lokal SMART RESTAURANT POS (FastAPI). Penjelasan metode, batasan, dan rujukan ada di [../docs/AI.md](../docs/AI.md); panduan pemasangan di Windows ada di [../docs/INSTALLATION.md](../docs/INSTALLATION.md) bagian 7d.

```bash
python -m venv .venv && .venv/bin/pip install -r requirements.txt -r requirements-dev.txt
python make_key.py            # membuat .env berisi AI_ENGINE_API_KEY (jangan di-commit)
.venv/bin/python run.py       # mendengarkan 127.0.0.1:8001
.venv/bin/ruff check . && .venv/bin/pytest -q
```
