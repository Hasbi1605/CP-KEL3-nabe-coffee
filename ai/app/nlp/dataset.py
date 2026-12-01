import json
from pathlib import Path

DEFAULT_DATASET_PATH = Path(__file__).resolve().parents[2] / "data" / "intents_id.json"


def load_intent_dataset(path: Path | None = None) -> tuple[list[str], list[str], list[str]]:
    """Load synthetic Indonesian intent training samples from JSON.

    Returns:
        Tuple of (texts, labels, unique_intents).
    """
    dataset_path = path or DEFAULT_DATASET_PATH
    with dataset_path.open("r", encoding="utf-8") as file:
        payload = json.load(file)

    intents_map: dict[str, list[str]] = payload["intents"]
    texts: list[str] = []
    labels: list[str] = []

    for intent, examples in intents_map.items():
        for example in examples:
            cleaned = example.strip()
            if cleaned:
                texts.append(cleaned)
                labels.append(intent)

    return texts, labels, list(intents_map.keys())
