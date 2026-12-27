<?php

namespace App\Services\WhatsApp\Bot;

use App\Models\Reservation;
use App\Notifications\ReservationNotificationMessage;
use App\Notifications\ReservationPriorityDetector;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Bentuk pesan bot di grup WhatsApp: kepala berbingkai, rincian bercabang, dan
 * petunjuk sebagai kutipan. Kode reservasi selalu berdiri di barisnya sendiri
 * supaya pesan yang dibalas admin bisa dikenali lagi (lihat ReservationPicker).
 */
class BotText
{
    private const LINE = '────────────────';

    /** Bingkai sengaja tanpa sisi kanan: huruf WhatsApp tidak sama lebar. */
    public static function header(string $title, ?string $subtitle = null, string $icon = '☕'): string
    {
        $lines = ['╭'.self::LINE, '│ '.$icon.' *'.$title.'*'];
        if (filled($subtitle)) {
            $lines[] = '│ '.$subtitle;
        }
        $lines[] = '╰'.self::LINE;

        return implode("\n", $lines);
    }

    /** @param  array<int, string|null>  $rows */
    public static function tree(array $rows): string
    {
        $rows = array_values(array_filter($rows, fn (?string $row): bool => filled($row)));
        $last = count($rows) - 1;

        return implode("\n", array_map(
            fn (string $row, int $index): string => ($index === $last ? '└ ' : '├ ').$row,
            $rows,
            array_keys($rows),
        ));
    }

    public static function hint(string $text): string
    {
        return '> '.$text;
    }

    /** Teks dari pelanggan: satu baris, tanpa kontak, dan tidak bisa mengubah format pesan. */
    public static function clean(?string $text, int $limit = 200): string
    {
        $text = ReservationNotificationMessage::sanitizeGroupText(Str::squish((string) $text));

        return Str::limit(str_replace(['*', '_', '~', '`'], '', $text), $limit);
    }

    public static function name(Reservation $reservation): string
    {
        return '*'.self::clean($reservation->contactName(), 60).'*';
    }

    /** Asal reservasi dari proposal acara, karena nama pemesannya sering bukan nama instansinya. */
    public static function proposal(Reservation $reservation): ?string
    {
        return $reservation->inquiry !== null
            ? 'Acara: '.implode(' · ', array_filter([self::clean($reservation->event_purpose, 80), self::clean($reservation->inquiry->organization, 60)])).' (dari proposal)'
            : null;
    }

    public static function branch(?string $name): string
    {
        $short = trim((string) preg_replace('/^Nabe Coffee\s*/i', '', (string) $name));

        return $short !== '' ? $short : ((string) $name ?: 'Nabe Coffee');
    }

    public static function date(Reservation $reservation, string $format = 'D, j M'): string
    {
        return $reservation->reservation_date?->copy()->locale('id')->translatedFormat($format) ?? '-';
    }

    /** Tanggal di kepala daftar. Tahunnya ditulis kalau bukan tahun ini. */
    public static function day(CarbonInterface $date, CarbonInterface $today): string
    {
        return $date->copy()->locale('id')->translatedFormat($date->isSameYear($today) ? 'D, j M' : 'D, j M Y');
    }

    public static function start(Reservation $reservation): string
    {
        return $reservation->capacitySlot ? str_replace(':', '.', substr((string) $reservation->capacitySlot->start_time, 0, 5)) : '-';
    }

    public static function range(Reservation $reservation): string
    {
        if ($reservation->capacitySlot === null) {
            return '-';
        }

        return self::start($reservation).'–'.str_replace(':', '.', substr((string) $reservation->capacitySlot->end_time, 0, 5)).' WIB';
    }

    public static function rupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    /** @param  array<string, mixed>  $context */
    public static function priority(Reservation $reservation, array $context = []): string
    {
        return ReservationPriorityDetector::isHighPriority($reservation, $context) ? ' ⚡' : '';
    }

    /**
     * Satu baris daftar bernomor. Nomornya dipakai admin untuk memilih.
     *
     * @param  array<int, string|null>  $details
     */
    public static function item(int $number, string $headline, array $details, string $code): string
    {
        return "*{$number}.* {$headline}\n".self::tree([...$details, $code]);
    }
}
