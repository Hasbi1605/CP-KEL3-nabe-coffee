<?php

namespace App\Services\WhatsApp\Bot;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Membaca tanggal yang ditulis admin: "28 des", "tgl 3", "3/1", "sabtu", "lusa", atau "kemarin". */
final class DateReader
{
    private const MONTHS = [
        1 => ['jan', 'januari'], 2 => ['feb', 'februari', 'pebruari'], 3 => ['mar', 'maret'], 4 => ['apr', 'april'],
        5 => ['mei'], 6 => ['jun', 'juni'], 7 => ['jul', 'juli'], 8 => ['agu', 'agt', 'ags', 'agustus'],
        9 => ['sep', 'sept', 'september'], 10 => ['okt', 'oktober'], 11 => ['nov', 'nop', 'november'], 12 => ['des', 'desember'],
    ];

    private const DAYS = ['minggu' => 0, 'senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4, 'jumat' => 5, "jum'at" => 5, 'sabtu' => 6];

    private const NEARBY = ['hari ini' => 0, 'besok' => 1, 'bsk' => 1, 'lusa' => 2, 'kemarin' => -1, 'kemaren' => -1, 'kmrn' => -1];

    /**
     * @return array{date: Carbon|null, asked: string, rest: string}|null null kalau tidak menyebut tanggal; date null kalau tanggalnya tidak ada
     */
    public static function read(string $text, CarbonInterface $today): ?array
    {
        $text = Str::squish((string) preg_replace('/[.,!?]+(?=\s|$)/u', ' ', mb_strtolower($text)));
        $today = Carbon::parse($today->toDateString(), $today->getTimezone());
        $months = collect(self::MONTHS)->flatMap(fn (array $names, int $month): array => array_fill_keys($names, $month))->all();
        $either = fn (array $words): string => '('.implode('|', array_map(fn (string $word): string => preg_quote($word, '/'), array_keys($words))).')';
        $on = '(?:(?:tanggal|tgl)\s+)?';

        $readers = [
            $either(self::NEARBY) => fn (array $m): Carbon => $today->copy()->addDays(self::NEARBY[$m[1]]),
            $on.'(\d{1,2})\s*'.$either($months).'(?:\s+(\d{4}))?' => fn (array $m): ?Carbon => self::on($today, (int) $m[1], $months[$m[2]], $m[3] ?? ''),
            $on.'(\d{1,2})[\/-](\d{1,2})(?:[\/-](\d{4}|\d{2}))?' => fn (array $m): ?Carbon => self::on($today, (int) $m[1], (int) $m[2], $m[3] ?? ''),
            '(?:tanggal|tgl)\s+(\d{1,2})' => fn (array $m): ?Carbon => self::nextDayOfMonth($today, (int) $m[1]),
            '(?:hari\s+)?'.$either(self::DAYS) => fn (array $m): Carbon => $today->copy()->addDays((self::DAYS[$m[1]] - $today->dayOfWeek + 7) % 7),
        ];

        foreach ($readers as $pattern => $reader) {
            if (preg_match('/(?<!\S)'.$pattern.'(?!\S)/u', $text, $found) === 1) {
                return ['date' => $reader($found), 'asked' => $found[0], 'rest' => Str::squish(Str::replaceFirst($found[0], ' ', $text))];
            }
        }

        return null;
    }

    /** Tanpa tahun, dipilih yang terdekat: "3 jan" di bulan Desember berarti Januari tahun depan. */
    private static function on(Carbon $today, int $day, int $month, string $year): ?Carbon
    {
        $wanted = $year === '' ? $today->year : (int) (strlen($year) === 2 ? '20'.$year : $year);
        if (! checkdate($month, $day, $wanted)) {
            return null;
        }

        $date = $today->copy()->setDate($wanted, $month, $day);

        return $year === '' && $date->lt($today->copy()->subMonths(6)) ? $date->addYear() : $date;
    }

    /** "tgl 3" berarti tanggal 3 berikutnya, dan bulan yang tidak punya tanggal itu dilewati. */
    private static function nextDayOfMonth(Carbon $today, int $day): ?Carbon
    {
        for ($ahead = 0; $ahead <= 2; $ahead++) {
            $month = $today->copy()->startOfMonth()->addMonths($ahead);
            if (checkdate($month->month, $day, $month->year) && $month->setDay($day)->gte($today)) {
                return $month;
            }
        }

        return null;
    }
}
