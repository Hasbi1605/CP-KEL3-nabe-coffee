<?php

namespace App\Rules;

use App\Services\Media\PhotoStore;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Menyelaraskan batas piksel validasi Form Request dengan PhotoStore::MAX_PIXELS (24 MP)
 * agar foto >24 MP (mis. 5000 × 5000) ditolak dengan pesan yang jelas dan akurat.
 */
class MaxImagePixels implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return;
        }

        $path = $value->getRealPath();
        if ($path === false || ! is_readable($path)) {
            return;
        }

        $size = @getimagesize($path);
        if ($size === false) {
            return;
        }

        if (((int) $size[0] * (int) $size[1]) > PhotoStore::MAX_PIXELS) {
            $fail('Resolusi gambar terlalu besar (maksimal 24 megapiksel, mis. 6000 × 4000 piksel).');
        }
    }
}
