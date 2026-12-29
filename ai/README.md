# Nabe Coffee — Python AI Service

Service AI (NLP chatbot, forecasting menu & skor risiko no-show) berbasis
**FastAPI + Uvicorn (1 worker) + Pydantic v2 + scikit-learn**, dirancang ringan
untuk server AWS EC2 Free Tier (1 GiB RAM).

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

Install dependensi (gunakan `requirements.lock` di produksi agar versi terkunci deterministik):

```bash
pip install --require-hashes -r requirements.lock
```

---

## 2. Menjalankan Service

Sesuai `.env.example` (`PYTHON_AI_SERVICE_URL=http://127.0.0.1:5000`) dan batasan memori EC2 1 GiB (PRD §10 D7), jalankan dengan **1 worker** dan pasang `AI_SERVICE_SECRET` (wajib sama dengan `PYTHON_AI_SERVICE_SECRET` di Laravel; tanpa secret endpoint selain `/health` mengembalikan `503`):

```bash
AI_SERVICE_SECRET="<secret-32-byte>" uvicorn app.main:app --host 127.0.0.1 --port 5000 --workers 1
```

Khusus pengembangan lokal tanpa secret, set `AI_ALLOW_UNAUTHENTICATED=true` secara eksplisit. Dokumentasi Swagger (`/docs`) nonaktif secara default (aktifkan hanya di lokal lewat `AI_DOCS_ENABLED=true`).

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

---

## 6. Forecasting Menu Terbaik — `POST /forecast` (tugas 6.3)

Moving average + exponential smoothing per menu per cabang (PRD §6).
Laravel mengirim menu cabang dan histori harian agregat; service
mengembalikan ranking 5 teratas, label Terlaris, dan saran stok.

**Request Body (`application/json`):**
```json
{
  "branch_id": 1,
  "horizon_days": 7,
  "menus": [
    {"menu_id": 3, "is_best_seller": true},
    {"menu_id": 5, "is_best_seller": false}
  ],
  "history": [
    {"menu_id": 3, "date": "2026-11-24", "quantity": 12},
    {"menu_id": 3, "date": "2026-11-25", "quantity": 9}
  ]
}
```

Aturan validasi: `branch_id` int > 0; `horizon_days` 1–30 (default 7);
`quantity` ≥ 0; `date` format `YYYY-MM-DD`. `menus` dan `history` boleh
kosong (cold start, bukan error).

**Response `200 OK`:**
```json
{
  "branch_id": 1,
  "cold_start": false,
  "method": "moving_average+exponential_smoothing",
  "horizon_days": 7,
  "ranking": [
    {
      "rank": 1,
      "menu_id": 3,
      "score": 10.5,
      "forecast_next_period": 73.5,
      "is_best_seller": true,
      "label": "Terlaris",
      "suggested_stock": 81
    }
  ]
}
```

Metode: per menu, `score = 0.5 × MA(7 hari) + 0.5 × ES(α=0.3)` (perkiraan
terjual per hari). Menu butuh ≥ 3 titik harian dalam 30 hari terakhir untuk
mendapat skor; di bawah itu menu tersebut cold start (`score: null`).
`suggested_stock = ceil(score × horizon_days × 1.1)`. Saat cold start
penuh (`cold_start: true`), label Terlaris berasal dari menu
`is_best_seller` input admin. Saran stok hanya rekomendasi — tidak ada
perubahan data menu otomatis.

**Fallback Laravel:** bila service tidak tersedia, Laravel memakai cold
start lokal dari `is_best_seller` (lihat `MenuForecastService`).

---

## 7. Skor Risiko No-Show — `POST /no-show-score` (tugas 6.3)

Logistic Regression dari fitur anonim reservasi (PRD §6). Bila data latih
belum cukup (kurang dari 30 baris atau kurang dari 5 tiap kelas), dipakai
skor prior heuristic — selalu valid 0–1 dan tidak pernah error.

**Request Body (`application/json`):**
```json
{
  "features": {
    "guest_count": 4,
    "is_large_group": false,
    "lead_days": 3,
    "hour": 19,
    "customer_completed_count": 2,
    "customer_canceled_count": 0,
    "has_down_payment": false
  },
  "training": [
    {
      "guest_count": 12,
      "is_large_group": true,
      "lead_days": 1,
      "hour": 19,
      "customer_completed_count": 0,
      "customer_canceled_count": 2,
      "has_down_payment": false,
      "label": 1
    }
  ]
}
```

Fitur sepenuhnya anonim (hitungan dan angka saja; tanpa nama, telepon, atau
email). Label latih: `1` = no-show (proxy: reservasi `canceled`),
`0` = hadir (proxy: `completed`). `training` boleh kosong.

**Response `200 OK`:**
```json
{
  "score": 0.15,
  "risk_label": "rendah",
  "model": "prior",
  "trained_rows": 0
}
```

Label risiko: skor `< 0.30` → `rendah`; `0.30–0.60` → `sedang`;
`> 0.60` → `tinggi`. `model` bernilai `logistic_regression` bila latih
mencukupi, `prior` bila cold start.

**Fallback Laravel:** bila service tidak tersedia, Laravel mengembalikan
skor `null` (skor no-show kosong, PRD §10 D7).

Detail lengkap kontrak, ambang minimum data, dan jalan naik ke model
time-series setelah > 100 transaksi: lihat
[`docs/forecasting-no-show.md`](../docs/forecasting-no-show.md).
