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
