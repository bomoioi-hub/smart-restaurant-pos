"""Model kandidat: tiga baseline sederhana dan dua model machine learning.

Baseline wajib ada sebagai pembanding. Model ML hanya layak dipakai bila
galatnya pada backtest lebih kecil daripada baseline terbaik; jika tidak,
sistem memakai baseline dan mengatakannya terus terang.
"""

from __future__ import annotations

import math
from typing import Protocol

import numpy as np
import pandas as pd
from sklearn.ensemble import RandomForestRegressor

from .features import build_features, min_lag

try:  # XGBoost bersifat opsional agar layanan tetap jalan bila paket tidak terpasang.
    from xgboost import XGBRegressor

    XGBOOST_AVAILABLE = True
except ImportError:  # pragma: no cover - tergantung lingkungan
    XGBRegressor = None
    XGBOOST_AVAILABLE = False

RANDOM_STATE = 42


class Forecaster(Protocol):
    name: str
    kind: str

    def fit_predict(self, history: pd.Series, future_index: pd.DatetimeIndex, calendar: dict) -> np.ndarray: ...


class Naive:
    """Nilai hari terakhir diulang untuk seluruh horizon."""

    name, kind = "naive", "baseline"

    def fit_predict(self, history, future_index, calendar):
        return np.full(len(future_index), float(history.iloc[-1]))


class SeasonalNaive:
    """Nilai pada hari yang sama di minggu terakhir yang sudah diketahui."""

    name, kind = "seasonal_naive_7", "baseline"

    def fit_predict(self, history, future_index, calendar):
        last = history.index[-1]
        preds = []
        for day in future_index:
            weeks_back = math.ceil((day - last).days / 7)
            preds.append(float(history.get(day - pd.Timedelta(days=7 * weeks_back), np.nan)))
        return np.nan_to_num(np.array(preds), nan=float(history.mean()))


class MovingAverage:
    """Rata-rata 28 hari terakhir."""

    name, kind = "moving_average_28", "baseline"

    def fit_predict(self, history, future_index, calendar):
        return np.full(len(future_index), float(history.iloc[-28:].mean()))


class TreeModel:
    """Model pohon (Random Forest / XGBoost) dengan fitur dari features.py."""

    kind = "ml"

    def __init__(self, name: str, factory):
        self.name = name
        self._factory = factory

    def fit_predict(self, history, future_index, calendar):
        horizon = len(future_index)
        full_index = history.index.append(future_index)
        series = history.reindex(full_index)  # nilai masa depan = NaN, tidak pernah dipakai
        frame = build_features(series, horizon, calendar["holidays"], calendar["promo_days"])
        train = frame.loc[history.index].assign(y=history.values).dropna()
        if len(train) < 28:
            raise ValueError("Data latih terlalu sedikit setelah pembentukan lag.")
        model = self._factory()
        model.fit(train.drop(columns="y"), train["y"])
        future = frame.loc[future_index]
        # Fitur masa depan seharusnya lengkap karena lag >= horizon; isi sisa NaN dengan median latih.
        future = future.fillna(train.drop(columns="y").median())
        return np.clip(model.predict(future), 0, None)


def candidates(include_ml: bool) -> list[Forecaster]:
    models: list[Forecaster] = [Naive(), SeasonalNaive(), MovingAverage()]
    if include_ml:
        models.append(
            TreeModel(
                "random_forest",
                lambda: RandomForestRegressor(
                    n_estimators=300, min_samples_leaf=3, max_features=0.7, random_state=RANDOM_STATE, n_jobs=1
                ),
            )
        )
        if XGBOOST_AVAILABLE:
            models.append(
                TreeModel(
                    "xgboost",
                    lambda: XGBRegressor(
                        n_estimators=300,
                        max_depth=4,
                        learning_rate=0.05,
                        subsample=0.8,
                        colsample_bytree=0.8,
                        min_child_weight=3,
                        random_state=RANDOM_STATE,
                        n_jobs=1,
                        verbosity=0,
                    ),
                )
            )
    return models


__all__ = ["XGBOOST_AVAILABLE", "candidates", "min_lag"]
