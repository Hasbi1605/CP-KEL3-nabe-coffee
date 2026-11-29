from contextlib import asynccontextmanager

from fastapi import FastAPI

from app.nlp.classifier import IntentClassifier
from app.nlp.entities import extract_entities
from app.schemas import EntitiesSchema, HealthResponse, InferRequest, InferResponse

classifier = IntentClassifier()


@asynccontextmanager
async def lifespan(_: FastAPI):
    """Train and load the lightweight NLP model once at startup."""
    classifier.train()
    yield


app = FastAPI(
    title="Nabe Coffee AI Service",
    description="Service NLP chatbot (intent classification & entity extraction) untuk Nabe Coffee.",
    version="0.1.0",
    lifespan=lifespan,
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


@app.post("/infer", response_model=InferResponse, tags=["Chatbot NLP"])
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
