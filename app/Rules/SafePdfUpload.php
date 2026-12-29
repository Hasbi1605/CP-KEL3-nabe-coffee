<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Validasi keamanan berkas PDF unggahan publik (CV Karier & lampiran Proposal/Partnership):
 * 1) Wajib diawali magic header `%PDF-` dan memuat penanda `%%EOF` (menolak polyglot/file palsu).
 * 2) Memindai struktur PDF secara strictly linear O(N) memakai `strpos()` (tanpa backtracking
 *    regex maupun loop kuadratik pada berkas/stream rekayasa), melewati komentar PDF `%…EOL`
 *    sebelum membuang literal string `(...)`, mendekode escape `#xx`, dan mendekompresi
 *    `/ObjStm` ber-FlateDecode (batas total 4 MiB anti zip-bomb, tanpa memotong byte checksum
 *    zlib 0x0A/0x0D).
 * 3) Menolak nama aksi aktif berbahaya secara case-sensitive (ISO 32000-1 §7.3.5):
 *    `/JavaScript`, `/JS`, `/Launch`, `/AA`, `/EmbeddedFile`, `/RichMedia`, `/XFA`,
 *    `/SubmitForm`, `/ImportData`, `/GoToR`, `/GoToE`, serta `/OpenAction` selain tujuan
 *    halaman array (`[...]`) atau lompatan internal (`/S /GoTo`).
 * 4) Batasan yang diakui secara eksplisit (defense-in-depth bersama penyimpanan privat +
 *    `Content-Disposition: attachment`): berkas terenkripsi (`/Encrypt`) tidak dapat didekripsi
 *    tanpa kunci, dan `/ObjStm` non-standar tanpa `/Type /ObjStm` atau ber-kamus > 8 KB tidak
 *    didekompresi oleh pemindai statis ringan ini.
 * 5) Menjaga kapasitas penyimpanan privat (batas folder unggahan & ruang kosong disk).
 */
class SafePdfUpload implements ValidationRule
{
    /** @var list<string> */
    private const STORAGE_FOLDERS = ['applications', 'inquiries'];

    /** Batas total hasil dekompresi seluruh /ObjStm (4 MiB, anti zip-bomb). */
    private const MAX_OBJSTM_TOTAL_BYTES = 4_194_304;

    /** Batas jumlah stream & /OpenAction untuk mencegah DoS CPU dari PDF rekayasa. */
    private const MAX_STREAMS = 2000;

    private const MAX_OPEN_ACTION_COUNT = 5;

    private const MAX_DICT_SCAN_BYTES = 2_097_152;

    /** Nama aksi PDF berbahaya (case-sensitive sesuai spesifikasi PDF). */
    private const DANGEROUS_TOKEN_PATTERN = '/\/(?:JavaScript|JS|Launch|AA|EmbeddedFile|RichMedia|XFA|SubmitForm|ImportData|GoToR|GoToE)(?=[\s\/\(\)<>\[\]{}%]|$)/';

    /** Token panjang tak ambigu untuk pemeriksaan lapis kedua sebelum string-stripping. */
    private const LONG_DANGEROUS_PATTERN = '/\/(?:JavaScript|Launch|EmbeddedFile|RichMedia|XFA|SubmitForm|ImportData)(?=[\s\/\(\)<>\[\]{}%]|$)/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return;
        }

        $realPath = $value->getRealPath();
        if ($realPath === false || ! is_readable($realPath)) {
            $fail('Berkas PDF tidak dapat dibaca. Silakan unggah ulang berkas PDF yang valid.');

            return;
        }

        $contents = @file_get_contents($realPath);
        if (! is_string($contents) || $contents === '') {
            $fail('Berkas PDF kosong atau tidak dapat dibaca.');

            return;
        }

        if (! str_starts_with($contents, '%PDF-') || ! str_contains($contents, '%%EOF')) {
            $fail('Berkas harus berupa dokumen PDF asli yang valid.');

            return;
        }

        if ($this->containsActiveContent($contents)) {
            $fail('Berkas PDF memuat skrip atau konten aktif yang tidak diizinkan. Simpan ulang sebagai PDF standar tanpa skrip lalu coba lagi.');

            return;
        }

        $uploadSize = strlen($contents);
        if (! $this->hasStorageCapacity($uploadSize)) {
            $fail('Penyimpanan unggahan sedang penuh sementara. Silakan coba lagi nanti atau hubungi admin Nabe Coffee.');
        }
    }

    private function containsActiveContent(string $pdfBytes): bool
    {
        $extracted = $this->extractScannableStructure($pdfBytes);
        if ($extracted === null) {
            // Fail-closed bila dekompresi /ObjStm gagal atau melampaui batas anti-DoS.
            return true;
        }

        // Lapis 1: periksa token panjang tak ambigu pada seluruh isi mentah + setiap /ObjStm
        // SEBELUM string-stripping agar trik komentar/string tidak pernah menyembunyikannya.
        foreach ($extracted['objStms'] as $objStmRaw) {
            if (preg_match(self::LONG_DANGEROUS_PATTERN, $this->decodePdfNameHex($objStmRaw)) !== 0) {
                return true;
            }
        }

        if (preg_match(self::LONG_DANGEROUS_PATTERN, $this->decodePdfNameHex($pdfBytes)) !== 0) {
            return true;
        }

        // Lapis 2: pindai struktur objek (setelah melewati komentar %...EOL dan string literal (...))
        // untuk token pendek/rapat (/JS, /AA, /GoToR, /GoToE, <</S/Launch/F(...)>>) dan /OpenAction.
        $decodedStructure = $this->decodePdfNameHex(
            $this->stripCommentsAndLiteralStrings($extracted['structure']),
        );

        if (preg_match(self::DANGEROUS_TOKEN_PATTERN, $decodedStructure) !== 0) {
            return true;
        }

        return $this->hasUnsafeOpenAction($decodedStructure);
    }

    /**
     * Memisahkan struktur kamus/objek PDF dari payload biner stream secara strictly linear O(N)
     * memakai `strpos()` dan mengekstrak isi `/ObjStm` ber-FlateDecode.
     *
     * @return array{structure: string, objStms: list<string>}|null
     */
    private function extractScannableStructure(string $pdfBytes): ?array
    {
        $length = strlen($pdfBytes);
        $offset = 0;
        $chunks = [];
        $objStms = [];
        $objStmBudget = self::MAX_OBJSTM_TOTAL_BYTES;
        $streamCount = 0;
        $dictScanBudget = self::MAX_DICT_SCAN_BYTES;

        while ($offset < $length) {
            $streamPos = strpos($pdfBytes, 'stream', $offset);
            if ($streamPos === false) {
                $chunks[] = substr($pdfBytes, $offset);

                break;
            }

            $charBefore = $streamPos > 0 ? $pdfBytes[$streamPos - 1] : '';
            $afterKeywordPos = $streamPos + 6;
            $dataStart = null;

            if ($charBefore === '' || ctype_space($charBefore) || $charBefore === '>') {
                if ($afterKeywordPos + 1 < $length && $pdfBytes[$afterKeywordPos] === "\r" && $pdfBytes[$afterKeywordPos + 1] === "\n") {
                    $dataStart = $afterKeywordPos + 2;
                } elseif ($afterKeywordPos < $length && $pdfBytes[$afterKeywordPos] === "\n") {
                    $dataStart = $afterKeywordPos + 1;
                }
            }

            if ($dataStart === null) {
                $chunks[] = substr($pdfBytes, $offset, $afterKeywordPos - $offset);
                $offset = $afterKeywordPos;

                continue;
            }

            $streamCount++;
            if ($streamCount > self::MAX_STREAMS) {
                return null;
            }

            // Batasi pencarian mundur hanya sampai $offset (tidak pernah memindai byte yang sama dua kali -> O(N)).
            $dictHeader = $this->extractPrecedingDictionary($pdfBytes, $streamPos, $offset, $dictScanBudget);
            if ($dictScanBudget < 0) {
                return null;
            }

            if ($dictHeader === null) {
                $chunks[] = substr($pdfBytes, $offset, $afterKeywordPos - $offset);
                $offset = $afterKeywordPos;

                continue;
            }

            $decodedDict = $this->decodePdfNameHex($dictHeader);
            if (preg_match('/\/Length(?=[\s\/0-9<\[])/', $decodedDict) !== 1) {
                $chunks[] = substr($pdfBytes, $offset, $afterKeywordPos - $offset);
                $offset = $afterKeywordPos;

                continue;
            }

            [$endStreamPos, $declaredLength] = $this->findEndStream($pdfBytes, $dataStart, $decodedDict);
            if ($endStreamPos === null) {
                $chunks[] = substr($pdfBytes, $offset);

                break;
            }

            $chunks[] = substr($pdfBytes, $offset, $streamPos - $offset);

            // Jika ini Object Stream (/Type /ObjStm), dekompresi dengan panjang akurat agar byte checksum tidak terpotong.
            if (preg_match('/\/Type\s*\/ObjStm(?=[\s\/\(\)<>\[\]{}%]|$)/', $decodedDict) === 1) {
                $sliceLength = $declaredLength !== null
                    ? min($declaredLength, $endStreamPos - $dataStart)
                    : ($endStreamPos - $dataStart);
                $rawStream = substr($pdfBytes, $dataStart, max(0, $sliceLength));

                $decompressed = $this->decompressObjStm($rawStream, $decodedDict, $objStmBudget);
                if ($decompressed === null) {
                    return null;
                }

                $objStmBudget -= strlen($decompressed);
                $objStms[] = $decompressed;
                $chunks[] = "\n".$decompressed."\n";
            }

            $offset = $endStreamPos + 9; // panjang "endstream"
        }

        return [
            'structure' => implode("\n", $chunks),
            'objStms' => $objStms,
        ];
    }

    private function extractPrecedingDictionary(string $pdfBytes, int $streamPos, int $floorOffset, int &$dictScanBudget): ?string
    {
        $cursor = $streamPos - 1;
        while ($cursor >= $floorOffset && ctype_space($pdfBytes[$cursor])) {
            $cursor--;
        }

        if ($cursor <= $floorOffset || $pdfBytes[$cursor] !== '>' || $pdfBytes[$cursor - 1] !== '>') {
            return null;
        }

        $windowStart = max($floorOffset, $streamPos - 8192);
        $segmentLen = $cursor + 1 - $windowStart;
        $dictScanBudget -= $segmentLen;
        if ($dictScanBudget < 0) {
            return null;
        }

        $segment = substr($pdfBytes, $windowStart, $segmentLen);
        $dictStart = strrpos($segment, '<<');

        if ($dictStart === false) {
            return null;
        }

        $depth = 0;
        for ($i = strlen($segment) - 2; $i >= 0; $i--) {
            $pair = $segment[$i].$segment[$i + 1];
            if ($pair === '>>') {
                $depth++;
                $i--;
            } elseif ($pair === '<<') {
                $depth--;
                if ($depth === 0) {
                    return substr($segment, $i);
                }
                $i--;
            }
        }

        return substr($segment, $dictStart);
    }

    /**
     * @return array{0: int|null, 1: int|null} [posisi endstream, panjang eksplisit /Length bila ada]
     */
    private function findEndStream(string $pdfBytes, int $dataStart, string $decodedDict): array
    {
        $totalLen = strlen($pdfBytes);

        if (preg_match('/\/Length\s+(\d+)(?!\s+\d+\s+R\b)/', $decodedDict, $match) === 1) {
            $declared = (int) $match[1];
            $expected = $dataStart + $declared;

            if ($declared >= 0 && $expected <= $totalLen) {
                $probe = substr($pdfBytes, $expected, 32);
                if (preg_match('/^\s*endstream(?=$|[\s\r\n%])/s', $probe) === 1) {
                    $rel = strpos($probe, 'endstream');
                    if ($rel !== false) {
                        return [$expected + $rel, $declared];
                    }
                }
            }
        }

        $searchFrom = $dataStart;
        while ($searchFrom < $totalLen) {
            $pos = strpos($pdfBytes, 'endstream', $searchFrom);
            if ($pos === false) {
                return [null, null];
            }

            $after = $pos + 9;
            if ($after >= $totalLen || ctype_space($pdfBytes[$after]) || $pdfBytes[$after] === '%') {
                return [$pos, null];
            }

            $searchFrom = $after;
        }

        return [null, null];
    }

    private function decompressObjStm(string $rawStream, string $decodedDict, int $remainingBudget): ?string
    {
        if ($remainingBudget <= 0) {
            return null;
        }

        // ObjStm tanpa /Filter berisi teks objek polos.
        if (preg_match('/\/Filter(?=[\s\/\[])/', $decodedDict) !== 1) {
            return strlen($rawStream) <= $remainingBudget ? $rawStream : null;
        }

        // Tolak filter berantai atau filter selain FlateDecode secara fail-closed.
        if (preg_match('/\/Filter\s*(?:\[\s*)?\/FlateDecode(?:\s*\])?(?=[\s\/\(\)<>\[\]{}%]|$)/', $decodedDict) !== 1) {
            return null;
        }

        // JANGAN rtrim("\r\n") lebih dulu: byte terakhir checksum Adler-32 bisa bernilai 0x0A atau 0x0D!
        // gzuncompress() menerima data mentah beserta EOL opsional di belakang stream tanpa memotong checksum.
        $decompressed = @gzuncompress($rawStream, $remainingBudget + 1);
        if (! is_string($decompressed)) {
            $decompressed = @gzinflate($rawStream, $remainingBudget + 1);
        }

        if (! is_string($decompressed)) {
            $trimmed = rtrim($rawStream, "\r\n");
            $decompressed = @gzuncompress($trimmed, $remainingBudget + 1);
            if (! is_string($decompressed)) {
                $decompressed = @gzinflate($trimmed, $remainingBudget + 1);
            }
        }

        if (! is_string($decompressed) || strlen($decompressed) > $remainingBudget) {
            return null;
        }

        return $decompressed;
    }

    /**
     * Lewati komentar PDF `%...EOL` (di luar string) dan hapus PDF literal strings `(...)`
     * dalam satu lintasan linear O(N) agar komentar seperti `%(` tidak pernah menelan isi
     * berkas dan tautan normal seperti `(https://linkedin.com/in/js)` tidak false-positive.
     */
    private function stripCommentsAndLiteralStrings(string $structure): string
    {
        $len = strlen($structure);
        $out = '';
        $depth = 0;

        for ($i = 0; $i < $len; $i++) {
            $ch = $structure[$i];

            if ($depth === 0) {
                if ($ch === '%') {
                    // Lewati komentar PDF hingga akhir baris (\n atau \r).
                    $nl = strpos($structure, "\n", $i + 1);
                    $cr = strpos($structure, "\r", $i + 1);
                    $eol = match (true) {
                        $nl === false && $cr === false => $len,
                        $nl === false => $cr,
                        $cr === false => $nl,
                        default => min($nl, $cr),
                    };
                    $out .= "\n";
                    $i = $eol;

                    continue;
                }

                if ($ch === '(') {
                    $depth = 1;
                    $out .= ' ';
                } else {
                    $out .= $ch;
                }

                continue;
            }

            if ($ch === '\\') {
                $i++;

                continue;
            }

            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
            }
        }

        return $out;
    }

    /**
     * Dekode escape heksadesimal `#xx` pada nama PDF (mis. `/J#61vaScript` -> `/JavaScript`).
     */
    private function decodePdfNameHex(string $text): string
    {
        if (! str_contains($text, '#')) {
            return $text;
        }

        $decoded = preg_replace_callback(
            '/#([0-9a-fA-F]{2})/',
            static fn (array $m): string => chr((int) hexdec($m[1])),
            $text,
        );

        return is_string($decoded) ? $decoded : $text;
    }

    private function hasUnsafeOpenAction(string $decodedStructure): bool
    {
        $offset = 0;
        $len = strlen($decodedStructure);
        $seen = 0;
        $indirectTargets = [];

        while ($offset < $len) {
            $pos = strpos($decodedStructure, '/OpenAction', $offset);
            if ($pos === false) {
                break;
            }

            $after = $pos + 11;
            if ($after < $len && ! str_contains(" \t\r\n/()<>[]{}%", $decodedStructure[$after])) {
                $offset = $after;

                continue;
            }

            $seen++;
            if ($seen > self::MAX_OPEN_ACTION_COUNT) {
                return true;
            }

            $cursor = $after;
            while ($cursor < $len && ctype_space($decodedStructure[$cursor])) {
                $cursor++;
            }

            if ($cursor >= $len) {
                return true;
            }

            // Tujuan halaman array seperti `/OpenAction [1 0 R /XYZ null null 0]` atau `null` aman.
            if ($decodedStructure[$cursor] === '[') {
                $offset = $cursor + 1;

                continue;
            }

            if (substr($decodedStructure, $cursor, 4) === 'null') {
                $offset = $cursor + 4;

                continue;
            }

            // Kamus aksi inline `/OpenAction << ... >>`: hanya izinkan /S /GoTo (lompatan halaman internal).
            if ($cursor + 1 < $len && $decodedStructure[$cursor] === '<' && $decodedStructure[$cursor + 1] === '<') {
                $dictEnd = strpos($decodedStructure, '>>', $cursor + 2);
                if ($dictEnd === false) {
                    return true;
                }

                $actionDict = substr($decodedStructure, $cursor, $dictEnd - $cursor + 2);
                if (preg_match('/\/S\s*\/GoTo(?=[\s\/\(\)<>\[\]{}%]|$)/', $actionDict) !== 1) {
                    return true;
                }

                $offset = $dictEnd + 2;

                continue;
            }

            // Kumpulkan ID objek referensi tidak langsung (maks 5 unik) untuk diperiksa sekali saja.
            if (preg_match('/^(\d+)\s+(\d+)\s+R(?=[\s\/\(\)<>\[\]{}%]|$)/', substr($decodedStructure, $cursor, 32), $refMatch) === 1) {
                $indirectTargets[$refMatch[1].' '.$refMatch[2]] = true;
                $offset = $cursor + strlen($refMatch[0]);

                continue;
            }

            return true;
        }

        if ($indirectTargets === []) {
            return false;
        }

        // Periksa setiap target unik sekali memakai strpos() (tidak pernah O(N^2)).
        foreach (array_keys($indirectTargets) as $objHeader) {
            $needle = $objHeader.' obj';
            $searchFrom = 0;

            while (($objPos = strpos($decodedStructure, $needle, $searchFrom)) !== false) {
                $before = $objPos > 0 ? $decodedStructure[$objPos - 1] : '';
                $afterIdx = $objPos + strlen($needle);
                $after = $afterIdx < $len ? $decodedStructure[$afterIdx] : '';

                if (($before === '' || ctype_space($before)) && ($after === '' || str_contains(" \t\r\n/()<>[]{}%", $after))) {
                    $endObjPos = strpos($decodedStructure, 'endobj', $afterIdx);
                    $body = ltrim(substr($decodedStructure, $afterIdx, $endObjPos === false ? 2048 : min(2048, $endObjPos - $afterIdx)));
                    if (str_starts_with($body, '<<') && preg_match('/\/S\s*\/GoTo(?=[\s\/\(\)<>\[\]{}%]|$)/', $body) !== 1) {
                        return true;
                    }
                    break;
                }

                $searchFrom = $afterIdx;
            }
        }

        return false;
    }

    private function hasStorageCapacity(int $incomingBytes): bool
    {
        $maxPrivateBytes = (int) config('services.uploads.max_private_bytes', 1_073_741_824);
        $disk = Storage::disk('local');

        if ($maxPrivateBytes > 0) {
            $usedBytes = 0;
            foreach (self::STORAGE_FOLDERS as $folder) {
                if (! $disk->exists($folder)) {
                    continue;
                }

                foreach ($disk->allFiles($folder) as $file) {
                    $usedBytes += (int) $disk->size($file);
                }
            }

            if (($usedBytes + $incomingBytes) > $maxPrivateBytes) {
                return false;
            }
        }

        $minFreeBytes = (int) config('services.uploads.min_free_bytes', 1_500_000_000);
        if ($minFreeBytes > 0) {
            $rootPath = $disk->path('');
            if (is_dir($rootPath)) {
                $free = @disk_free_space($rootPath);
                if (is_float($free) && ($free - $incomingBytes) < $minFreeBytes) {
                    return false;
                }
            }
        }

        return true;
    }
}
