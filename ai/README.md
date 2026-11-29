# Nabe Coffee — Python AI Service

Service NLP (dan nantinya forecasting & skor risiko no-show) berbasis **FastAPI + Uvicorn (1 worker) + Pydantic v2 + scikit-learn**, dirancang ringan untuk server AWS EC2 Free Tier (1 GiB RAM).

Service ini **tidak mengakses MySQL secara langsung**. Laravel tetap menjadi sumber data utama dan memanggil service ini melalui HTTP (`PYTHON_AI_SERVICE_URL`).

---

## 1. Instalasi Lokal

Prasyarat: Python 3.11+ (atau 3.12).

```bash
cd ai
python -m venv .venv
```

Aktifkan virtual environment:
- **Linux / macOS:**
  ```bash
  source .venv/bin/activate
  ```
- **Windows (PowerShell):**
  ```powershell
  .\.venv\Scripts\Activate.ps1
  ```

Install dependensi:

```bash
pip install -r requirements.txt
```

---

## 2. Menjalankan Service

Sesuai `.env.example` (`PYTHON_AI_SERVICE_URL=http://127.0.0.1:5000`) dan batasan memori EC2 1 GiB (PRD §10 D7), jalankan dengan **1 worker**:

```bash
uvicorn app.main:app --host 127.0.0.1 --port 5000 --workers 1
```

Dokumentasi interaktif Swagger UI tersedia di: `http://127.0.0.1:5000/docs`.

---

## 3. Menjalankan Tes

```bash
cd ai
pytest -v
```

---

## 4. Kontrak API (Untuk Integrasi Laravel & UI Chatbot 6.2)

### A. `GET /health`

Digunakan untuk mengecek kesiapan service dan model.

**Response `200 OK`:**
```json
{
  "status": "ok",
  "service": "nabe-coffee-ai",
  "model_loaded": true,
  "intents_count": 9
}
```

### B. `POST /infer`

Menerima teks pertanyaan pelanggan berbahasa Indonesia dan mengembalikan hasil klasifikasi intent (TF-IDF + Logistic Regression) serta ekstraksi 4 entity dasar.

**Request Body (`application/json`):**
```json
{
  "text": "Mau reservasi meja di Kusumanegara besok jam 7 malam untuk 4 orang"
}
```
Aturan validasi:
- `text`: `string`, wajib diisi, panjang 1–1000 karakter (teks kosong/spasi saja ditolak dengan `422 Unprocessable Entity`).

**Response `200 OK`:**
```json
{
  "intent": "reservasi_baru",
  "confidence": 0.7812,
  "is_fallback": false,
  "entities": {
    "cabang": "kusumanegara",
    "tanggal": "2026-12-01",
    "jam": "19:00",
    "jumlah_orang": 4
  }
}
```

**Response saat fallback (`confidence < 0.25` atau teks tidak dikenali):**
```json
{
  "intent": "fallback",
  "confidence": 0.1423,
  "is_fallback": true,
  "entities": {
    "cabang": null,
    "tanggal": null,
    "jam": null,
    "jumlah_orang": null
  }
}
```

#### Daftar 9 Intent Resmi (PRD UC-5)
| Intent | Arti |
|---|---|
| `rekomendasi_menu` | Meminta rekomendasi menu/minuman terbaik |
| `tanya_promo` | Menanyakan promo/diskon aktif |
| `reservasi_baru` | Ingin membuat reservasi meja/ruangan baru |
| `cek_reservasi` | Mengecek status reservasi yang sudah ada |
| `ubah_reservasi` | Mengubah jadwal/cabang/jumlah tamu reservasi |
| `batal_reservasi` | Membatalkan reservasi |
| `tanya_jam` | Menanyakan jam buka/tutup/operasional |
| `tanya_lokasi` | Menanyakan alamat/lokasi/Google Maps cabang |
| `tanya_menu` | Menanyakan daftar menu, harga, atau ketersediaan item |
| `fallback` | Intent tidak dikenali (`is_fallback: true`) |

#### Daftar 4 Entity Dasar
| Entity | Tipe | Nilai / Format |
|---|---|---|
| `cabang` | `string \| null` | Salah satu dari `"kusumanegara"`, `"demangan"`, `"soragan"`, `"batikan"`, atau `null` |
| `tanggal` | `string \| null` | Format ISO `YYYY-MM-DD`, atau `null` |
| `jam` | `string \| null` | Format 24 jam `HH:MM`, atau `null` |
| `jumlah_orang` | `int \| null` | Bilangan bulat `>= 1`, atau `null` |

---

## 5. Panduan Integrasi & Batas Timeout/Fallback dari Sisi Laravel

1. **URL Service:** Gunakan `env('PYTHON_AI_SERVICE_URL', 'http://127.0.0.1:5000')`.
2. **Timeout HTTP:** Gunakan timeout singkat pada HTTP client Laravel (`Http::timeout(3)` atau maksimal `5` detik, `connectTimeout(2)`), agar UI chatbot (tugas 6.2) tetap responsif dan tidak menggantung worker PHP-FPM.
3. **Fallback Saat Service Tidak Tersedia (PRD §10 D7):**
   Jika request ke `/infer` gagal (connection refused, timeout, atau HTTP 5xx), atau jika `is_fallback === true`, Laravel **wajib** mengembalikan pesan fallback ramah berbahasa Indonesia dan meminta pelanggan mengulang pertanyaan atau memilih menu cepat (misal tombol rekomendasi menu, promo, reservasi, lokasi).
4. **Penyusunan Jawaban Final:** Service Python hanya mengembalikan `intent`, `confidence`, `is_fallback`, dan `entities`. Laravel yang mengambil data real-time dari MySQL (rekomendasi 3 menu terbaik dari forecasting + promo aktif, info cabang, jam operasional, status reservasi) untuk menyusun teks jawaban akhir ke widget chatbot.
