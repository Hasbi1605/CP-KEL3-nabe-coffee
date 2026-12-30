# Panduan Deployment VPS Ubuntu Hemat Memori (1 GiB RAM) — Nabe Coffee

Folder ini berisi template konfigurasi siap pakai untuk menjalankan seluruh stack Nabe Coffee (**Nginx + PHP-FPM + MySQL 8 + Queue Worker + FastAPI AI + Baileys WhatsApp**) langsung di peladen tanpa Docker pada **VPS Ubuntu 22.04/24.04 (termasuk AWS EC2 `t2.micro` / `t3.micro` 1 GiB RAM)**. Untuk server dengan RAM lebih lega, layanan latar belakang dapat pula dijalankan memakai unit **Systemd**.

## 1. Anggaran Memori (1 GiB RAM + 2 GiB Swap)

| Layanan | Estimasi RSS | Pengaturan Kunci |
|---|---:|---|
| MySQL 8 | ~160–200 MiB | `innodb_buffer_pool_size=128M`, `performance_schema=OFF` |
| PHP-FPM (`ondemand`) | ~90–140 MiB | `pm.max_children=3`, `memory_limit=128M` |
| Laravel Queue Worker | ~50–64 MiB | `queue:work --memory=64 --tries=3 --max-time=3600` |
| FastAPI + scikit-learn | ~140–180 MiB | `uvicorn --workers 1 --limit-max-requests 500` |
| Node.js Baileys | ~100–150 MiB | `NODE_OPTIONS="--max-old-space-size=160"` |
| Nginx + OS | ~80–120 MiB | Gzip + static caching |
| **Total Puncak** | **~620–850 MiB** | **Aman di 1 GiB RAM + 2 GiB Swap** |

## 2. Buat Swap 2 GiB (Wajib di 1 GiB RAM)

```bash
sudo fallocate -l 2G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
sudo sysctl vm.swappiness=20
```

## 3. Pasang Konfigurasi

1. Salin `mysql-lowmem.cnf` ke `/etc/mysql/mysql.conf.d/99-nabe-lowmem.cnf` → `sudo systemctl restart mysql`.
2. Terapkan nilai `php-fpm-pool.conf` pada `/etc/php/8.3/fpm/pool.d/www.conf` → `sudo systemctl restart php8.3-fpm`.
3. Salin `nginx-nabe-coffee.conf` ke `/etc/nginx/sites-available/nabe-coffee`, aktifkan symlink, dan pasang HTTPS dengan Certbot (`sudo certbot --nginx -d <domain>`).
4. Salin `supervisor-nabe-coffee.conf` ke `/etc/supervisor/conf.d/nabe-coffee.conf`, lalu jalankan:
   ```bash
   sudo supervisorctl reread && sudo supervisorctl update
   ```
5. Daftarkan cron scheduler Laravel (`crontab -u www-data -e`):
   ```cron
   * * * * * cd /var/www/nabe-coffee && php artisan schedule:run >> /dev/null 2>&1
   ```
6. Di `.env` produksi, pastikan:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=Asia/Jakarta`, dan `APP_URL=https://<domain-vps>` (harus cocok persis dengan host Nginx karena middleware `trustHosts`).
   - `LOG_STACK=daily` dan `SESSION_SECURE_COOKIE=true` (setelah HTTPS aktif).
   - `SEED_OWNER_EMAIL`, `SEED_OWNER_PASSWORD`, dan `SEED_BRANCH_ADMIN_PASSWORD` diisi sebelum menjalankan `php artisan db:seed --force` agar akun Owner & 4 Admin Cabang dibuat (login pertama otomatis membuka aktivasi 2FA Google Authenticator).
   - `WHATSAPP_GATEWAY_SECRET`, `WHATSAPP_WEBHOOK_SECRET`, dan `PYTHON_AI_SERVICE_SECRET` terisi nilai acak kuat (`openssl rand -hex 32`). Set `TELEGRAM_ENABLED=false` (cadangan) dan `TURNSTILE_ENABLED=false` bila belum mendaftarkan domain baru di Cloudflare Turnstile.
   - Jalankan `php artisan storage:link && php artisan config:cache && php artisan route:cache && php artisan view:cache`.
