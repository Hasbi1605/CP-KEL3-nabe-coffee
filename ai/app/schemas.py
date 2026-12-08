from pydantic import BaseModel, Field, field_validator


class HealthResponse(BaseModel):
    """Health check response schema."""

    status: str = Field(..., examples=["ok"])
    service: str = Field(..., examples=["nabe-coffee-ai"])
    model_loaded: bool
    intents_count: int


class InferRequest(BaseModel):
    """Request body for chatbot NLP inference."""

    text: str = Field(
        ...,
        min_length=1,
        max_length=1000,
        description="Teks pertanyaan atau pesan pelanggan berbahasa Indonesia.",
        examples=["Mau reservasi meja di Kusumanegara besok jam 7 malam untuk 4 orang"],
    )

    @field_validator("text")
    @classmethod
    def text_must_not_be_blank(cls, value: str) -> str:
        stripped = value.strip()
        if not stripped:
            raise ValueError("Teks tidak boleh kosong.")
        return stripped


class EntitiesSchema(BaseModel):
    """Extracted basic entities from customer message."""

    cabang: str | None = Field(
        default=None,
        description="Slug cabang Nabe Coffee: kusumanegara, demangan, soragan, atau batikan.",
        examples=["kusumanegara"],
    )
    tanggal: str | None = Field(
        default=None,
        description="Tanggal ternormalisasi dalam format ISO YYYY-MM-DD.",
        examples=["2026-12-01"],
    )
    jam: str | None = Field(
        default=None,
        description="Jam ternormalisasi dalam format 24 jam HH:MM.",
        examples=["19:00"],
    )
    jumlah_orang: int | None = Field(
        default=None,
        description="Jumlah tamu/kursi sebagai bilangan bulat.",
        examples=[4],
    )


class InferResponse(BaseModel):
    """Response body for chatbot NLP inference."""

    intent: str = Field(
        ...,
        description="Intent terprediksi (salah satu dari 9 intent PRD atau 'fallback').",
        examples=["reservasi_baru"],
    )
    confidence: float = Field(
        ...,
        ge=0.0,
        le=1.0,
        description="Skor kepercayaan model (0.0 - 1.0).",
        examples=[0.8721],
    )
    is_fallback: bool = Field(
        ...,
        description="True jika intent tidak dikenali atau confidence di bawah threshold.",
        examples=[False],
    )
    entities: EntitiesSchema


class ForecastMenuItem(BaseModel):
    """Satu menu cabang yang dinilai (tanpa data pribadi)."""

    menu_id: int = Field(..., gt=0, description="ID menu di Laravel.")
    is_best_seller: bool = Field(
        default=False,
        description="Label Terlaris input admin (dipakai saat cold start).",
    )


class ForecastHistoryPoint(BaseModel):
    """Satu titik histori harian: jumlah terjual satu menu pada satu tanggal."""

    menu_id: int = Field(..., gt=0)
    date: str = Field(
        ...,
        pattern=r"^\d{4}-\d{2}-\d{2}$",
        description="Tanggal penjualan, format ISO YYYY-MM-DD.",
        examples=["2026-11-24"],
    )
    quantity: int = Field(..., ge=0, description="Jumlah terjual pada tanggal itu.")


class ForecastRequest(BaseModel):
    """Request body forecasting menu terbaik per cabang (tugas 6.3)."""

    branch_id: int = Field(..., gt=0, description="ID cabang di Laravel.")
    horizon_days: int = Field(
        default=7,
        ge=1,
        le=30,
        description="Jangka saran stok dalam hari.",
    )
    menus: list[ForecastMenuItem] = Field(
        default_factory=list,
        max_length=500,
        description="Daftar menu cabang; boleh kosong (ranking kosong, cold start).",
    )
    history: list[ForecastHistoryPoint] = Field(
        default_factory=list,
        max_length=10000,
        description="Histori harian per menu; boleh kosong (cold start).",
    )


class ForecastRankingItem(BaseModel):
    """Satu baris hasil ranking forecasting."""

    rank: int = Field(..., ge=1, le=5)
    menu_id: int
    score: float | None = Field(
        default=None,
        ge=0.0,
        description="Perkiraan terjual per hari (MA+ES); null saat cold start.",
    )
    forecast_next_period: float | None = Field(
        default=None,
        ge=0.0,
        description="Perkiraan terjual selama horizon_days; null saat cold start.",
    )
    is_best_seller: bool
    label: str | None = Field(
        default=None,
        description='"Terlaris" untuk peringkat 1 (atau menu best-seller saat cold start).',
    )
    suggested_stock: int | None = Field(
        default=None,
        ge=0,
        description="Saran stok = ceil(skor × horizon × 1.1); null saat cold start.",
    )


class ForecastResponse(BaseModel):
    """Response body forecasting menu terbaik."""

    branch_id: int
    cold_start: bool = Field(
        ...,
        description="True bila tidak ada satu pun menu yang punya histori cukup.",
    )
    method: str = Field(
        ...,
        examples=["moving_average+exponential_smoothing"],
        description="Metode forecasting yang dipakai (PRD §6).",
    )
    horizon_days: int
    ranking: list[ForecastRankingItem] = Field(
        ...,
        description="Maksimal 5 teratas.",
    )


class NoShowFeaturesSchema(BaseModel):
    """Fitur anonim satu reservasi untuk skor no-show (tanpa data pribadi)."""

    guest_count: int = Field(..., ge=1, description="Jumlah tamu reservasi.")
    is_large_group: bool = Field(
        default=False,
        description="True bila guest_count >= 10 (BR-4).",
    )
    lead_days: int = Field(
        default=0,
        ge=0,
        description="Jarak hari reservation_date - created_at.",
    )
    hour: int | None = Field(
        default=None,
        ge=0,
        le=23,
        description="Jam mulai slot (capacity_slot.start_time); null bila tanpa slot.",
    )
    customer_completed_count: int = Field(
        default=0,
        ge=0,
        description="Jumlah reservasi completed pelanggan yang sama (hitungan saja).",
    )
    customer_canceled_count: int = Field(
        default=0,
        ge=0,
        description="Jumlah reservasi canceled pelanggan yang sama (hitungan saja).",
    )
    has_down_payment: bool = Field(
        default=False,
        description="Apakah ada DP; default false sampai tabel pembayaran ada (5.2).",
    )


class NoShowTrainingRow(NoShowFeaturesSchema):
    """Satu baris latih: fitur + label hasil."""

    label: int = Field(
        ...,
        ge=0,
        le=1,
        description="1 = no-show (proxy: canceled), 0 = hadir (proxy: completed).",
    )


class NoShowScoreRequest(BaseModel):
    """Request body skor risiko no-show (tugas 6.3)."""

    features: NoShowFeaturesSchema
    training: list[NoShowTrainingRow] = Field(
        default_factory=list,
        max_length=2000,
        description="Baris latih berlabel; boleh kosong (pakai skor prior).",
    )


class NoShowScoreResponse(BaseModel):
    """Response body skor risiko no-show."""

    score: float = Field(..., ge=0.0, le=1.0, description="Skor risiko 0-1.")
    risk_label: str = Field(
        ...,
        description="Label risiko: rendah (<0.30), sedang (0.30-0.60), tinggi (>0.60).",
        examples=["rendah"],
    )
    model: str = Field(
        ...,
        description='"logistic_regression" bila latih cukup, "prior" bila cold start.',
        examples=["prior"],
    )
    trained_rows: int = Field(
        ...,
        ge=0,
        description="Jumlah baris latih yang dipakai (0 bila prior).",
    )


class NoShowBatchRequest(BaseModel):
    """Request body penilaian risiko no-show batch (1x fit model untuk banyak reservasi)."""

    items: list[NoShowFeaturesSchema] = Field(
        default_factory=list,
        max_length=50,
        description="Daftar fitur reservasi anonim untuk dinilai sekaligus (maks. 50).",
    )
    training: list[NoShowTrainingRow] = Field(
        default_factory=list,
        max_length=2000,
        description="Baris latih berlabel; boleh kosong (pakai skor prior).",
    )


class NoShowBatchResponse(BaseModel):
    """Response body penilaian risiko no-show batch (urutan mengikuti `items`)."""

    results: list[NoShowScoreResponse] = Field(default_factory=list)
