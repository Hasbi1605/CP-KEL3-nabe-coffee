import pytest
from fastapi.testclient import TestClient

from app.forecasting import (
    daily_score,
    exponential_smoothing,
    forecast_branch,
    moving_average,
)
from app.forecasting import HistoryPoint, MenuInput
from app.main import app


@pytest.fixture(scope="module")
def client() -> TestClient:
    with TestClient(app) as test_client:
        yield test_client


def history_for(menu_id: int, quantities: list[int]) -> list[HistoryPoint]:
    return [
        HistoryPoint(menu_id=menu_id, date=f"2026-11-{day:02d}", quantity=qty)
        for day, qty in enumerate(quantities, start=1)
    ]


def test_moving_average_uses_last_window() -> None:
    assert moving_average([10, 10, 10, 10, 10, 10, 10, 20], window=7) == pytest.approx(80 / 7)
    assert moving_average([], window=7) == 0.0


def test_exponential_smoothing_weights_recent_values() -> None:
    # Deret naik: ES harus di atas nilai pertama dan di bawah nilai terakhir.
    result = exponential_smoothing([10, 10, 10, 20], alpha=0.3)
    assert 10 < result < 20
    assert exponential_smoothing([], alpha=0.3) == 0.0


def test_daily_score_blends_ma_and_es() -> None:
    values = [10, 12, 11, 13, 12, 14, 13]
    assert daily_score(values) == pytest.approx(
        0.5 * moving_average(values) + 0.5 * exponential_smoothing(values)
    )


def test_ranking_orders_by_score_descending() -> None:
    menus = [MenuInput(menu_id=1), MenuInput(menu_id=2), MenuInput(menu_id=3)]
    history = history_for(1, [5, 5, 5, 5]) + history_for(2, [20, 20, 20, 20])
    ranking, cold_start = forecast_branch(menus, history, horizon_days=7)

    assert cold_start is False
    assert [item.menu_id for item in ranking] == [2, 1]
    assert ranking[0].label == "Terlaris"
    assert ranking[0].score == pytest.approx(20.0)
    assert ranking[0].forecast_next_period == pytest.approx(140.0)
    assert ranking[0].suggested_stock == 154  # ceil(20 * 7 * 1.1)
    assert ranking[1].label is None


def test_ranking_limited_to_top_5() -> None:
    menus = [MenuInput(menu_id=i) for i in range(1, 8)]
    history = []
    for menu_id in range(1, 8):
        history += history_for(menu_id, [menu_id * 10] * 4)
    ranking, cold_start = forecast_branch(menus, history, horizon_days=7)

    assert cold_start is False
    assert len(ranking) == 5
    assert [item.menu_id for item in ranking] == [7, 6, 5, 4, 3]


def test_cold_start_uses_admin_best_seller() -> None:
    menus = [
        MenuInput(menu_id=1, is_best_seller=False),
        MenuInput(menu_id=2, is_best_seller=True),
        MenuInput(menu_id=3, is_best_seller=True),
    ]
    ranking, cold_start = forecast_branch(menus, [], horizon_days=7)

    assert cold_start is True
    assert [item.menu_id for item in ranking] == [2, 3]
    assert all(item.label == "Terlaris" for item in ranking)
    assert all(item.score is None for item in ranking)
    assert all(item.suggested_stock is None for item in ranking)


def test_menu_with_too_little_history_is_unscored() -> None:
    menus = [MenuInput(menu_id=1), MenuInput(menu_id=2, is_best_seller=True)]
    history = history_for(1, [10, 12])  # hanya 2 titik < MIN_HISTORY_DAYS (3)
    ranking, cold_start = forecast_branch(menus, history, horizon_days=7)

    assert cold_start is True
    assert [item.menu_id for item in ranking] == [2]
    assert ranking[0].label == "Terlaris"


def test_empty_menus_and_history_do_not_error() -> None:
    ranking, cold_start = forecast_branch([], [], horizon_days=7)
    assert ranking == []
    assert cold_start is True


def test_forecast_enforces_lookback_window_and_ignores_invalid_dates() -> None:
    menus = [MenuInput(menu_id=1), MenuInput(menu_id=2)]
    history = [
        # Menu 1 hanya punya data > 30 hari lalu -> harus terpotong oleh HISTORY_LOOKBACK_DAYS.
        HistoryPoint(menu_id=1, date="2026-09-01", quantity=50),
        HistoryPoint(menu_id=1, date="2026-09-02", quantity=50),
        HistoryPoint(menu_id=1, date="2026-09-03", quantity=50),
        # Tanggal invalid tidak boleh masuk seri.
        HistoryPoint(menu_id=1, date="9999-99-99", quantity=999),
        # Menu 2 aktif dalam 30 hari terakhir.
        HistoryPoint(menu_id=2, date="2026-11-28", quantity=10),
        HistoryPoint(menu_id=2, date="2026-11-29", quantity=10),
        HistoryPoint(menu_id=2, date="2026-11-30", quantity=10),
    ]
    ranking, cold_start = forecast_branch(menus, history, horizon_days=7)

    assert cold_start is False
    assert [item.menu_id for item in ranking] == [2]


def test_forecast_endpoint_returns_ranking(client: TestClient) -> None:
    response = client.post(
        "/forecast",
        json={
            "branch_id": 1,
            "horizon_days": 7,
            "menus": [
                {"menu_id": 1, "is_best_seller": False},
                {"menu_id": 2, "is_best_seller": True},
            ],
            "history": [
                {"menu_id": 1, "date": "2026-11-24", "quantity": 10},
                {"menu_id": 1, "date": "2026-11-25", "quantity": 12},
                {"menu_id": 1, "date": "2026-11-26", "quantity": 11},
            ],
        },
    )
    assert response.status_code == 200
    data = response.json()
    assert data["branch_id"] == 1
    assert data["cold_start"] is False
    assert data["method"] == "moving_average+exponential_smoothing"
    assert data["ranking"][0]["menu_id"] == 1
    assert data["ranking"][0]["label"] == "Terlaris"
    assert data["ranking"][0]["suggested_stock"] is not None


def test_forecast_endpoint_cold_start_empty_history(client: TestClient) -> None:
    response = client.post(
        "/forecast",
        json={
            "branch_id": 1,
            "menus": [
                {"menu_id": 1, "is_best_seller": False},
                {"menu_id": 2, "is_best_seller": True},
            ],
            "history": [],
        },
    )
    assert response.status_code == 200
    data = response.json()
    assert data["cold_start"] is True
    assert [item["menu_id"] for item in data["ranking"]] == [2]
    assert data["ranking"][0]["label"] == "Terlaris"


def test_forecast_endpoint_empty_payload_ok(client: TestClient) -> None:
    response = client.post("/forecast", json={"branch_id": 1, "menus": [], "history": []})
    assert response.status_code == 200
    data = response.json()
    assert data["cold_start"] is True
    assert data["ranking"] == []


def test_forecast_endpoint_rejects_bad_input(client: TestClient) -> None:
    # branch_id harus > 0; quantity tidak boleh negatif.
    assert client.post("/forecast", json={"branch_id": 0, "menus": []}).status_code == 422
    assert (
        client.post(
            "/forecast",
            json={
                "branch_id": 1,
                "menus": [{"menu_id": 1}],
                "history": [{"menu_id": 1, "date": "2026-11-24", "quantity": -1}],
            },
        ).status_code
        == 422
    )
