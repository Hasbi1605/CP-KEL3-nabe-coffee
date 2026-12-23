<?php

namespace Database\Seeders;

use App\Models\JobOpening;
use App\Services\Career\OpeningTemplates;
use Illuminate\Database\Seeder;

/** Contoh lowongan sebagai draf. Tidak tampil di website sebelum Owner membukanya. */
class JobOpeningSeeder extends Seeder
{
    public function run(): void
    {
        if (JobOpening::query()->exists()) {
            return;
        }

        foreach (array_keys(OpeningTemplates::names()) as $key) {
            // Slug diisi langsung karena DatabaseSeeder mematikan event model.
            (new JobOpening(OpeningTemplates::find($key)))->forceFill(['slug' => $key])->save();
        }
    }
}
