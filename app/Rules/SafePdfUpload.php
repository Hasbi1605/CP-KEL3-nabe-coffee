<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Validasi keamanan berkas PDF unggahan publik (CV Karier & lampiran Proposal/Partnership):
 * 1) Wajib diawali magic header `%PDF-` dan memuat penanda `%%EOF` (menolak polyglot/file palsu).
 * 2) Memindai struktur PDF secara linear memakai `strpos()` (bebas batas backtrack PCRE
 *    pada berkas/stream besar) sekaligus mendekode escape nama PDF `#xx` dan mendekompresi
 *    `/ObjStm` ber-FlateDecode (dengan batas 4 MiB anti zip-bomb).
 * 3) Menolak konten aktif berbahaya (/JavaScript, /JS, /Launch, /AA, /EmbeddedFile,
 *    /RichMedia, /XFA, /SubmitForm, /ImportData, /GoToR, /GoToE) serta `/OpenAction`
 *    berupa aksi selain lompatan halaman internal (`/OpenAction [ ... ]` tetap diizinkan
 *    agar PDF standar dari jsPDF/Word/LibreOffice/Canva tidak tertolak).
 *    Catatan batas: berkas terenkripsi (`/Encrypt`) tidak dapat didekripsi tanpa kunci.
 * 4) Menjaga kapasitas penyimpanan privat (batas folder unggahan & ruang kosong disk).
 */
class SafePdfUpload implements ValidationRule
{
    /** @var list<string> */
    private const STORAGE_FOLDERS = ['applications', 'inquiries'];

    /** Batas total hasil dekompresi seluruh /ObjStm (4 MiB, anti zip-bomb). */
    private const MAX_OBJSTM_TOTAL_BYTES = 4_194_304;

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
            // Fail-closed bila dekompresi /ObjStm gagal atau melampaui batas anti zip-bomb.
            return true;
        }

        $decodedStructure = $this->decodePdfNameHex($this->stripLiteralStrings($extracted));

        // 1) Token aksi berbahaya pada struktur PDF + seluruh /ObjStm terdekompresi
        //    (mendukung sintaks rapat tanpa spasi seperti <</S/Launch/F(cmd.exe)>>).
        $dangerousPattern = '/\/(?:JavaScript|JS|Launch|AA|EmbeddedFile|RichMedia|XFA|SubmitForm|ImportData|GoToR|GoToE)(?=[\s\/\(\)<>\[\]{}%]|$)/i';
        $structureCheck = preg_match($dangerousPattern, $decodedStructure);
        if ($structureCheck !== 0) {
            return true;
        }

        // 2) Periksa /OpenAction: izinkan tujuan halaman array ([...]) atau /S/GoTo internal,
        //    tolak aksi lain seperti /OpenAction << /S /URI ... >>.
        if ($this->hasUnsafeOpenAction($decodedStructure)) {
            return true;
        }

        // 3) Pertahanan lapis kedua pada isi mentah (menahan penyelundupan di balik penanda
        //    stream/endstream palsu): periksa token panjang tak ambigu termasuk versi #xx.
        $rawDecodedNames = $this->decodePdfNameHex($pdfBytes);
        $rawPattern = '/\/(?:JavaScript|Launch|EmbeddedFile|RichMedia|XFA|SubmitForm|ImportData)(?=[\s\/\(\)<>\[\]{}%]|$)/i';
        $rawCheck = preg_match($rawPattern, $rawDecodedNames);

        return $rawCheck !== 0;
    }

    /**
     * Memisahkan struktur kamus/objek PDF dari payload biner stream memakai `strpos()`
     * (tanpa backtracking regex) dan mengekstrak isi `/ObjStm` ber-FlateDecode.
     * Mengembalikan null bila `/ObjStm` tidak dapat diperiksa dengan aman (fail-closed).
     */
    private function extractScannableStructure(string $pdfBytes): ?string
    {
        $length = strlen($pdfBytes);
        $offset = 0;
        $chunks = [];
        $objStmBudget = self::MAX_OBJSTM_TOTAL_BYTES;

        while ($offset < $length) {
            $streamPos = strpos($pdfBytes, 'stream', $offset);
            if ($streamPos === false) {
                $chunks[] = substr($pdfBytes, $offset);

                break;
            }

            // Pastikan "stream" adalah kata kunci PDF valid (bukan bagian dari "endstream" atau kata lain)
            // dan diikuti EOL (\r\n atau \n) sesuai spesifikasi PDF §7.3.8.1.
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

            $prefix = substr($pdfBytes, $offset, $streamPos - $offset);
            $dictHeader = $this->extractPrecedingDictionary($pdfBytes, $streamPos);

            // Hanya perlakukan sebagai stream nyata bila didahului kamus `<< ... >>` ber-/Length.
            if ($dictHeader === null) {
                $chunks[] = substr($pdfBytes, $offset, $afterKeywordPos - $offset);
                $offset = $afterKeywordPos;

                continue;
            }

            $decodedDict = $this->decodePdfNameHex($dictHeader);
            if (preg_match('/\/Length(?=[\s\/0-9<\[])/i', $decodedDict) !== 1) {
                $chunks[] = substr($pdfBytes, $offset, $afterKeywordPos - $offset);
                $offset = $afterKeywordPos;

                continue;
            }

            // Cari akhir stream: gunakan /Length langsung bila angka eksplisit, atau pindai endstream.
            $endStreamPos = $this->findEndStream($pdfBytes, $dataStart, $decodedDict);
            if ($endStreamPos === null) {
                // Stream tidak ditutup rapi -> pindai seluruh sisanya secara fail-safe.
                $chunks[] = substr($pdfBytes, $offset);

                break;
            }

            $chunks[] = $prefix;
            $rawStream = substr($pdfBytes, $dataStart, $endStreamPos - $dataStart);

            // Jika ini Object Stream (/Type /ObjStm), dekompresi dan sertakan isinya dalam pemindaian!
            if (preg_match('/\/Type\s*\/ObjStm(?=[\s\/\(\)<>\[\]{}%]|$)/i', $decodedDict) === 1) {
                $decompressed = $this->decompressObjStm($rawStream, $decodedDict, $objStmBudget);
                if ($decompressed === null) {
                    return null;
                }

                $objStmBudget -= strlen($decompressed);
                $chunks[] = "\n".$decompressed."\n";
            }

            $offset = $endStreamPos + 9; // panjang "endstream"
        }

        return implode("\n", $chunks);
    }

    private function extractPrecedingDictionary(string $pdfBytes, int $streamPos): ?string
    {
        $cursor = $streamPos - 1;
        while ($cursor >= 0 && ctype_space($pdfBytes[$cursor])) {
            $cursor--;
        }

        if ($cursor < 1 || $pdfBytes[$cursor] !== '>' || $pdfBytes[$cursor - 1] !== '>') {
            return null;
        }

        // Ambil jendela kamus sebelum stream (maks 8 KB mundur cukup untuk kamus objek).
        $windowStart = max(0, $streamPos - 8192);
        $segment = substr($pdfBytes, $windowStart, $cursor + 1 - $windowStart);
        $dictStart = strrpos($segment, '<<');

        if ($dictStart === false) {
            return null;
        }

        // Mundur lebih jauh bila ada kamus bersarang di dalam kamus stream.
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

    private function findEndStream(string $pdfBytes, int $dataStart, string $decodedDict): ?int
    {
        $totalLen = strlen($pdfBytes);

        // Bila /Length adalah bilangan bulat langsung (bukan indirect ref "N 0 R"), lompat akurat.
        if (preg_match('/\/Length\s+(\d+)(?!\s+\d+\s+R\b)/i', $decodedDict, $match) === 1) {
            $declared = (int) $match[1];
            $expected = $dataStart + $declared;

            if ($declared >= 0 && $expected <= $totalLen) {
                $probe = substr($pdfBytes, $expected, 32);
                if (preg_match('/^\s*endstream(?=$|[\s\r\n%])/s', $probe, $endMatch) === 1) {
                    $rel = strpos($probe, 'endstream');
                    if ($rel !== false) {
                        return $expected + $rel;
                    }
                }
            }
        }

        // Fallback: cari endstream yang diikuti whitespace/EOF/endobj.
        $searchFrom = $dataStart;
        while ($searchFrom < $totalLen) {
            $pos = strpos($pdfBytes, 'endstream', $searchFrom);
            if ($pos === false) {
                return null;
            }

            $after = $pos + 9;
            if ($after >= $totalLen || ctype_space($pdfBytes[$after]) || $pdfBytes[$after] === '%') {
                return $pos;
            }

            $searchFrom = $after;
        }

        return null;
    }

    private function decompressObjStm(string $rawStream, string $decodedDict, int $remainingBudget): ?string
    {
        if ($remainingBudget <= 0) {
            return null;
        }

        $trimmed = rtrim($rawStream, "\r\n");

        // ObjStm tanpa /Filter berisi teks objek polos.
        if (preg_match('/\/Filter(?=[\s\/\[])/i', $decodedDict) !== 1) {
            return strlen($trimmed) <= $remainingBudget ? $trimmed : null;
        }

        // Tolak filter berantai atau filter selain FlateDecode secara fail-closed.
        if (preg_match('/\/Filter\s*(?:\[\s*)?\/FlateDecode(?:\s*\])?(?=[\s\/\(\)<>\[\]{}%]|$)/i', $decodedDict) !== 1) {
            return null;
        }

        $decompressed = @gzuncompress($trimmed, $remainingBudget + 1);
        if (! is_string($decompressed)) {
            $decompressed = @gzinflate($trimmed, $remainingBudget + 1);
        }

        if (! is_string($decompressed) || strlen($decompressed) > $remainingBudget) {
            return null;
        }

        return $decompressed;
    }

    /**
     * Hapus isi PDF literal strings `(...)` dengan state-machine linear agar tautan
     * normal seperti `(https://linkedin.com/in/js)` tidak memicu false-positive.
     */
    private function stripLiteralStrings(string $structure): string
    {
        $len = strlen($structure);
        $out = '';
        $depth = 0;

        for ($i = 0; $i < $len; $i++) {
            $ch = $structure[$i];

            if ($depth === 0) {
                if ($ch === '(') {
                    $depth = 1;
                    $out .= ' ';
                } else {
                    $out .= $ch;
                }

                continue;
            }

            if ($ch === '\\') {
                $i++; // lewati karakter ter-escape di dalam string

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

        while ($offset < $len) {
            $pos = stripos($decodedStructure, '/OpenAction', $offset);
            if ($pos === false) {
                return false;
            }

            $after = $pos + 11;
            if ($after < $len && ! str_contains(" \t\r\n/()<>[]{}%", $decodedStructure[$after])) {
                $offset = $after;

                continue;
            }

            $cursor = $after;
            while ($cursor < $len && ctype_space($decodedStructure[$cursor])) {
                $cursor++;
            }

            if ($cursor >= $len) {
                return true;
            }

            // Tujuan halaman array seperti `/OpenAction [1 0 R /XYZ null null 0]` aman.
            if ($decodedStructure[$cursor] === '[') {
                $offset = $cursor + 1;

                continue;
            }

            // Kamus aksi inline `/OpenAction << ... >>`: hanya izinkan /S /GoTo (lompatan halaman internal).
            if ($cursor + 1 < $len && $decodedStructure[$cursor] === '<' && $decodedStructure[$cursor + 1] === '<') {
                $dictEnd = strpos($decodedStructure, '>>', $cursor + 2);
                if ($dictEnd === false) {
                    return true;
                }

                $actionDict = substr($decodedStructure, $cursor, $dictEnd - $cursor + 2);
                if (preg_match('/\/S\s*\/GoTo(?=[\s\/\(\)<>\[\]{}%]|$)/i', $actionDict) !== 1) {
                    return true;
                }

                $offset = $dictEnd + 2;

                continue;
            }

            // Referensi tidak langsung `/OpenAction N 0 R`: periksa objek targetnya (jika berupa aksi /URI atau /Named, tolak).
            if (preg_match('/^(\d+)\s+\d+\s+R\b/', substr($decodedStructure, $cursor, 32), $refMatch) === 1) {
                $objId = $refMatch[1];
                if (preg_match('/\b'.preg_quote($objId, '/').'\s+\d+\s+obj\b(.*?)\bendobj\b/s', $decodedStructure, $objMatch) === 1) {
                    $objBody = ltrim($objMatch[1]);
                    if (str_starts_with($objBody, '<<') && preg_match('/\/S\s*\/GoTo(?=[\s\/\(\)<>\[\]{}%]|$)/i', $objBody) !== 1) {
                        return true;
                    }
                }

                $offset = $cursor + strlen($refMatch[0]);

                continue;
            }

            return true;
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
