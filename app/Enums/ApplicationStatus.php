<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case New = 'new';
    case Reviewed = 'reviewed';
    case Interview = 'interview';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Baru',
            self::Reviewed => 'Ditinjau',
            self::Interview => 'Wawancara',
            self::Accepted => 'Diterima',
            self::Rejected => 'Ditolak',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::New => 'gold',
            self::Reviewed => 'sky',
            self::Interview => 'primary',
            self::Accepted => 'sage',
            self::Rejected => 'grey',
        };
    }

    /** Kata-kata untuk pengirim di halaman cek status. */
    public function publicLabel(): string
    {
        return match ($this) {
            self::New => 'Lamaran terkirim',
            self::Reviewed => 'Sudah kami baca',
            self::Interview => 'Tahap wawancara',
            self::Accepted => 'Kamu diterima',
            self::Rejected => 'Belum bisa kami lanjutkan kali ini',
        };
    }

    public function publicStamp(): ?string
    {
        return match ($this) {
            self::New => 'Terkirim',
            self::Reviewed => 'Dibaca',
            self::Interview => 'Wawancara',
            self::Accepted => 'Diterima',
            self::Rejected => null,
        };
    }

    public function publicNext(): string
    {
        return match ($this) {
            self::New => 'Tim Nabe akan membaca lamaran dan CV-mu.',
            self::Reviewed => 'Kalau cocok, kamu dihubungi lewat WhatsApp atau email untuk wawancara.',
            self::Interview => 'Tunggu kabar jadwal dari tim Nabe lewat WhatsApp atau email.',
            self::Accepted => 'Tim Nabe akan menghubungimu untuk membicarakan tanggal mulai.',
            self::Rejected => 'Terima kasih sudah melamar. Kamu boleh mencoba lagi di lowongan lain.',
        };
    }
}
