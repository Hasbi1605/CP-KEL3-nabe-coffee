"""Forecasting menu terbaik per cabang (tugas 6.3).

Metode mengikuti PRD §6: moving average dan exponential smoothing per menu
per cabang. Modul ini murni (tanpa I/O): Laravel mengirim histori agregat
lewat HTTP, fungsi di sini menghitung skor, ranking 5 teratas, label
Terlaris, dan saran stok.

Cold start: menu tanpa histori yang cukup (kurang dari MIN_HISTORY_DAYS
titik harian dalam 30 hari terakhir) tidak mendapat skor; label Terlaris
diambil dari input admin (is_best_seller).
"""

from __future__ import annotations

import math
from dataclasses import dataclass
from datetime import date, timedelta

MA_WINDOW = 7
ES_ALPHA = 0.3
MIN_HISTORY_DAYS = 3
HISTORY_LOOKBACK_DAYS = 30
TOP_N = 5
SAFETY_FACTOR = 1.1


@dataclass(frozen=True)
class MenuInput:
    """Satu menu cabang yang dinilai (tanpa data pribadi)."""

    menu_id: int
    is_best_seller: bool = False


@dataclass(frozen=True)
class HistoryPoint:
    """Satu titik histori harian: jumlah terjual satu menu pada satu tanggal."""

    menu_id: int
    date: str  # YYYY-MM-DD
    quantity: int


@dataclass(frozen=True)
class RankedMenu:
    """Satu baris hasil ranking forecasting."""

    rank: int
    menu_id: int
    score: float | None
    forecast_next_period: float | None
    is_best_seller: bool
    label: str | None
    suggested_stock: int | None


def moving_average(values: list[float], window: int = MA_WINDOW) -> float:
    """Rata-rata `window` nilai terakhir (atau semua bila lebih sedikit)."""
    if not values:
        return 0.0
    tail = values[-window:]
    return sum(tail) / len(tail)


def exponential_smoothing(values: list[float], alpha: float = ES_ALPHA) -> float:
    """Perataan eksponensial; dimulai dari titik pertama deret."""
    if not values:
        return 0.0
    smoothed = values[0]
    for value in values[1:]:
        smoothed = alpha * value + (1 - alpha) * smoothed
    return smoothed


def daily_score(values: list[float]) -> float:
    """Skor harian: gabungan 50/50 moving average dan exponential smoothing."""
    return 0.5 * moving_average(values) + 0.5 * exponential_smoothing(values)


def forecast_branch(
    menus: list[MenuInput],
    history: list[HistoryPoint],
    horizon_days: int = 7,
) -> tuple[list[RankedMenu], bool]:
    """Hitung ranking forecasting untuk satu cabang.

    Mengembalikan (ranking, cold_start). `cold_start` True bila tidak ada
    satu pun menu yang punya histori cukup untuk diberi skor.
    """
    # Batasi histori ke jendela HISTORY_LOOKBACK_DAYS (30 hari terakhir dari titik terbaru)
    # agar data lama yang sudah tidak relevan tidak mendistorsi skor MA+ES.
    parsed_points: list[tuple[date, HistoryPoint]] = []
    for point in history:
        try:
            parsed_points.append((date.fromisoformat(point.date), point))
        except ValueError:
            continue

    cutoff_date: date | None = None
    if parsed_points:
        latest_date = max(d for d, _ in parsed_points)
        cutoff_date = latest_date - timedelta(days=HISTORY_LOOKBACK_DAYS)

    # Deret harian per menu, diurutkan tanggal (hanya tanggal ISO valid).
    series: dict[int, list[float]] = {}
    for parsed_date, point in sorted(parsed_points, key=lambda item: (item[1].menu_id, item[0])):
        if cutoff_date is not None and parsed_date < cutoff_date:
            continue
        series.setdefault(point.menu_id, []).append(float(point.quantity))

    scored: list[tuple[MenuInput, float]] = []
    unscored: list[MenuInput] = []
    for menu in menus:
        values = series.get(menu.menu_id, [])
        if len(values) >= MIN_HISTORY_DAYS:
            scored.append((menu, daily_score(values)))
        else:
            unscored.append(menu)

    scored.sort(key=lambda item: (-item[1], item[0].menu_id))
    # Menu tanpa skor: yang ditandai best-seller admin dulu, lalu menu_id.
    unscored.sort(key=lambda menu: (not menu.is_best_seller, menu.menu_id))

    ranking: list[RankedMenu] = []
    for position, (menu, score) in enumerate(scored[:TOP_N], start=1):
        forecast = round(score * horizon_days, 2)
        ranking.append(
            RankedMenu(
                rank=position,
                menu_id=menu.menu_id,
                score=round(score, 4),
                forecast_next_period=forecast,
                is_best_seller=menu.is_best_seller,
                label="Terlaris" if position == 1 else None,
                suggested_stock=math.ceil(score * horizon_days * SAFETY_FACTOR),
            )
        )

    cold_start = not scored

    # Isi sisa slot ranking dengan menu cold start (best-seller admin dulu).
    # Label Terlaris untuk menu tanpa skor hanya berlaku saat cold start
    # penuh (tidak ada satu pun menu ber-skor); bila sudah ada skor,
    # Terlaris hanya milik peringkat 1.
    remaining = TOP_N - len(ranking)
    best_seller_left = [m for m in unscored if m.is_best_seller][:remaining]
    for menu in best_seller_left:
        ranking.append(
            RankedMenu(
                rank=len(ranking) + 1,
                menu_id=menu.menu_id,
                score=None,
                forecast_next_period=None,
                is_best_seller=True,
                label="Terlaris" if cold_start else None,
                suggested_stock=None,
            )
        )

    return ranking, cold_start
