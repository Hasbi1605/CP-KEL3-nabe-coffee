<?php

namespace Tests\Unit;

use App\Services\WhatsApp\Bot\DateReader;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Hari ini di tes ini: Minggu, 27 Desember 2026. */
class DateReaderTest extends TestCase
{
    /** @return list<array{0: string, 1: string, 2: string}> */
    public static function dates(): array
    {
        return [
            ['28 des', '2026-12-28', ''],
            ['demangan 28 Desember?', '2026-12-28', 'demangan'],
            ['tgl 28 des 2026 soragan', '2026-12-28', 'soragan'],
            ['28/12', '2026-12-28', ''],
            ['3-1-27', '2027-01-03', ''],
            ['3 jan', '2027-01-03', ''],
            ['20 des', '2026-12-20', ''],
            ['tanggal 28', '2026-12-28', ''],
            ['tgl 3', '2027-01-03', ''],
            ['hari ini', '2026-12-27', ''],
            ['kemarin', '2026-12-26', ''],
            ['lusa demangan', '2026-12-29', 'demangan'],
            ['minggu', '2026-12-27', ''],
            ['hari jumat', '2027-01-01', ''],
            ['sabtu rame banget', '2027-01-02', 'rame banget'],
        ];
    }

    #[DataProvider('dates')]
    public function test_tanggal_terbaca(string $text, string $date, string $rest): void
    {
        $read = DateReader::read($text, Carbon::parse('2026-12-27 09:00', 'Asia/Jakarta'));

        $this->assertSame([$date, $rest], [$read['date']?->toDateString(), $read['rest']]);
    }

    public function test_tanggal_yang_tidak_ada_dan_teks_tanpa_tanggal(): void
    {
        $today = Carbon::parse('2027-01-31 09:00', 'Asia/Jakarta');

        foreach (['31 feb', '30/2', 'tgl 32', '5/13'] as $text) {
            $read = DateReader::read($text, $today);
            $this->assertNotNull($read, $text);
            $this->assertNull($read['date'], $text);
        }

        foreach (['demangan', '2 orang', '28', '0003', 'desi', ''] as $text) {
            $this->assertNull(DateReader::read($text, $today), $text);
        }

        $this->assertSame('2027-03-30', DateReader::read('tgl 30', $today)['date']->toDateString());
    }
}
