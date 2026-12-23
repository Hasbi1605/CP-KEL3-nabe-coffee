<?php

namespace Database\Factories;

use App\Models\JobApplication;
use App\Models\JobOpening;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobApplication>
 */
class JobApplicationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'job_opening_id' => JobOpening::factory(),
            'name' => fake()->name(),
            'whatsapp' => '081234567890',
            'email' => fake()->safeEmail(),
            'cv' => 'applications/contoh.pdf',
            'answers' => [['label' => 'Bisa mulai kapan?', 'type' => 'short', 'answer' => 'Minggu depan']],
        ];
    }
}
