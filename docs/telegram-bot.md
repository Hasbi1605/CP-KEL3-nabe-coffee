# Perintah Bot Telegram Cabang (7.2)

> **Cadangan, tidak aktif.** Sejak 29 Des 2026 kanal yang berjalan hanya grup
> WhatsApp admin (`docs/whatsapp-baileys.md`) dan email (PRD D9). Panduan ini
> dipakai hanya bila Telegram suatu saat dinyalakan lagi. Selama
> `TELEGRAM_ENABLED=false`, notifikasi Telegram dilewati tanpa dicatat di log.

Admin Cabang dapat membaca dan mengubah reservasi cabangnya dari grup
Telegram yang terdaftar tanpa membuka dashboard web. Fondasi pengiriman
dan pencatatan memakai dispatcher 7.1; perintah bot tidak membuat jalur
WhatsApp baru.

## Perintah

| Perintah | Fungsi |
|---|---|
| `/hariini` | Daftar reservasi hari ini untuk cabang chat tersebut, urut berdasarkan jam slot. |
| `/konfirmasi <kode reservasi>` | Mengubah reservasi cabang tersebut menjadi `confirmed`. ID numerik internal juga diterima, tetapi kode reservasi adalah pengenal yang ditampilkan bot. |
| `/batal <kode reservasi>` | Mengubah reservasi cabang tersebut menjadi `canceled`. |

Perintah lain dijawab: **“Perintah tidak dikenali. Gunakan /hariini,
/konfirmasi <kode reservasi>, atau /batal <kode reservasi>.”**

## Keamanan cabang

- Chat dicocokkan dengan `branches.telegram_chat_id`; fallback konfigurasi
  `TELEGRAM_BRANCH_<id>_CHAT_ID` di environment hanya dipakai bila kolom
  cabang belum terisi.
- Chat yang tidak terdaftar tidak dibalas dan tidak dapat membaca atau
  mengubah reservasi.
- Kode/ID reservasi selalu dicari dengan batasan `branch_id` yang sama.
  Reservasi cabang lain dijawab tidak ditemukan dan tidak diubah.
- Transisi mengikuti state machine reservasi. Status terminal tidak dapat
  dibuka kembali dari bot.
- Konfirmasi bot memicu antrean e-tiket WhatsApp yang sama seperti
  konfirmasi dashboard web; kegagalan antrean tidak membatalkan konfirmasi.
- Perubahan dari bot memicu dispatcher notifikasi internal 7.1 sehingga
  tercatat di `notification_logs`.

## Webhook

Endpoint:

```text
POST /telegram/webhook
```

Isi `TELEGRAM_WEBHOOK_SECRET` di environment server, lalu daftarkan secret
yang sama saat memanggil `setWebhook` Telegram. Header
`X-Telegram-Bot-Api-Secret-Token` yang tidak cocok ditolak 403.

Contoh pendaftaran (jalankan dari tempat aman; jangan commit token):

```bash
curl -X POST "https://api.telegram.org/bot<TOKEN>/setWebhook" \
  -d "url=https://contoh-domain-anda/telegram/webhook" \
  -d "secret_token=<TELEGRAM_WEBHOOK_SECRET>"
```

Aktifkan `TELEGRAM_ENABLED=true` dan isi `TELEGRAM_BOT_TOKEN` hanya di
environment server. Token dan secret tidak boleh masuk repository.
