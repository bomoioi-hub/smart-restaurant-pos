import secrets

import numpy as np
import pandas as pd
import pytest

# Kunci dibuat acak setiap kali test berjalan agar tidak ada string mirip rahasia di repositori.
TEST_KEY = secrets.token_urlsafe(32)


@pytest.fixture(autouse=True)
def api_key(monkeypatch):
    monkeypatch.setenv("AI_ENGINE_API_KEY", TEST_KEY)
    from app import main

    main.settings.cache_clear()
    yield
    main.settings.cache_clear()


def weekly_series(days: int, seed: int = 7, start: str = "2026-01-01") -> list[dict]:
    """Deret sintetis: pola mingguan kuat + tren kecil + derau, dapat diulang (seed tetap)."""
    rng = np.random.default_rng(seed)
    dates = pd.date_range(start, periods=days, freq="D")
    weekly = np.array([0.8, 0.75, 0.8, 0.9, 1.1, 1.5, 1.4])
    values = 1_000_000 * weekly[dates.day_of_week] * (1 + 0.001 * np.arange(days)) + rng.normal(0, 40_000, days)
    return [{"date": d.strftime("%Y-%m-%d"), "value": float(max(v, 0))} for d, v in zip(dates, values, strict=True)]
