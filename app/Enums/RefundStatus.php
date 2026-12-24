<?php

namespace App\Enums;

/** Nasib uang yang sudah diterima setelah reservasinya batal. */
enum RefundStatus: string
{
    case Refunded = 'refunded';
    case Forfeited = 'forfeited';

    public function label(): string
    {
        return match ($this) {
            self::Refunded => 'Sudah dikembalikan',
            self::Forfeited => 'Hangus',
        };
    }
}
