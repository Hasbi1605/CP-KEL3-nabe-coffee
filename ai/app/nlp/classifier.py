import re
from dataclasses import dataclass
from pathlib import Path

from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.pipeline import Pipeline

from app.nlp.dataset import load_intent_dataset

FALLBACK_INTENT = "fallback"
DEFAULT_CONFIDENCE_THRESHOLD = 0.25


@dataclass(frozen=True)
class IntentPrediction:
    """Result of intent classification."""

    intent: str
    confidence: float
    is_fallback: bool


def preprocess_text(text: str) -> str:
    """Normalize Indonesian input text for TF-IDF vectorization."""
    lowered = text.lower().strip()
    cleaned = re.sub(r"[^a-z0-9\s]", " ", lowered)
    return re.sub(r"\s+", " ", cleaned).strip()


class IntentClassifier:
    """Lightweight TF-IDF + Logistic Regression intent classifier with fallback."""

    def __init__(
        self,
        confidence_threshold: float = DEFAULT_CONFIDENCE_THRESHOLD,
        dataset_path: Path | None = None,
    ) -> None:
        self.confidence_threshold = confidence_threshold
        self.dataset_path = dataset_path
        self.intents: list[str] = []
        self.pipeline: Pipeline | None = None

    @property
    def is_loaded(self) -> bool:
        return self.pipeline is not None

    def train(self) -> None:
        """Train the TF-IDF + Logistic Regression pipeline on synthetic data."""
        raw_texts, labels, intents = load_intent_dataset(self.dataset_path)
        processed_texts = [preprocess_text(t) for t in raw_texts]

        pipeline = Pipeline(
            steps=[
                (
                    "tfidf",
                    TfidfVectorizer(
                        ngram_range=(1, 2),
                        sublinear_tf=True,
                        min_df=1,
                    ),
                ),
                (
                    "clf",
                    LogisticRegression(
                        C=5.0,
                        max_iter=1000,
                        random_state=42,
                    ),
                ),
            ]
        )
        pipeline.fit(processed_texts, labels)

        self.intents = intents
        self.pipeline = pipeline

    def predict(self, text: str) -> IntentPrediction:
        """Predict intent and confidence for user text, falling back below threshold."""
        if self.pipeline is None:
            raise RuntimeError("IntentClassifier must be trained before calling predict().")

        normalized = preprocess_text(text)
        if not normalized:
            return IntentPrediction(intent=FALLBACK_INTENT, confidence=0.0, is_fallback=True)

        probabilities = self.pipeline.predict_proba([normalized])[0]
        classes = self.pipeline.classes_
        best_idx = int(probabilities.argmax())
        best_confidence = round(float(probabilities[best_idx]), 4)
        best_intent = str(classes[best_idx])

        if best_confidence < self.confidence_threshold:
            return IntentPrediction(
                intent=FALLBACK_INTENT,
                confidence=best_confidence,
                is_fallback=True,
            )

        return IntentPrediction(
            intent=best_intent,
            confidence=best_confidence,
            is_fallback=False,
        )
