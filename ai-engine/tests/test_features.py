import numpy as np
import pandas as pd

from app.features import build_features, min_lag


def test_min_lag_is_multiple_of_seven_and_covers_horizon():
    for h in range(1, 29):
        lag = min_lag(h)
        assert lag >= h and lag % 7 == 0


def test_features_do_not_use_values_closer_than_lag():
    """Mengubah nilai dalam L-1 hari terakhir tidak boleh mengubah fitur hari ini (tanpa kebocoran)."""
    idx = pd.date_range("2026-01-01", periods=120, freq="D")
    rng = np.random.default_rng(1)
    base = pd.Series(rng.uniform(100, 200, len(idx)), index=idx)
    horizon = 7
    lag = min_lag(horizon)
    target_day = idx[100]

    altered = base.copy()
    altered.loc[idx[100 - lag + 1] : idx[100]] = 999_999.0  # ubah nilai yang "belum boleh diketahui"

    f1 = build_features(base, horizon, set(), set()).loc[target_day]
    f2 = build_features(altered, horizon, set(), set()).loc[target_day]
    pd.testing.assert_series_equal(f1, f2)


def test_future_rows_have_complete_lag_features():
    idx = pd.date_range("2026-01-01", periods=100, freq="D")
    future = pd.date_range(idx[-1] + pd.Timedelta(days=1), periods=7, freq="D")
    series = pd.Series(np.arange(100, dtype=float), index=idx).reindex(idx.append(future))
    frame = build_features(series, 7, set(), set())
    assert not frame.loc[future].isna().any().any()


def test_calendar_flags():
    idx = pd.date_range("2026-12-24", periods=3, freq="D")
    frame = build_features(pd.Series([1.0, 2.0, 3.0], index=idx), 1, {pd.Timestamp("2026-12-25")}, {pd.Timestamp("2026-12-26")})
    assert frame["is_holiday"].tolist() == [0, 1, 0]
    assert frame["is_promo"].tolist() == [0, 0, 1]
