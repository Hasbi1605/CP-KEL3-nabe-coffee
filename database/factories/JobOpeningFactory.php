<?php

namespace Database\Factories;

use App\Models\JobOpening;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobOpening>
 */
class JobOpeningFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => null,
            'title' => 'Barista',
            'type' => 'Full time',
            'summary' => 'Menyeduh kopi dan menyambut tamu.',
            'description' => 'Bekerja dengan sistem shift.',
            'status' => 'open',
            'questions' => [],
        ];
    }
}
