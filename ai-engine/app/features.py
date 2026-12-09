"""Pembentukan fitur untuk prakiraan harian tanpa kebocoran data (data leakage).

Strategi yang dipakai adalah *direct forecasting*: satu model memprediksi nilai pada
hari t hanya dari informasi yang sudah diketahui pada hari t - L, dengan
L >= horizon. Karena itu, saat kita memprakirakan sampai `horizon` hari ke depan,
semua fitur sudah tersedia dan tidak ada nilai masa depan yang ikut terpakai.

L dibulatkan ke kelipatan 7 agar lag selalu jatuh pada hari yang sama dalam
seminggu (Senin dibandingkan dengan Senin), karena pola penjualan kafe biasanya
mingguan.
"""

from __future__ import annotations

import math

import numpy as np
import pandas as pd


def min_lag(horizon: int) -> int:
    """Lag terkecil yang aman untuk horizon tertentu (kelipatan 7, minimal 7)."""
    return max(7, math.ceil(horizon / 7) * 7)


def calendar_features(dates: pd.DatetimeIndex, holidays: set[pd.Timestamp], promo_days: set[pd.Timestamp]) -> pd.DataFrame:
    """Fitur kalender yang selalu diketahui di muka (tidak bergantung pada penjualan)."""
    frame = pd.DataFrame(index=dates)
    frame["dow"] = dates.day_of_week
    frame["is_weekend"] = (dates.day_of_week >= 5).astype(int)
    frame["day_of_month"] = dates.day
    frame["month"] = dates.month
    # Hari gajian umum di Indonesia (sekitar akhir/awal bulan) sering memengaruhi belanja.
    frame["is_month_edge"] = ((dates.day >= 25) | (dates.day <= 3)).astype(int)
    frame["is_holiday"] = np.array([d in holidays for d in dates], dtype=int)
    frame["is_promo"] = np.array([d in promo_days for d in dates], dtype=int)
    return frame


def build_features(series: pd.Series, horizon: int, holidays: set[pd.Timestamp], promo_days: set[pd.Timestamp]) -> pd.DataFrame:
    """Gabungkan fitur kalender dengan lag dan rata-rata bergulir yang aman.

    `series` adalah nilai harian berindeks tanggal yang sudah lengkap (hari tanpa
    penjualan bernilai 0). Index boleh memanjang ke masa depan dengan nilai NaN;
    fitur untuk tanggal masa depan tetap bisa dihitung karena hanya memakai nilai
    yang berjarak >= L hari ke belakang.
    """
    lag = min_lag(horizon)
    frame = calendar_features(series.index, holidays, promo_days)
    shifted = series.shift(lag)  # nilai pada t - L: batas informasi yang boleh dipakai
    for extra in (0, 7, 14, 21):
        frame[f"lag_{lag + extra}"] = series.shift(lag + extra)
    frame["roll_mean_7"] = shifted.rolling(7, min_periods=7).mean()
    frame["roll_mean_28"] = shifted.rolling(28, min_periods=28).mean()
    frame["roll_std_28"] = shifted.rolling(28, min_periods=28).std()
    # Rata-rata 4 minggu terakhir untuk hari yang sama dalam seminggu.
    frame["same_dow_mean_4"] = frame[[f"lag_{lag + e}" for e in (0, 7, 14, 21)]].mean(axis=1)
    return frame


def feature_columns(frame: pd.DataFrame) -> list[str]:
    return list(frame.columns)
