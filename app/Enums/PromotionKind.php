<?php

namespace App\Enums;

enum PromotionKind: string
{
    case Info = 'info';
    case Bundle = 'bundle';
    case Discount = 'discount';

    public function label(): string
    {
        return match ($this) {
            self::Info => 'Info saja',
            self::Bundle => 'Paket',
            self::Discount => 'Diskon',
        };
    }
}
