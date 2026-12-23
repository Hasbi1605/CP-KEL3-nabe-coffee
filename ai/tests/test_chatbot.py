from datetime import date, datetime, timedelta
from zoneinfo import ZoneInfo

import pytest
from fastapi.testclient import TestClient

from app.main import app
from app.nlp.entities import extract_branch, extract_date, extract_guest_count, extract_time


@pytest.fixture(scope="module")
def client() -> TestClient:
    with TestClient(app) as test_client:
        yield test_client


def test_health_endpoint(client: TestClient) -> None:
    response = client.get("/health")
    assert response.status_code == 200
    data = response.json()
    assert data["status"] == "ok"
    assert data["service"] == "nabe-coffee-ai"
    assert data["model_loaded"] is True
    assert data["intents_count"] == 9


@pytest.mark.parametrize(
    ("text", "expected_intent"),
    [
        ("kira-kira kopi yang paling enak di sini apa ya?", "rekomendasi_menu"),
        ("ada diskon atau promo menarik hari ini?", "tanya_promo"),
        ("saya mau booking meja untuk 4 orang besok malam", "reservasi_baru"),
        ("tolong cek status reservasi saya sudah dikonfirmasi belum", "cek_reservasi"),
        ("bisa reschedule jadwal booking saya ke jam 8 malam?", "ubah_reservasi"),
        ("maaf mau batalkan reservasi saya besok", "batal_reservasi"),
        ("nabe coffee cabang batikan tutup jam berapa?", "tanya_jam"),
        ("alamat cabang demangan baru di sebelah mana ya?", "tanya_lokasi"),
        ("boleh lihat daftar menu dan harga minumannya?", "tanya_menu"),
    ],
)
def test_infer_all_9_intents(client: TestClient, text: str, expected_intent: str) -> None:
    response = client.post("/infer", json={"text": text})
    assert response.status_code == 200
    data = response.json()
    assert data["intent"] == expected_intent
    assert data["is_fallback"] is False
    assert 0.25 <= data["confidence"] <= 1.0


@pytest.mark.parametrize(
    ("text", "expected_intents"),
    [
        ("minum", {"tanya_menu", "rekomendasi_menu"}),
        ("makan", {"tanya_menu", "rekomendasi_menu"}),
        ("ngopi", {"tanya_menu", "rekomendasi_menu"}),
        ("eskopsu", {"tanya_menu", "rekomendasi_menu"}),
        ("mau minum", {"tanya_menu", "rekomendasi_menu"}),
        ("mau ngopi nih", {"tanya_menu", "rekomendasi_menu"}),
        ("lagi laper", {"tanya_menu", "rekomendasi_menu"}),
        ("reservasi", {"reservasi_baru"}),
        ("reservasi buat makan malam besok", {"reservasi_baru"}),
        ("booking tempat ngopi bareng temen", {"reservasi_baru"}),
        ("ada promo minum ga", {"tanya_promo"}),
        ("voucher", {"tanya_promo"}),
        ("batal", {"batal_reservasi"}),
    ],
)
def test_infer_short_everyday_phrases(
    client: TestClient, text: str, expected_intents: set[str]
) -> None:
    data = client.post("/infer", json={"text": text}).json()
    assert data["intent"] in expected_intents
    assert data["is_fallback"] is False


@pytest.mark.parametrize("text", ["halo", "makassar", "minyak goreng", "makna hidup", "ngoding"])
def test_infer_similar_looking_words_stay_fallback(client: TestClient, text: str) -> None:
    assert client.post("/infer", json={"text": text}).json()["intent"] == "fallback"


def test_infer_extracts_all_entities(client: TestClient) -> None:
    response = client.post(
        "/infer",
        json={"text": "Mau booking meja di Kusumanegara besok jam 7 malam untuk 4 orang"},
    )
    assert response.status_code == 200
    data = response.json()
    assert data["intent"] == "reservasi_baru"
    assert data["is_fallback"] is False

    expected_tomorrow = (datetime.now(ZoneInfo("Asia/Jakarta")).date() + timedelta(days=1)).isoformat()
    assert data["entities"] == {
        "cabang": "kusumanegara",
        "tanggal": expected_tomorrow,
        "jam": "19:00",
        "jumlah_orang": 4,
    }


@pytest.mark.parametrize(
    ("text", "expected_branch"),
    [
        ("cabang kusumanegara", "kusumanegara"),
        ("outlet demangan baru", "demangan"),
        ("nabe soragan", "soragan"),
        ("di the padel batikan", "batikan"),
        ("tidak sebut cabang", None),
    ],
)
def test_extract_branch(text: str, expected_branch: str | None) -> None:
    assert extract_branch(text) == expected_branch


@pytest.mark.parametrize(
    ("text", "expected_date"),
    [
        ("hari ini", "2026-11-30"),
        ("besok sore", "2026-12-01"),
        ("lusa pagi", "2026-12-02"),
        ("tanggal 15 desember 2026", "2026-12-15"),
        ("20/12/2026", "2026-12-20"),
        ("2026-12-25", "2026-12-25"),
        ("hari rabu", "2026-12-02"),
        ("sabtu depan", "2026-12-12"),
        ("tanggal 15.12", "2026-12-15"),
        ("tanpa tanggal", None),
    ],
)
def test_extract_date(text: str, expected_date: str | None) -> None:
    ref = date(2026, 11, 30)  # Senin
    assert extract_date(text, today=ref) == expected_date


def test_extract_date_cross_year_rollover_and_dot_date_not_time() -> None:
    ref = date(2026, 12, 28)
    assert extract_date("reservasi 5 januari", today=ref) == "2027-01-05"
    assert extract_date("tanggal 15.12 jam 19.00", today=date(2026, 11, 30)) == "2026-12-15"
    assert extract_time("tanggal 15.12") is None
    assert extract_time("tanggal 15.12 jam 19.00") == "19:00"


@pytest.mark.parametrize(
    ("text", "expected_time"),
    [
        ("jam 7 malam", "19:00"),
        ("jam 9 pagi", "09:00"),
        ("jam 2 siang", "14:00"),
        ("pukul 5 sore", "17:00"),
        ("pkl 19.30", "19:30"),
        ("setengah 8 malam", "19:30"),
        ("08:15", "08:15"),
        ("tanpa jam", None),
    ],
)
def test_extract_time(text: str, expected_time: str | None) -> None:
    assert extract_time(text) == expected_time


@pytest.mark.parametrize(
    ("text", "expected_count"),
    [
        ("untuk 4 orang", 4),
        ("rombongan 12 pax", 12),
        ("pesan 6 kursi", 6),
        ("kami berdua saja", 2),
        ("tidak sebut jumlah", None),
    ],
)
def test_extract_guest_count(text: str, expected_count: int | None) -> None:
    assert extract_guest_count(text) == expected_count


@pytest.mark.parametrize(
    "text",
    [
        "asdfghjkl qwerty zxcvbn",
        "siapa penemu bola lampu pijar?",
        "cuaca di jakarta hari ini hujan deras",
        "???",
    ],
)
def test_infer_fallback(client: TestClient, text: str) -> None:
    response = client.post("/infer", json={"text": text})
    assert response.status_code == 200
    data = response.json()
    assert data["intent"] == "fallback"
    assert data["is_fallback"] is True


def test_infer_rejects_blank_text(client: TestClient) -> None:
    response = client.post("/infer", json={"text": "   "})
    assert response.status_code == 422


def test_docs_disabled_by_default_and_secret_auth_enforced(
    client: TestClient, monkeypatch: pytest.MonkeyPatch
) -> None:
    assert client.get("/docs").status_code == 404

    monkeypatch.setenv("AI_SERVICE_SECRET", "super-secret-ai")
    assert client.post("/infer", json={"text": "rekomendasi menu"}).status_code == 401
    assert (
        client.post(
            "/infer",
            json={"text": "rekomendasi menu"},
            headers={"X-AI-Secret": "wrong-secret"},
        ).status_code
        == 401
    )
    assert (
        client.post(
            "/infer",
            json={"text": "rekomendasi menu"},
            headers={"X-AI-Secret": "super-secret-ai"},
        ).status_code
        == 200
    )
