<?php

namespace App\Enums;

enum InquiryStatus: string
{
    case New = 'new';
    case Discussing = 'discussing';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Baru',
            self::Discussing => 'Dibahas',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
        };
    }

    /** Varian <x-badge>. */
    public function badge(): string
    {
        return match ($this) {
            self::New => 'gold',
            self::Discussing => 'sky',
            self::Approved => 'sage',
            self::Rejected => 'grey',
        };
    }

    /** Kata-kata untuk pengirim di halaman cek status. */
    public function publicLabel(): string
    {
        return match ($this) {
            self::New => 'Pengajuan terkirim',
            self::Discussing => 'Sedang kami bahas',
            self::Approved => 'Pengajuanmu disetujui',
            self::Rejected => 'Belum bisa kami lanjutkan kali ini',
        };
    }

    public function publicStamp(): ?string
    {
        return match ($this) {
            self::New => 'Terkirim',
            self::Discussing => 'Dibahas',
            self::Approved => 'Disetujui',
            self::Rejected => null,
        };
    }

    public function publicNext(): string
    {
        return match ($this) {
            self::New => 'Tim Nabe akan membacanya, lalu membalas lewat WhatsApp atau email.',
            self::Discussing => 'Kalau ada yang perlu dipastikan, kami menghubungimu.',
            self::Approved => 'Tim Nabe akan menghubungimu untuk langkah berikutnya.',
            self::Rejected => 'Terima kasih sudah mengajukan. Semoga ada kesempatan lain.',
        };
    }
}
