"""Layanan AI lokal SMART RESTAURANT POS.

Layanan ini hanya menerima angka agregat harian (bukan data pelanggan), tidak
menyimpan data apa pun ke disk, dan hanya mendengarkan 127.0.0.1 secara bawaan.
POS tetap berjalan normal meskipun layanan ini mati.
"""

from __future__ import annotations

import hmac
from datetime import date
from functools import lru_cache
from typing import Annotated

from fastapi import Depends, FastAPI, Header, HTTPException
from pydantic import BaseModel, Field, field_validator

from . import __version__
from .config import Settings, load_settings
from .models import XGBOOST_AVAILABLE
from .pipeline import MIN_DAYS_ANY, MIN_DAYS_ML, run


@lru_cache
def settings() -> Settings:
    return load_settings()


def require_key(x_api_key: Annotated[str | None, Header()] = None) -> None:
    expected = settings().api_key
    if not x_api_key or not hmac.compare_digest(x_api_key.encode(), expected.encode()):
        raise HTTPException(status_code=401, detail="API key tidak valid.")


class Point(BaseModel):
    date: date
    value: float = Field(ge=0)


class Series(BaseModel):
    key: str = Field(min_length=1, max_length=64, pattern=r"^[a-z0-9_:\-]+$")
    points: list[Point] = Field(max_length=1200)


class ForecastRequest(BaseModel):
    horizon: int = Field(default=7, ge=1, le=28)
    holidays: list[date] = Field(default_factory=list, max_length=400)
    promo_days: list[date] = Field(default_factory=list, max_length=800)
    series: list[Series] = Field(min_length=1, max_length=60)

    @field_validator("series")
    @classmethod
    def unique_keys(cls, value: list[Series]) -> list[Series]:
        keys = [s.key for s in value]
        if len(keys) != len(set(keys)):
            raise ValueError("key deret harus unik")
        return value


app = FastAPI(title="SMART RESTAURANT POS – AI Engine", version=__version__, docs_url=None, redoc_url=None)


@app.get("/health")
def health() -> dict:
    return {
        "status": "ok",
        "version": __version__,
        "xgboost": XGBOOST_AVAILABLE,
        "min_days": {"any": MIN_DAYS_ANY, "ml": MIN_DAYS_ML},
    }


@app.post("/v1/forecast", dependencies=[Depends(require_key)])
def forecast(req: ForecastRequest) -> dict:
    holidays = [d.isoformat() for d in req.holidays]
    promos = [d.isoformat() for d in req.promo_days]
    results = {}
    for s in req.series:
        points = [{"date": p.date.isoformat(), "value": p.value} for p in s.points]
        results[s.key] = run(points, req.horizon, holidays, promos).__dict__
    return {"engine_version": __version__, "horizon": req.horizon, "results": results}
