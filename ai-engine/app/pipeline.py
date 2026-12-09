"""Alur lengkap: cek kecukupan data → backtest → pilih model → prakiraan.

Backtest memakai *rolling-origin evaluation* (expanding window): data dipotong di
beberapa titik waktu; model dilatih hanya dengan data sebelum titik potong dan diuji
pada `horizon` hari sesudahnya. Data acak (shuffle) tidak pernah dipakai karena akan
membocorkan informasi masa depan ke data latih.
"""

from __future__ import annotations

from dataclasses import dataclass, field

import numpy as np
import pandas as pd

from .models import candidates

# Ambang kecukupan data (hari berturut-turut sejak penjualan pertama).
MIN_DAYS_ANY = 28  # di bawah ini tidak ada prakiraan sama sekali
MIN_DAYS_ML = 84  # di bawah ini hanya baseline (ML butuh lag 28+ hari dan beberapa fold)
MAX_FOLDS = 5
MIN_RESIDUALS_FOR_INTERVAL = 30
INTERVAL_LEVEL = 0.8


@dataclass
class ForecastResult:
    status: str  # ok | limited | insufficient
    message: str
    n_days: int
    chosen_model: str | None = None
    model_kind: str | None = None
    forecast: list[dict] = field(default_factory=list)
    metrics: dict = field(default_factory=dict)  # per model: mae, rmse, wape, bias
    folds: int = 0
    skill_vs_seasonal_naive: float | None = None
    interval: dict | None = None
    notes: list[str] = field(default_factory=list)


def metrics(actual: np.ndarray, pred: np.ndarray) -> dict:
    err = pred - actual
    total = float(np.abs(actual).sum())
    return {
        "mae": float(np.mean(np.abs(err))),
        "rmse": float(np.sqrt(np.mean(err**2))),
        # WAPE dipakai sebagai metrik utama karena tetap terdefinisi saat ada hari bernilai 0
        # (MAPE akan membagi dengan nol).
        "wape": float(np.abs(err).sum() / total) if total > 0 else None,
        "bias": float(np.mean(err)),
    }


def prepare(points: list[dict]) -> pd.Series:
    """Ubah daftar {date, value} menjadi deret harian lengkap; hari kosong = 0."""
    frame = pd.DataFrame(points)
    frame["date"] = pd.to_datetime(frame["date"])
    series = frame.groupby("date")["value"].sum().astype(float).sort_index()
    full = pd.date_range(series.index.min(), series.index.max(), freq="D")
    return series.reindex(full, fill_value=0.0)


def fold_origins(n: int, horizon: int, min_train: int) -> list[int]:
    """Indeks titik potong untuk backtest, dari yang paling akhir mundur."""
    origins = []
    origin = n - horizon
    while origin >= min_train and len(origins) < MAX_FOLDS:
        origins.append(origin)
        origin -= horizon
    return sorted(origins)


def run(points: list[dict], horizon: int, holidays: list[str], promo_days: list[str]) -> ForecastResult:
    if not points:
        return ForecastResult("insufficient", "Belum ada data penjualan.", 0)
    series = prepare(points)
    n = len(series)
    calendar = {
        "holidays": {pd.Timestamp(d) for d in holidays},
        "promo_days": {pd.Timestamp(d) for d in promo_days},
    }

    if n < MIN_DAYS_ANY:
        return ForecastResult("insufficient", f"Data baru {n} hari; prakiraan membutuhkan minimal {MIN_DAYS_ANY} hari.", n)

    include_ml = n >= MIN_DAYS_ML
    status = "ok" if include_ml else "limited"
    min_train = 56 if include_ml else 21
    origins = fold_origins(n, horizon, min_train)
    if not origins:
        return ForecastResult("insufficient", "Data belum cukup untuk menguji model secara jujur (backtest).", n)

    models = candidates(include_ml)
    scores: dict[str, dict] = {}
    residuals: dict[str, list[list[float]]] = {}
    notes: list[str] = []
    for model in models:
        actual_all, pred_all, per_fold = [], [], []
        try:
            for origin in origins:
                history = series.iloc[:origin]
                test = series.iloc[origin : origin + horizon]
                pred = model.fit_predict(history, test.index, calendar)
                actual_all.append(test.values)
                pred_all.append(pred)
                per_fold.append(list(test.values - pred))
        except ValueError as exc:
            notes.append(f"{model.name} dilewati: {exc}")
            continue
        scores[model.name] = metrics(np.concatenate(actual_all), np.concatenate(pred_all)) | {"kind": model.kind}
        residuals[model.name] = per_fold

    valid = {k: v for k, v in scores.items() if v["wape"] is not None}
    if not valid:
        message = "Seluruh nilai pada periode uji bernilai nol; model tidak dapat dinilai."
        return ForecastResult("insufficient", message, n, metrics=scores)

    chosen = min(valid, key=lambda k: (valid[k]["wape"], valid[k]["mae"]))
    chosen_model = next(m for m in models if m.name == chosen)
    if include_ml and chosen_model.kind == "baseline":
        notes.append("Model machine learning tidak mengalahkan baseline pada backtest, sehingga baseline yang dipakai.")
    if not include_ml:
        notes.append(f"Data {n} hari: hanya baseline yang diuji. Model ML dipakai setelah data mencapai {MIN_DAYS_ML} hari.")

    future_index = pd.date_range(series.index[-1] + pd.Timedelta(days=1), periods=horizon, freq="D")
    yhat = np.clip(chosen_model.fit_predict(series, future_index, calendar), 0, None)

    interval = empirical_interval(residuals[chosen])
    forecast = []
    for i, day in enumerate(future_index):
        row = {"date": day.strftime("%Y-%m-%d"), "yhat": round(float(yhat[i]), 4)}
        if interval:
            row["lower"] = round(max(0.0, float(yhat[i]) + interval["low_offset"]), 4)
            row["upper"] = round(max(0.0, float(yhat[i]) + interval["high_offset"]), 4)
        forecast.append(row)

    skill = None
    snaive = valid.get("seasonal_naive_7")
    if snaive and snaive["wape"]:
        skill = round(1 - valid[chosen]["wape"] / snaive["wape"], 4)

    return ForecastResult(
        status=status,
        message="Prakiraan dibuat dari model yang galat backtest-nya paling kecil.",
        n_days=n,
        chosen_model=chosen,
        model_kind=chosen_model.kind,
        forecast=forecast,
        metrics=scores,
        folds=len(origins),
        skill_vs_seasonal_naive=skill,
        interval=interval and {k: v for k, v in interval.items() if not k.endswith("_offset")},
        notes=notes,
    )


def empirical_interval(per_fold: list[list[float]]) -> dict | None:
    """Interval prakiraan dari sebaran galat backtest (bukan asumsi distribusi normal).

    Kuantil galat dihitung dari fold-fold awal, lalu cakupannya (coverage) diukur
    pada fold terakhir yang tidak ikut menghitung kuantil. Jika galat terlalu
    sedikit, interval tidak diberikan sama sekali daripada memberi angka palsu.
    """
    flat = [r for fold in per_fold for r in fold]
    if len(per_fold) < 3 or len(flat) < MIN_RESIDUALS_FOR_INTERVAL:
        return None
    alpha = (1 - INTERVAL_LEVEL) / 2
    calib = np.array([r for fold in per_fold[:-1] for r in fold])
    holdout = np.array(per_fold[-1])
    lo_c, hi_c = np.quantile(calib, [alpha, 1 - alpha])
    coverage = float(np.mean((holdout >= lo_c) & (holdout <= hi_c)))
    low, high = np.quantile(np.array(flat), [alpha, 1 - alpha])
    return {
        "level": INTERVAL_LEVEL,
        "low_offset": float(low),
        "high_offset": float(high),
        "n_residuals": len(flat),
        "holdout_coverage": round(coverage, 4),
        "holdout_size": int(len(holdout)),
    }
