<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Validasi keamanan berkas PDF unggahan publik (CV Karier & lampiran Proposal/Partnership):
 * 1) Wajib diawali magic header `%PDF-` dan memuat penanda `%%EOF` (menolak polyglot/file palsu).
 * 2) Menolak konten aktif PDF berisiko (/JavaScript, /JS, /Launch, /OpenAction, /AA, /EmbeddedFile, /RichMedia, /XFA).
 * 3) Menjaga kapasitas penyimpanan privat (batas folder unggahan & ruang kosong disk).
 */
class SafePdfUpload implements ValidationRule
{
    /** @var list<string> */
    private const STORAGE_FOLDERS = ['applications', 'inquiries'];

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
        // Hapus isi biner stream..endstream agar token pendek di kamus PDF (seperti /JS atau /AA)
        // diperiksa akurat tanpa false-positive pada gambar/font terkompresi di CV asli.
        $structure = (string) preg_replace('/\bstream\r?\n.*?\r?\nendstream\b/s', ' ', $pdfBytes);

        if (preg_match('/(?:^|[\s<\[])\/(?:JavaScript|JS|Launch|OpenAction|AA|EmbeddedFile|RichMedia|XFA)(?=[\s\/\(\[<0-9>\]])/i', $structure) === 1) {
            return true;
        }

        // Token panjang tak ambigu juga diperiksa pada isi mentah untuk berjaga dari struktur stream tidak standar.
        return preg_match('/\/(?:JavaScript|OpenAction|EmbeddedFile|RichMedia|XFA)(?![A-Za-z0-9_])/i', $pdfBytes) === 1;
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
