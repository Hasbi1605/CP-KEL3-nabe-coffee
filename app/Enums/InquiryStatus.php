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
}
