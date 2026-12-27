<?php

namespace App\Services\WhatsApp\Bot;

/**
 * Membaca perintah admin dari bahasa sehari-hari: tanpa "/", dengan kata sopan
 * di depannya, dan tetap terbaca walau salah ketik.
 *
 * Grup ini juga dipakai mengobrol, jadi parser hanya menebak kata pertamanya.
 * Pemanggil yang memutuskan apakah sisanya masuk akal, dan diam kalau tidak.
 */
class CommandParser
{
    private const WORDS = [
        BotCommand::TODAY => ['hariini', 'hari-ini', 'today'],
        BotCommand::TOMORROW => ['besok', 'bsk', 'besuk'],
        BotCommand::PENDING => ['pending', 'antrean', 'antrian'],
        BotCommand::RESERVATIONS => ['reservasi', 'booking', 'jadwal'],
        BotCommand::UNFINISHED => ['belumberes'],
        BotCommand::QUOTA => ['kuota', 'slot'],
        BotCommand::DETAIL => ['detail', 'detil', 'rincian'],
        BotCommand::CONFIRM => ['konfirmasi', 'konfirm', 'confirm', 'approve', 'acc', 'terima', 'setujui'],
        BotCommand::CANCEL => ['batal', 'batalkan', 'batalin', 'cancel', 'tolak', 'reject'],
        BotCommand::CHECK_IN => ['checkin', 'check-in', 'cekin', 'hadir', 'datang', 'selesai'],
        BotCommand::NO_SHOW => ['tidakdatang'],
        BotCommand::DOWN_PAYMENT => ['dp'],
        BotCommand::PAID => ['lunas'],
        BotCommand::APPLICATIONS => ['lamaran', 'pelamar', 'karier', 'karir', 'career'],
        BotCommand::PROPOSALS => ['proposal'],
        BotCommand::PARTNERSHIPS => ['partnership', 'kemitraan', 'kerjasama'],
        BotCommand::DISCUSSING => ['dibahas', 'bahas'],
        BotCommand::HELP => ['bantuan', 'help', 'perintah'],
    ];

    /** Hari yang boleh ditulis tanpa "reservasi" di depannya, seperti "besok". */
    private const DAYS = ['lusa', 'kemarin', 'kemaren', 'kmrn'];

    /** Kata yang cukup khas untuk ditebak saat salah ketik. */
    private const GUESSABLE = [
        'reservasi', 'hariini', 'besok', 'pending', 'detail', 'rincian', 'konfirmasi', 'konfirm', 'confirm',
        'batal', 'batalkan', 'cancel', 'checkin', 'bantuan',
        'lamaran', 'career', 'proposal', 'partnership', 'dibahas',
    ];

    /** Perintah yang juga sering muncul di obrolan, jadi tidak dijawab kalau berdiri sendiri. */
    private const CASUAL = ['acc', 'terima', 'setujui', 'approve', 'cancel', 'tolak', 'reject', 'hadir', 'datang', 'tidakdatang', 'lunas', 'selesai', 'dibahas', 'bahas'];

    /** Kata lain yang mirip perintah tetapi bukan. */
    private const NOT_COMMANDS = ['batas', 'batak', 'batang', 'batalyon', 'besar', 'besi', 'retail', 'bantu', 'bantuin', 'detik', 'dibalas', 'dibatas', 'dibawa', 'observasi', 'preservasi'];

    private const OPENERS = ['tolong', 'tlg', 'mohon', 'minta', 'coba', 'bot', 'halo', 'hai', 'pls', 'please'];

    private const LOOK = ['cek', 'lihat', 'liat', 'tampilkan', 'buka'];

    private const LIST_FILLERS = ['sisa', 'jadwal', 'reservasi', 'booking', 'daftar', 'list', 'ada', 'apa', 'yang', 'yg', 'semua', 'cabang', 'di', 'untuk', 'utk', 'dong'];

    private const TARGET_FILLERS = ['reservasi', 'booking', 'yang', 'yg', 'no', 'nomor', 'nomer', 'nmr', 'kode', 'atas', 'nama', 'an', 'a/n', 'punya', 'buat', 'untuk', 'utk', 'pak', 'bu', 'kak', 'mas', 'mbak'];

    private const CLOSERS = ['ya', 'yah', 'dong', 'aja', 'saja', 'deh', 'min', 'kak', 'mas', 'mbak', 'pak', 'bu', 'bro', 'pls', 'please', 'tolong', 'makasih', 'thanks'];

    public function parse(string $text): ?BotCommand
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $slash = str_starts_with($text, '/');
        $text = ltrim($text, '/ ');

        if ($text === '' || (! $slash && mb_strlen($text) > 300) || preg_match('/^terima\s*kasih\b/iu', $text) === 1) {
            return null;
        }

        // Perintah yang biasa ditulis dua kata digabung dulu, lalu dipisah lagi di finish().
        $text = (string) preg_replace(
            ['/\bhari\s+ini\b/iu', '/\b(?:check|chek|cek)\s+in\b/iu', '/\bkerja\s+sama\b/iu', '/\b(?:(?:tidak|tdk|ga|gak|nggak|enggak|engga)\s+(?:datang|dateng|hadir)|no[\s-]?show)\b/iu', '/\b(?:belum|blm)\s+beres\b/iu'],
            ['hariini', 'checkin', 'kerjasama', 'tidakdatang', 'belumberes'],
            $text,
        );
        $words = explode(' ', $text);
        $written = count($words);

        while (count($words) > 1 && in_array(self::normalize($words[0]), self::OPENERS, true)) {
            array_shift($words);
        }

        // "cek pending" adalah daftar, sedangkan "cek 2" berarti buka rinciannya.
        $looking = count($words) > 1 && in_array(self::normalize($words[0]), self::LOOK, true);
        if ($looking) {
            array_shift($words);
        }

        $words = $this->withoutLeadingFillers($words);

        if (in_array(self::normalize($words[0]), self::DAYS, true)) {
            return $this->finish(new BotCommand(BotCommand::RESERVATIONS, $words, $slash));
        }

        [$name, $exact, $used] = $this->match($words);

        if ($name !== null) {
            // "belum beres" saja bisa berarti apa pun, sedangkan "reservasi belum beres" sudah jelas.
            $casual = in_array(self::normalize($words[0]), self::CASUAL, true)
                || ($name === BotCommand::UNFINISHED && count($words) === $written);

            return $this->finish(new BotCommand($name, array_slice($words, $used), $slash, $exact, $casual));
        }

        // Dibalik: "2 konfirmasi" atau "NABE-... batal tempat penuh".
        if (count($words) > 1 && (self::isCode($words[0]) || self::listNumber($words[0]) !== null)) {
            [$name, $exact, $used] = $this->match(array_slice($words, 1));

            if ($name !== null && ! in_array($name, [BotCommand::HELP, BotCommand::RESERVATIONS], true)) {
                return $this->finish(new BotCommand($name, [$words[0], ...array_slice($words, 1 + $used)], $slash, $exact));
            }
        }

        if (self::isCode($words[0]) || $looking) {
            return $this->finish(new BotCommand(BotCommand::DETAIL, $words, $slash, self::isCode($words[0])));
        }

        return null;
    }

    public static function normalize(string $word): string
    {
        return mb_strtolower(trim($word, " \t.,;:!?\"'()*_~`"));
    }

    public static function isCode(string $word): bool
    {
        return preg_match('/^(?:NABE-[A-Z0-9]+(?:-[A-Z0-9]+)*|(?:JOB|PRO|PAR)-[A-Z0-9]{6})$/i', trim($word, ' .,;:!?*_`')) === 1;
    }

    /** Kode lamaran, proposal, atau partnership. */
    public static function isSubmissionCode(string $word): bool
    {
        return self::isCode($word) && preg_match('/^\W*NABE-/i', $word) !== 1;
    }

    public static function listNumber(string $word): ?int
    {
        return preg_match('/^#?(\d{1,2})[.,)]?$/', trim($word), $found) === 1 ? (int) $found[1] : null;
    }

    /** Jarak ketik: huruf kurang, lebih, salah, atau tertukar tempat dihitung satu. */
    public static function distance(string $a, string $b): int
    {
        $rows = [range(0, strlen($b))];

        for ($i = 1; $i <= strlen($a); $i++) {
            $rows[$i][0] = $i;
            for ($j = 1; $j <= strlen($b); $j++) {
                $cost = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $rows[$i][$j] = min($rows[$i - 1][$j] + 1, $rows[$i][$j - 1] + 1, $rows[$i - 1][$j - 1] + $cost);

                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $rows[$i][$j] = min($rows[$i][$j], $rows[$i - 2][$j - 2] + 1);
                }
            }
        }

        return $rows[strlen($a)][strlen($b)];
    }

    /** Selisih huruf yang masih dianggap salah ketik. */
    public static function tolerance(string $word): int
    {
        return match (true) {
            strlen($word) < 5 => 0,
            strlen($word) < 8 => 1,
            default => 2,
        };
    }

    /**
     * @param  list<string>  $words
     * @return array{0: string|null, 1: bool, 2: int} perintah, tepat atau tebakan, jumlah kata terpakai
     */
    private function match(array $words): array
    {
        $first = self::normalize($words[0] ?? '');

        foreach (self::WORDS as $name => $aliases) {
            if (in_array($first, $aliases, true)) {
                return [$name, true, 1];
            }
        }

        // "hri ini" dan "chek-in" yang salah ketik digabung dulu sebelum ditebak.
        $second = self::normalize($words[1] ?? '');
        if (in_array($second, ['ini', 'in'], true)) {
            $guess = $this->guess($first.$second);
            if ($guess !== null) {
                return [$guess, false, 2];
            }
        }

        return [$this->guess($first), false, 1];
    }

    private function guess(string $word): ?string
    {
        if (strlen($word) < 4 || preg_match('/^[a-z-]+$/', $word) !== 1 || in_array($word, self::NOT_COMMANDS, true)) {
            return null;
        }

        $best = null;
        $bestDistance = PHP_INT_MAX;

        foreach (self::GUESSABLE as $candidate) {
            $distance = self::distance($word, $candidate);
            if ($distance <= self::tolerance($candidate) && $distance < $bestDistance) {
                [$best, $bestDistance] = [$candidate, $distance];
            }
        }

        foreach (self::WORDS as $name => $aliases) {
            if ($best !== null && in_array($best, $aliases, true)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * "jadwal besok" dan "reservasi hari ini": kata bendanya dilewati kalau sesudahnya memang perintah.
     *
     * @param  list<string>  $words
     * @return list<string>
     */
    private function withoutLeadingFillers(array $words): array
    {
        for ($skip = 0; $skip < count($words); $skip++) {
            if (! in_array(self::normalize($words[$skip]), self::LIST_FILLERS, true)) {
                break;
            }
        }

        $rest = array_slice($words, $skip);
        [$name] = $rest === [] ? [null] : $this->match($rest);

        if ($skip > 0 && in_array($name, [...BotCommand::LISTS, ...BotCommand::SUBMISSION_LISTS], true)) {
            return $rest;
        }

        // "semua reservasi demangan": mulai dari kata "reservasi"-nya.
        for ($start = 0; $start < $skip; $start++) {
            if (in_array(self::normalize($words[$start]), self::WORDS[BotCommand::RESERVATIONS], true)) {
                return array_slice($words, $start);
            }
        }

        return $words;
    }

    /** "reservasi radit" dan "cek booking 0003" menunjuk satu reservasi, bukan daftar. */
    public function asDetail(BotCommand $command): BotCommand
    {
        return $this->finish(new BotCommand(BotCommand::DETAIL, $command->words, exact: false));
    }

    private function finish(BotCommand $command): BotCommand
    {
        // Yang tadi digabung dipisah lagi: "batal 2 hari ini tutup" dipakai utuh sebagai alasan.
        $words = array_map(fn (string $word): string => ['hariini' => 'hari ini', 'checkin' => 'check in', 'kerjasama' => 'kerja sama', 'tidakdatang' => 'tidak datang', 'belumberes' => 'belum beres'][$word] ?? $word, $command->words);

        if ($command->isList()) {
            $fillers = $command->isSubmissionList() ? [...self::LIST_FILLERS, 'baru', 'masuk'] : self::LIST_FILLERS;

            return $command->with(array_filter(
                $words,
                fn (string $word): bool => ! in_array(self::normalize($word), $fillers, true),
            ));
        }

        while (count($words) > 1 && in_array(self::normalize($words[0]), self::TARGET_FILLERS, true)) {
            array_shift($words);
        }

        while ($words !== [] && in_array(self::normalize($words[array_key_last($words)]), self::CLOSERS, true)) {
            array_pop($words);
        }

        return $command->with($words);
    }
}
