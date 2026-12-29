from contextlib import asynccontextmanager
import hmac
import os

from fastapi import Depends, FastAPI, Header, HTTPException, status

from app.forecasting import (
    HistoryPoint,
    MenuInput,
    forecast_branch,
)
from app.nlp.classifier import IntentClassifier
from app.nlp.entities import extract_entities
from app.no_show import NoShowFeatures, TrainingRow, score_no_show, score_no_show_batch
from app.schemas import (
    EntitiesSchema,
    ForecastRequest,
    ForecastResponse,
    HealthResponse,
    InferRequest,
    InferResponse,
    NoShowBatchRequest,
    NoShowBatchResponse,
    NoShowScoreRequest,
    NoShowScoreResponse,
)

classifier = IntentClassifier()


@asynccontextmanager
async def lifespan(_: FastAPI):
    """Train and load the lightweight NLP model once at startup."""
    classifier.train()
    yield


_DOCS_ENABLED = os.getenv("AI_DOCS_ENABLED", "false").lower() == "true"


def verify_ai_secret(x_ai_secret: str | None = Header(default=None, alias="X-AI-Secret")) -> None:
    """Verifikasi shared secret secara fail-closed (503 bila belum dikonfigurasi).

    Mode tanpa autentikasi hanya diizinkan bila AI_ALLOW_UNAUTHENTICATED=true
    secara eksplisit (khusus pengembangan lokal).
    """
    configured = os.getenv("AI_SERVICE_SECRET", "").strip()
    if not configured:
        if os.getenv("AI_ALLOW_UNAUTHENTICATED", "false").strip().lower() == "true":
            return

        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="AI service secret is not configured.",
        )

    provided = (x_ai_secret or "").encode("utf-8")
    expected = configured.encode("utf-8")
    if not hmac.compare_digest(provided, expected):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Unauthorized AI service request.",
        )


app = FastAPI(
    title="Nabe Coffee AI Service",
    description="Service AI Nabe Coffee: NLP chatbot (6.1), forecasting menu & skor no-show (6.3).",
    version="0.2.0",
    lifespan=lifespan,
    docs_url="/docs" if _DOCS_ENABLED else None,
    redoc_url="/redoc" if _DOCS_ENABLED else None,
    openapi_url="/openapi.json" if _DOCS_ENABLED else None,
)


@app.get("/health", response_model=HealthResponse, tags=["System"])
def health() -> HealthResponse:
    """Return service health and model readiness status."""
    return HealthResponse(
        status="ok",
        service="nabe-coffee-ai",
        model_loaded=classifier.is_loaded,
        intents_count=len(classifier.intents),
    )


@app.post(
    "/infer",
    response_model=InferResponse,
    tags=["Chatbot NLP"],
    dependencies=[Depends(verify_ai_secret)],
)
def infer(payload: InferRequest) -> InferResponse:
    """Classify Indonesian customer intent and extract basic entities."""
    prediction = classifier.predict(payload.text)
    entities = extract_entities(payload.text)

    return InferResponse(
        intent=prediction.intent,
        confidence=prediction.confidence,
        is_fallback=prediction.is_fallback,
        entities=EntitiesSchema(
            cabang=entities.cabang,
            tanggal=entities.tanggal,
            jam=entities.jam,
            jumlah_orang=entities.jumlah_orang,
        ),
    )


@app.post(
    "/forecast",
    response_model=ForecastResponse,
    tags=["Forecasting"],
    dependencies=[Depends(verify_ai_secret)],
)
def forecast(payload: ForecastRequest) -> ForecastResponse:
    """Ranking menu terbaik per cabang (tugas 6.3, PRD §6).

    Moving average + exponential smoothing dari histori harian yang dikirim
    Laravel. Tanpa histori yang cukup, ranking memakai label Terlaris input
    admin (cold start) dan tidak pernah error pada data kosong.
    """
    ranking, cold_start = forecast_branch(
        menus=[MenuInput(menu_id=m.menu_id, is_best_seller=m.is_best_seller) for m in payload.menus],
        history=[
            HistoryPoint(menu_id=h.menu_id, date=h.date, quantity=h.quantity)
            for h in payload.history
        ],
        horizon_days=payload.horizon_days,
    )

    return ForecastResponse(
        branch_id=payload.branch_id,
        cold_start=cold_start,
        method="moving_average+exponential_smoothing",
        horizon_days=payload.horizon_days,
        ranking=[
            {
                "rank": item.rank,
                "menu_id": item.menu_id,
                "score": item.score,
                "forecast_next_period": item.forecast_next_period,
                "is_best_seller": item.is_best_seller,
                "label": item.label,
                "suggested_stock": item.suggested_stock,
            }
            for item in ranking
        ],
    )


@app.post(
    "/no-show-score",
    response_model=NoShowScoreResponse,
    tags=["No-Show"],
    dependencies=[Depends(verify_ai_secret)],
)
def no_show_score(payload: NoShowScoreRequest) -> NoShowScoreResponse:
    """Skor risiko no-show 0-1 + label risiko (tugas 6.3, PRD §6).

    Logistic Regression bila baris latih yang dikirim mencukupi (≥ 30 baris,
    ≥ 5 tiap kelas); bila tidak, skor prior heuristic. Fitur sepenuhnya
    anonim — tanpa nama, telepon, atau email pelanggan.
    """
    features = NoShowFeatures(
        guest_count=payload.features.guest_count,
        is_large_group=payload.features.is_large_group,
        lead_days=payload.features.lead_days,
        hour=payload.features.hour,
        customer_completed_count=payload.features.customer_completed_count,
        customer_canceled_count=payload.features.customer_canceled_count,
        has_down_payment=payload.features.has_down_payment,
    )
    training = [
        TrainingRow(
            guest_count=row.guest_count,
            is_large_group=row.is_large_group,
            lead_days=row.lead_days,
            hour=row.hour,
            customer_completed_count=row.customer_completed_count,
            customer_canceled_count=row.customer_canceled_count,
            has_down_payment=row.has_down_payment,
            label=row.label,
        )
        for row in payload.training
    ]

    result = score_no_show(features, training)

    return NoShowScoreResponse(
        score=result.score,
        risk_label=result.risk_label,
        model=result.model,
        trained_rows=result.trained_rows,
    )


@app.post(
    "/no-show-score/batch",
    response_model=NoShowBatchResponse,
    tags=["No-Show"],
    dependencies=[Depends(verify_ai_secret)],
)
def no_show_score_batch(payload: NoShowBatchRequest) -> NoShowBatchResponse:
    """Nilai banyak reservasi sekaligus dalam 1 panggilan HTTP & 1x fit LogisticRegression."""
    features_list = [
        NoShowFeatures(
            guest_count=item.guest_count,
            is_large_group=item.is_large_group,
            lead_days=item.lead_days,
            hour=item.hour,
            customer_completed_count=item.customer_completed_count,
            customer_canceled_count=item.customer_canceled_count,
            has_down_payment=item.has_down_payment,
        )
        for item in payload.items
    ]
    training = [
        TrainingRow(
            guest_count=row.guest_count,
            is_large_group=row.is_large_group,
            lead_days=row.lead_days,
            hour=row.hour,
            customer_completed_count=row.customer_completed_count,
            customer_canceled_count=row.customer_canceled_count,
            has_down_payment=row.has_down_payment,
            label=row.label,
        )
        for row in payload.training
    ]

    results = score_no_show_batch(features_list, training)

    return NoShowBatchResponse(
        results=[
            NoShowScoreResponse(
                score=res.score,
                risk_label=res.risk_label,
                model=res.model,
                trained_rows=res.trained_rows,
            )
            for res in results
        ]
    )
