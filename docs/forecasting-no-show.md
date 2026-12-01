# Forecasting Menu & Skor No-Show (Tugas 6.3)

Dokumen desain dan kontrak API untuk modul AI forecasting menu terbaik dan skor
risiko no-show. Implementasi ada di service Python yang sama dengan tugas 6.1
(`ai/`, FastAPI) dan client Laravel di `app/Services/Ai/`.

Referensi: PRD §6, UC-8, BR-4, §10 D7. Issue #35.

---

## 1. Prinsip

- **Laravel tetap sumber data.** Service Python tidak mengakses MySQL secara
  langsung (PRD §10 D7). Laravel mengirim data agregat/anonim lewat HTTP dan
  menerima hasil. Bila service tidak tersedia, Laravel memakai fallback
  (label Terlaris dari admin, skor no-show kosong).
- **Tanpa data pribadi.** Payload ke Python hanya berisi angka dan ID anonim
  (`menu_id`, `branch_id`, jumlah, tanggal). Nama, telepon, dan email pelanggan
  tidak pernah dikirim untuk training maupun output.
- **Cold start adalah kondisi normal, bukan error.** Sebelum histori order
  cukup, label Terlaris berasal dari input admin (`menus.is_best_seller`) dan
  skor no-show memakai prior heuristic. Data kosong tidak boleh error.
- **Tidak ada keputusan stok otomatis.** Saran stok hanya berupa angka
  rekomendasi di output; tidak ada perubahan data menu tanpa persetujuan Owner.
- **Tidak ada dashboard di tugas ini** (itu tugas 6.4) dan **tidak ada perubahan
  logika H-1 di 7.3** — H-1 tetap memakai proxy rombongan ≥ 10 tamu sampai
  integrasi terpisah. Tugas ini hanya menyediakan skornya.

## 2. Keadaan data saat tugas ini dikerjakan (1 Des 2026)

- Tabel `reservation_items` (pre-order, 5.1) dan `payments` (DP, 5.2) **belum
  ada di `main`** — issue #31 (5.2) masih OPEN dan 5.1 belum dikerjakan.
  Akibatnya **tidak ada histori order per menu** yang bisa diagregasi Laravel
  hari ini.
- Yang tersedia: `menus` (sudah punya kolom `is_best_seller`), `reservations`
  (`customer_id`, `branch_id`, `capacity_slot_id`, `reservation_code`,
  `guest_count`, `status`, `reservation_date`, `created_at`), `customers`
  (hanya dipakai untuk menghitung riwayat, bukan dikirim), `capacity_slots`
  (`start_time` untuk jam reservasi).
- Karena itu endpoint forecasting dirancang menerima histori sebagai payload
  (siap dipakai saat 5.1 mendarat), dan hari ini selalu berjalan dalam mode
  cold start. Endpoint no-show memakai fitur yang tersedia hari ini; fitur
  `has_down_payment` dipertahankan di kontrak dengan nilai default `false`
  sampai tabel pembayaran ada.

## 3. Keputusan penyimpanan: hasil TIDAK disimpan di database

Tidak ada migration `forecast_results` / `no_show_scores` di tugas ini, dan
tidak ada model `ForecastResult` / `NoShowScore`, meskipun AGENTS.md §7
mencantumkan keduanya sebagai entitas rencana. Alasannya:

1. Hasil dihitung on-demand lewat HTTP dan murah dihitung ulang (data masih
   kecil); menyimpan justru menimbulkan data basi yang harus dijaga
   kesegarannya.
2. Histori order masih kosong, jadi yang tersimpan hari ini hanya snapshot
   cold start — tidak ada nilai tambah.
3. Konsumen hasil (dashboard 6.4, chatbot 6.2) memakai kontrak HTTP yang sama;
   penyimpanan bisa ditambah nanti tanpa mengubah kontrak.
4. Skema hasil adalah ranah Database (PIC Galih); menambahkannya sekarang
   tanpa kebutuhan nyata melanggar prinsip perubahan minimal.

**Pemicu untuk menambah penyimpanan nanti:** setelah 5.1 mendarat dan
transaksi > 100, bila 6.4 butuh caching hasil (mis. refresh per jam), buat
migration baru + model + job refresh — bukan di tugas ini.

## 4. Kontrak API — Forecasting (`POST /forecast`)

Service: `POST {PYTHON_AI_SERVICE_URL}/forecast`.

### Request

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

| Field | Aturan |
|---|---|
| `branch_id` | int > 0, wajib. |
| `horizon_days` | int 1–30, default 7. Jangka saran stok. |
| `menus` | Daftar menu cabang (boleh kosong → ranking kosong, `cold_start: true`). |
| `history` | Titik harian per menu; `quantity` ≥ 0; `date` format `YYYY-MM-DD`. Boleh kosong. |

### Metode

Per menu per cabang, dari deret harian (diurutkan tanggal, 30 hari terakhir):

- **Moving average (MA):** rata-rata `quantity` 7 hari terakhir (`ma_window = 7`).
- **Exponential smoothing (ES):** `s_t = α·x_t + (1−α)·s_{t−1}`, `α = 0.3`,
  dimulai dari titik pertama.
- **Skor harian:** `score = 0.5·MA + 0.5·ES` (perkiraan jumlah terjual per hari).
- **Ambang minimum:** menu butuh ≥ 3 titik harian (`MIN_HISTORY_DAYS = 3`)
  dalam 30 hari terakhir untuk mendapat skor. Di bawah itu menu tersebut
  cold start (skor `null`).

### Response

```json
{
  "branch_id": 1,
  "cold_start": true,
  "method": "moving_average+exponential_smoothing",
  "horizon_days": 7,
  "ranking": [
    {
      "rank": 1,
      "menu_id": 3,
      "score": null,
      "forecast_next_period": null,
      "is_best_seller": true,
      "label": "Terlaris",
      "suggested_stock": null
    }
  ]
}
```

- `ranking`: maksimal 5 teratas (`TOP_N = 5`). Menu ber-skor diurutkan skor
  menurun; menu tanpa skor (cold start) diurutkan setelahnya dengan
  `is_best_seller` dulu lalu `menu_id`.
- `label: "Terlaris"` untuk peringkat 1 saat ada skor; saat cold start,
  semua menu `is_best_seller` (maks. 5) mendapat label Terlaris.
- `forecast_next_period = round(score × horizon_days, 2)` bila ada skor.
- `suggested_stock = ceil(score × horizon_days × 1.1)` bila ada skor
  (faktor pengaman 10%), bila tidak `null`.
- `cold_start: true` bila tidak ada satu pun menu ber-skor.

## 5. Kontrak API — Skor No-Show (`POST /no-show-score`)

Service: `POST {PYTHON_AI_SERVICE_URL}/no-show-score`.

### Request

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

| Fitur | Arti |
|---|---|
| `guest_count` | Jumlah tamu reservasi (≥ 1). |
| `is_large_group` | `guest_count ≥ 10` (BR-4). |
| `lead_days` | Jarak hari `reservation_date − created_at` (≥ 0). |
| `hour` | Jam mulai slot (`capacity_slot.start_time`, 0–23) atau `null` bila tidak ada slot. |
| `customer_completed_count` | Jumlah reservasi `completed` pelanggan yang sama (anonim, hanya hitungan). |
| `customer_canceled_count` | Jumlah reservasi `canceled` pelanggan yang sama. |
| `has_down_payment` | Apakah ada DP (default `false`; belum ada tabel pembayaran). |
| `training[].label` | `1` = no-show (proxy: reservasi `canceled`), `0` = hadir (`completed`). Status `pending`/`confirmed`/`rescheduled` tidak dipakai sebagai label karena hasilnya belum diketahui. |

### Metode

- **Bila data latih cukup** — `≥ 30` baris (`MIN_TRAINING_ROWS = 30`) dengan
  minimal 5 tiap kelas (`MIN_CLASS_COUNT = 5`) — fit
  `LogisticRegression` (scikit-learn, sama dengan chatbot 6.1) dengan
  `StandardScaler`, lalu skor = probabilitas kelas 1. Model di-fit per
  request dari payload (stateless, tanpa artefak model yang disimpan);
  cocok untuk volume data saat ini.
- **Bila tidak cukup** — skor prior heuristic (deterministik, selalu valid
  0–1):

  ```
  skor = 0.15
       + 0.10 bila rombongan besar
       + 0.05 bila lead_days > 14
       + 0.10 bila customer_canceled_count >= 2
       - 0.05 bila customer_completed_count >= 3
  skor = clamp(skor, 0.02, 0.85)
  ```

- **Label risiko:** skor `< 0.30` → `rendah`; `0.30–0.60` → `sedang`;
  `> 0.60` → `tinggi`.

### Response

```json
{
  "score": 0.15,
  "risk_label": "rendah",
  "model": "prior",
  "trained_rows": 0
}
```

- `score` selalu dalam `0–1`. `model` bernilai `logistic_regression` atau
  `prior`. `trained_rows` = jumlah baris latih yang dipakai (0 bila prior).

## 6. Sisi Laravel

- `app/Services/Ai/AiServiceClient.php` — client HTTP generik ke service AI:
  URL dari `config('services.ai.url')`, `connect_timeout`/`timeout` dari
  config yang sama (sama seperti client chatbot 6.1). Gagal aman: URL kosong,
  timeout, atau HTTP non-2xx mengembalikan `null` — tidak pernah melempar
  exception ke alur utama.
- `app/Services/Ai/MenuForecastService.php` — agregasi untuk satu cabang:
  menu aktif + histori (hari ini kosong karena 5.1 belum ada; method
  `historyForBranch()` disiapkan untuk `reservation_items` nanti), panggil
  `POST /forecast`, fallback cold start lokal (`is_best_seller`) bila service
  tidak tersedia.
- `app/Services/Ai/NoShowScoreService.php` — susun fitur anonim dari satu
  `Reservation` (hitungan riwayat pelanggan via query, jam dari
  `capacitySlot.start_time`, tanpa nama/telepon), panggil
  `POST /no-show-score` (tanpa `training` — training per request hanya
  dipakai lewat payload manual/test; integrasi training dari data Laravel
  menunggu histori label cukup), fallback `null` bila service tidak tersedia
  (sesuai PRD §10 D7: skor no-show kosong).
- `php artisan ai:forecast {--branch=} {--horizon=7}` — command untuk
  memeriksa ranking satu cabang (atau semua cabang) dari terminal; output
  JSON. Dipakai verifikasi manual dan nanti oleh 6.4.
- Tidak ada perubahan pada logika H-1 (7.3), chatbot (6.1/6.2), atau model
  yang sudah ada. Tidak ada migration baru — kolom `is_best_seller` sudah
  ada di `menus`.

## 7. Asumsi data minimum & jalan naik (upgrade path)

| Tahap | Syarat | Perilaku |
|---|---|---|
| Cold start | Histori < 3 titik/menu; latih no-show < 30 baris | Terlaris dari `is_best_seller`; skor no-show dari prior. |
| Forecasting aktif | ≥ 3 titik harian per menu dalam 30 hari | MA + ES, ranking 5 teratas, saran stok. |
| No-show terlatih | ≥ 30 baris label, ≥ 5 tiap kelas | Logistic Regression per request. |
| Time-series | > 100 transaksi (PRD §6) | Naik ke model time-series (mis. ARIMA/Prophet) — di luar tugas ini; kontrak I/O tidak berubah. |

## 8. Pengujian

- Python (`ai/tests/test_forecasting.py`, `ai/tests/test_no_show.py`):
  ranking, cold start, data kosong, skor selalu 0–1, label risiko, prior
  vs model terlatih, validasi input (422).
- Laravel (`tests/Feature/AiForecastTest.php`,
  `tests/Feature/AiNoShowScoreTest.php`): kontrak HTTP (via `Http::fake`),
  agregasi anonim (payload tidak berisi nama/telepon), cold start saat
  service mati, service down → skor `null`, command `ai:forecast`.
