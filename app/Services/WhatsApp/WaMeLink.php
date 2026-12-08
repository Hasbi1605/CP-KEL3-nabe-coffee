<?php

namespace App\Services\WhatsApp;

class WaMeLink
{
    /**
     * Normalisasi nomor HP Indonesia ke format internasional tanpa tanda
     * plus: 0812... / 812... menjadi 62812..., 62... dibiarkan.
     * Karakter non-digit dibuang. Nomor kosong tetap kosong.
     */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }

    /**
     * Tautan wa.me untuk pengiriman manual bila gateway tidak aktif.
     * Mengembalikan string kosong bila nomor tidak bisa dinormalisasi.
     */
    public static function url(string $phone, string $message): string
    {
        $to = self::normalizePhone($phone);

        if ($to === '') {
            return '';
        }

        return 'https://wa.me/'.$to.'?text='.rawurlencode($message);
    }
}
