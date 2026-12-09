import numpy as np
import pandas as pd

from app.pipeline import MIN_DAYS_ANY, MIN_DAYS_ML, fold_origins, run
from tests.conftest import weekly_series


def test_insufficient_data_returns_no_forecast():
    result = run(weekly_series(MIN_DAYS_ANY - 1), 7, [], [])
    assert result.status == "insufficient"
    assert result.forecast == []
    assert result.metrics == {}


def test_limited_data_uses_only_baselines():
    result = run(weekly_series(60), 7, [], [])
    assert result.status == "limited"
    assert result.model_kind == "baseline"
    assert set(result.metrics) == {"naive", "seasonal_naive_7", "moving_average_28"}
    assert len(result.forecast) == 7


def test_ml_is_evaluated_and_beats_naive_on_weekly_pattern():
    result = run(weekly_series(200), 7, [], [])
    assert result.status == "ok"
    assert "random_forest" in result.metrics
    assert result.folds == 5
    best = result.metrics[result.chosen_model]["wape"]
    assert best <= result.metrics["naive"]["wape"]
    # Pola mingguan kuat: model terpilih harus lebih baik dari naive harian.
    assert result.metrics["naive"]["wape"] > result.metrics["seasonal_naive_7"]["wape"]
    assert all(row["yhat"] >= 0 for row in result.forecast)


def test_backtest_never_trains_on_test_window():
    origins = fold_origins(200, 7, 56)
    assert origins == sorted(origins)
    assert origins[-1] + 7 == 200
    assert all(b - a == 7 for a, b in zip(origins, origins[1:], strict=False))


def test_interval_is_empirical_and_reports_holdout_coverage():
    result = run(weekly_series(200), 7, [], [])
    interval = result.interval
    assert interval is not None
    assert interval["level"] == 0.8
    assert interval["n_residuals"] == 35
    assert 0.0 <= interval["holdout_coverage"] <= 1.0
    assert all(r["lower"] <= r["yhat"] <= r["upper"] for r in result.forecast)


def test_no_interval_when_too_few_residuals():
    result = run(weekly_series(35), 7, [], [])
    assert result.status == "limited"
    assert result.folds == 2
    assert result.interval is None
    assert all("lower" not in r for r in result.forecast)


def test_missing_days_are_filled_with_zero():
    pts = weekly_series(100)
    del pts[50]
    result = run(pts, 7, [], [])
    assert result.n_days == 100


def test_all_zero_series_cannot_be_scored():
    dates = pd.date_range("2026-01-01", periods=100, freq="D")
    result = run([{"date": d.strftime("%Y-%m-%d"), "value": 0.0} for d in dates], 7, [], [])
    assert result.status == "insufficient"
    assert result.forecast == []


def test_results_are_reproducible():
    a = run(weekly_series(150), 7, [], [])
    b = run(weekly_series(150), 7, [], [])
    assert a.chosen_model == b.chosen_model
    assert np.allclose([r["yhat"] for r in a.forecast], [r["yhat"] for r in b.forecast])


def test_ml_threshold_constant():
    assert MIN_DAYS_ML > MIN_DAYS_ANY
