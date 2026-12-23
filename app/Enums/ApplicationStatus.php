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
}
