import pytest
from fastapi.testclient import TestClient

from app.main import app
from app.no_show import (
    NoShowFeatures,
    TrainingRow,
    prior_score,
    risk_label,
    score_no_show,
)


@pytest.fixture(scope="module")
def client() -> TestClient:
    with TestClient(app) as test_client:
        yield test_client


def base_features(**overrides) -> NoShowFeatures:
    values: dict = {
        "guest_count": 4,
        "is_large_group": False,
        "lead_days": 3,
        "hour": 19,
        "customer_completed_count": 0,
        "customer_canceled_count": 0,
        "has_down_payment": False,
    }
    values.update(overrides)
    return NoShowFeatures(**values)


def test_risk_label_thresholds() -> None:
    assert risk_label(0.0) == "rendah"
    assert risk_label(0.29) == "rendah"
    assert risk_label(0.30) == "sedang"
    assert risk_label(0.60) == "sedang"
    assert risk_label(0.61) == "tinggi"
    assert risk_label(1.0) == "tinggi"


def test_prior_score_base_and_clamp() -> None:
    assert prior_score(base_features()) == pytest.approx(0.15)
    # Semua penambah risiko: 0.15 + 0.20 + 0.10 + 0.25 = 0.70 (kategori tinggi > 0.60).
    assert prior_score(
        base_features(
            is_large_group=True,
            lead_days=20,
            customer_canceled_count=3,
        )
    ) == pytest.approx(0.70)
    # Bonus loyal dan DP mengurangi skor risiko.
    assert prior_score(base_features(customer_completed_count=5)) == pytest.approx(0.10)
    assert prior_score(base_features(has_down_payment=True)) == pytest.approx(0.05)


def test_prior_score_never_leaves_valid_range() -> None:
    for guests in (1, 4, 12, 50):
        for lead in (0, 3, 30):
            score = prior_score(
                base_features(
                    guest_count=guests,
                    is_large_group=guests >= 10,
                    lead_days=lead,
                    customer_completed_count=10,
                    customer_canceled_count=10,
                )
            )
            assert 0.0 <= score <= 1.0


def test_score_without_training_uses_prior() -> None:
    result = score_no_show(base_features(), training=[])
    assert result.model == "prior"
    assert result.trained_rows == 0
    assert result.score == pytest.approx(0.15)
    assert result.risk_label == "rendah"


def test_score_with_too_little_training_still_prior() -> None:
    # 10 baris (< 30) dengan kedua kelas tetap belum cukup.
    training = [
        TrainingRow(guest_count=4, label=0),
        TrainingRow(guest_count=12, is_large_group=True, label=1),
    ] * 5
    result = score_no_show(base_features(), training=training)
    assert result.model == "prior"
    assert result.trained_rows == 10


def test_score_with_enough_training_uses_logistic_regression() -> None:
    # Pola jelas: rombongan besar + pernah batal = no-show; selain itu hadir.
    training: list[TrainingRow] = []
    for i in range(20):
        training.append(
            TrainingRow(
                guest_count=12,
                is_large_group=True,
                lead_days=1,
                customer_canceled_count=2,
                label=1,
            )
        )
        training.append(
            TrainingRow(
                guest_count=2 + (i % 3),
                is_large_group=False,
                lead_days=5,
                customer_completed_count=2,
                label=0,
            )
        )
    high_risk = score_no_show(
        base_features(guest_count=12, is_large_group=True, customer_canceled_count=2),
        training=training,
    )
    low_risk = score_no_show(
        base_features(guest_count=2, customer_completed_count=3),
        training=training,
    )

    assert high_risk.model == "logistic_regression"
    assert high_risk.trained_rows == 40
    assert low_risk.model == "logistic_regression"
    assert 0.0 <= high_risk.score <= 1.0
    assert 0.0 <= low_risk.score <= 1.0
    assert high_risk.score > low_risk.score


def test_no_show_endpoint_prior_when_no_training(client: TestClient) -> None:
    response = client.post(
        "/no-show-score",
        json={
            "features": {
                "guest_count": 12,
                "is_large_group": True,
                "lead_days": 20,
                "hour": 19,
                "customer_completed_count": 0,
                "customer_canceled_count": 3,
                "has_down_payment": False,
            },
            "training": [],
        },
    )
    assert response.status_code == 200
    data = response.json()
    assert data["model"] == "prior"
    assert data["score"] == pytest.approx(0.70)
    assert data["risk_label"] == "tinggi"
    assert data["trained_rows"] == 0


def test_no_show_endpoint_score_always_between_0_and_1(client: TestClient) -> None:
    response = client.post(
        "/no-show-score",
        json={
            "features": {
                "guest_count": 50,
                "is_large_group": True,
                "lead_days": 60,
                "hour": 23,
                "customer_completed_count": 0,
                "customer_canceled_count": 99,
                "has_down_payment": False,
            }
        },
    )
    assert response.status_code == 200
    assert 0.0 <= response.json()["score"] <= 1.0


def test_no_show_endpoint_defaults_for_missing_optional_features(client: TestClient) -> None:
    response = client.post("/no-show-score", json={"features": {"guest_count": 2}})
    assert response.status_code == 200
    data = response.json()
    assert data["model"] == "prior"
    assert data["score"] == pytest.approx(0.15)


def test_no_show_endpoint_rejects_bad_input(client: TestClient) -> None:
    assert client.post("/no-show-score", json={"features": {"guest_count": 0}}).status_code == 422
    assert client.post("/no-show-score", json={"features": {"guest_count": 4, "hour": 25}}).status_code == 422
    assert client.post("/no-show-score", json={}).status_code == 422


def test_no_show_batch_endpoint_scores_multiple_items_in_one_call(client: TestClient) -> None:
    response = client.post(
        "/no-show-score/batch",
        json={
            "items": [
                {"guest_count": 2, "has_down_payment": True},
                {
                    "guest_count": 12,
                    "is_large_group": True,
                    "lead_days": 20,
                    "customer_canceled_count": 3,
                    "has_down_payment": False,
                },
            ],
            "training": [],
        },
    )
    assert response.status_code == 200
    results = response.json()["results"]
    assert len(results) == 2
    assert results[0]["score"] == pytest.approx(0.05)
    assert results[0]["risk_label"] == "rendah"
    assert results[1]["score"] == pytest.approx(0.70)
    assert results[1]["risk_label"] == "tinggi"
