<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pengingat H-1 lewat email (tugas 7.3): setiap pagi cari reservasi
// confirmed untuk besok dan kirim pengingatnya.
Schedule::command('app:send-h1-reminders')->dailyAt('07:00')->timezone('Asia/Jakarta')->withoutOverlapping();

// Ringkasan jadwal reservasi harian ke email admin cabang (08.00 WIB).
Schedule::command('app:send-daily-digest')->dailyAt('08:00')->timezone('Asia/Jakarta')->withoutOverlapping();

// Eskalasi reservasi prioritas tinggi yang belum dikonfirmasi > 15 menit (tugas 7.1, BR-9).
Schedule::command('app:escalate-unconfirmed-reservations')->everyMinute()->withoutOverlapping();

// Lepaskan kuota dari reservasi Pending tanpa pembayaran yang kedaluwarsa.
Schedule::command('app:expire-stale-reservations')->everyFifteenMinutes()->withoutOverlapping();

// Sinkronisasi ranking forecasting menu harian (tugas 6.3).
Schedule::command('ai:forecast --horizon=7')->dailyAt('06:30')->timezone('Asia/Jakarta')->withoutOverlapping();
