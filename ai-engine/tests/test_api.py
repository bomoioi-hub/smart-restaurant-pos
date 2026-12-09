from fastapi.testclient import TestClient

from app.main import app
from tests.conftest import TEST_KEY, weekly_series

client = TestClient(app)


def payload(**extra):
    return {"horizon": 7, "series": [{"key": "revenue", "points": weekly_series(120)}], **extra}


def test_health_is_public_and_minimal():
    res = client.get("/health")
    assert res.status_code == 200
    assert set(res.json()) == {"status", "version", "xgboost", "min_days"}


def test_forecast_requires_valid_api_key():
    assert client.post("/v1/forecast", json=payload()).status_code == 401
    assert client.post("/v1/forecast", json=payload(), headers={"X-API-Key": "salah"}).status_code == 401


def test_forecast_batch():
    body = payload()
    body["series"].append({"key": "product:12", "points": weekly_series(40, seed=3)})
    res = client.post("/v1/forecast", json=body, headers={"X-API-Key": TEST_KEY})
    assert res.status_code == 200
    data = res.json()
    assert data["results"]["revenue"]["status"] == "ok"
    assert data["results"]["product:12"]["status"] == "limited"
    assert len(data["results"]["revenue"]["forecast"]) == 7


def test_validation_rejects_bad_input():
    headers = {"X-API-Key": TEST_KEY}
    assert client.post("/v1/forecast", json=payload(horizon=60), headers=headers).status_code == 422
    bad = payload()
    bad["series"][0]["points"][0]["value"] = -5
    assert client.post("/v1/forecast", json=bad, headers=headers).status_code == 422
    dup = payload()
    dup["series"].append(dup["series"][0])
    assert client.post("/v1/forecast", json=dup, headers=headers).status_code == 422


def test_docs_are_disabled():
    assert client.get("/docs").status_code == 404
