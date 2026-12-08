"""Skor risiko no-show (tugas 6.3).

Klasifikasi Logistic Regression (scikit-learn, sama seperti chatbot 6.1)
dari fitur anonim reservasi. Bila data latih belum cukup, dipakai skor
prior heuristic yang deterministik — selalu valid 0-1 dan tidak pernah
error pada data kosong.

Label: 1 = no-show (proxy: reservasi `canceled`), 0 = hadir (proxy:
reservasi `completed`). Status pending/confirmed/rescheduled tidak dipakai
sebagai label karena hasilnya belum diketahui.
"""

from __future__ import annotations

from dataclasses import dataclass

import numpy as np
from sklearn.linear_model import LogisticRegression
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler

MIN_TRAINING_ROWS = 30
MIN_CLASS_COUNT = 5

PRIOR_BASE = 0.15
PRIOR_LARGE_GROUP = 0.20
PRIOR_LONG_LEAD = 0.10
PRIOR_LONG_LEAD_DAYS = 14
PRIOR_REPEAT_CANCEL = 0.25
PRIOR_REPEAT_CANCEL_COUNT = 2
PRIOR_LOYAL_BONUS = -0.05
PRIOR_LOYAL_COMPLETED_COUNT = 3
PRIOR_DP_BONUS = -0.10
PRIOR_MIN = 0.02
PRIOR_MAX = 0.85

LABEL_LOW_MAX = 0.30
LABEL_MEDIUM_MAX = 0.60


@dataclass(frozen=True)
class NoShowFeatures:
    """Fitur anonim satu reservasi (tanpa nama/telepon/email)."""

    guest_count: int
    is_large_group: bool = False
    lead_days: int = 0
    hour: int | None = None
    customer_completed_count: int = 0
    customer_canceled_count: int = 0
    has_down_payment: bool = False


@dataclass(frozen=True)
class TrainingRow(NoShowFeatures):
    """Satu baris latih: fitur + label hasil (1 = no-show, 0 = hadir)."""

    label: int = 0


@dataclass(frozen=True)
class NoShowResult:
    """Hasil penilaian satu reservasi."""

    score: float
    risk_label: str
    model: str  # "logistic_regression" atau "prior"
    trained_rows: int


def risk_label(score: float) -> str:
    """Label risiko dari skor 0-1."""
    if score < LABEL_LOW_MAX:
        return "rendah"
    if score <= LABEL_MEDIUM_MAX:
        return "sedang"
    return "tinggi"


def _clamp(score: float) -> float:
    return max(0.0, min(1.0, float(score)))


def prior_score(features: NoShowFeatures) -> float:
    """Skor prior heuristic saat data latih belum cukup (cold start)."""
    score = PRIOR_BASE
    if features.is_large_group:
        score += PRIOR_LARGE_GROUP
    if features.lead_days > PRIOR_LONG_LEAD_DAYS:
        score += PRIOR_LONG_LEAD
    if features.customer_canceled_count >= PRIOR_REPEAT_CANCEL_COUNT:
        score += PRIOR_REPEAT_CANCEL
    if features.customer_completed_count >= PRIOR_LOYAL_COMPLETED_COUNT:
        score += PRIOR_LOYAL_BONUS
    if features.has_down_payment:
        score += PRIOR_DP_BONUS
    return _clamp(max(PRIOR_MIN, min(PRIOR_MAX, score)))


def _to_vector(features: NoShowFeatures) -> list[float]:
    return [
        float(features.guest_count),
        1.0 if features.is_large_group else 0.0,
        float(features.lead_days),
        float(features.hour) if features.hour is not None else 12.0,
        float(features.customer_completed_count),
        float(features.customer_canceled_count),
        1.0 if features.has_down_payment else 0.0,
    ]


def score_no_show_batch(
    features_list: list[NoShowFeatures],
    training: list[TrainingRow] | None = None,
) -> list[NoShowResult]:
    """Nilai risiko no-show banyak reservasi sekaligus (1x fit model per batch)."""
    if not features_list:
        return []

    rows = training or []
    labels = [row.label for row in rows]
    enough = (
        len(rows) >= MIN_TRAINING_ROWS
        and labels.count(0) >= MIN_CLASS_COUNT
        and labels.count(1) >= MIN_CLASS_COUNT
    )

    if enough:
        X = np.array([_to_vector(row) for row in rows], dtype=float)
        y = np.array(labels, dtype=int)
        model = make_pipeline(StandardScaler(), LogisticRegression(max_iter=1000))
        model.fit(X, y)
        probs = model.predict_proba([_to_vector(item) for item in features_list])
        results: list[NoShowResult] = []
        for prob_row in probs:
            score = _clamp(float(prob_row[1]))
            results.append(
                NoShowResult(
                    score=round(score, 4),
                    risk_label=risk_label(score),
                    model="logistic_regression",
                    trained_rows=len(rows),
                )
            )
        return results

    return [
        NoShowResult(
            score=round(prior_score(item), 4),
            risk_label=risk_label(prior_score(item)),
            model="prior",
            trained_rows=len(rows),
        )
        for item in features_list
    ]


def score_no_show(
    features: NoShowFeatures,
    training: list[TrainingRow] | None = None,
) -> NoShowResult:
    """Nilai risiko no-show satu reservasi.

    Bila `training` mencukupi (≥ MIN_TRAINING_ROWS baris dengan minimal
    MIN_CLASS_COUNT tiap kelas), fit Logistic Regression per request
    (stateless, tanpa artefak model tersimpan). Bila tidak, pakai prior.
    """
    return score_no_show_batch([features], training)[0]
