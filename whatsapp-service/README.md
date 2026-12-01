# Nabe WhatsApp Service (Baileys)

Service Node.js terpisah sebagai gateway WhatsApp pelanggan Nabe Coffee
(tugas 7.3). Laravel memanggil service ini lewat HTTP; service ini TIDAK
pernah dipanggil balik ke Laravel.

Dokumentasi lengkap (pairing QR, session, logout/recovery, fallback
`wa.me`, risiko Baileys): [docs/whatsapp-baileys.md](../docs/whatsapp-baileys.md).

## Menjalankan

```bash
cd whatsapp-service
npm install
BAILEYS_ENABLED=true PORT=3001 node server.js
# atau: npm start (dengan BAILEYS_ENABLED=true di environment)
```

Tanpa `BAILEYS_ENABLED=true`, service berjalan dalam mode nonaktif:
endpoint `/health` menjawab `connected: false` dan `/send` menjawab
`503 gateway_not_connected`. Mode ini dipakai untuk pengembangan dan test.

## Endpoint

- `GET /health` — `{ ok, enabled, connected }`
- `GET /status` — `{ ok, enabled, connected, phone }`
- `POST /send` — body JSON `{ "to": "62812...", "message": "..." }`,
  berhasil: `{ ok: true, messageId }`; gagal: `{ ok: false, error }`.

## Session

Session Baileys tersimpan di `whatsapp-service/auth_info/` (dibuat otomatis
saat pairing pertama). Folder itu masuk `.gitignore` — jangan pernah
commit isinya. Pairing pertama menampilkan kode QR di terminal.

## Test

```bash
npm test
```

Test memakai gateway palsu / nonaktif — tidak ada pesan yang dikirim
ke nomor asli.
