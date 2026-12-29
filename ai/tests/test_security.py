import pytest
from fastapi.testclient import TestClient

from app.main import app


@pytest.fixture()
def client() -> TestClient:
    with TestClient(app) as test_client:
        yield test_client


def test_health_stays_public_when_secret_missing(
    client: TestClient, monkeypatch: pytest.MonkeyPatch
) -> None:
    monkeypatch.delenv("AI_SERVICE_SECRET", raising=False)
    monkeypatch.delenv("AI_ALLOW_UNAUTHENTICATED", raising=False)

    response = client.get("/health")
    assert response.status_code == 200


@pytest.mark.parametrize(
    ("path", "payload"),
    [
        ("/infer", {"text": "jam buka cabang soragan"}),
        ("/forecast", {"branch_id": 1, "menus": [], "history": []}),
        ("/no-show-score", {"features": {"guest_count": 2}, "training": []}),
        ("/no-show-score/batch", {"items": [{"guest_count": 2}], "training": []}),
    ],
)
def test_protected_endpoints_fail_closed_when_secret_unset(
    client: TestClient,
    monkeypatch: pytest.MonkeyPatch,
    path: str,
    payload: dict,
) -> None:
    monkeypatch.delenv("AI_SERVICE_SECRET", raising=False)
    monkeypatch.delenv("AI_ALLOW_UNAUTHENTICATED", raising=False)

    response = client.post(path, json=payload)
    assert response.status_code == 503


def test_protected_endpoints_require_matching_secret(
    client: TestClient, monkeypatch: pytest.MonkeyPatch
) -> None:
    monkeypatch.setenv("AI_SERVICE_SECRET", "super-secret-ai-token")
    monkeypatch.setenv("AI_ALLOW_UNAUTHENTICATED", "true")

    # Secret yang terpasang harus selalu menang atas AI_ALLOW_UNAUTHENTICATED.
    assert client.post("/infer", json={"text": "halo"}).status_code == 401
    assert (
        client.post(
            "/infer",
            json={"text": "halo"},
            headers={"X-AI-Secret": "wrong-secret"},
        ).status_code
        == 401
    )

    ok = client.post(
        "/infer",
        json={"text": "jam buka cabang soragan"},
        headers={"X-AI-Secret": "super-secret-ai-token"},
    )
    assert ok.status_code == 200
