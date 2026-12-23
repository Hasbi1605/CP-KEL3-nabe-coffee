<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Inquiry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Inquiry>
 */
class InquiryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => 'partnership',
            'name' => fake()->name(),
            'organization' => fake()->company(),
            'whatsapp' => '6281234567890',
            'email' => fake()->safeEmail(),
            'category' => 'Supplier',
            'message' => fake()->paragraph(),
        ];
    }

    public function proposal(): static
    {
        return $this->state(fn (): array => [
            'type' => 'proposal',
            'category' => 'Acara komunitas',
            'event_name' => 'Kelas Merajut',
            'event_date' => now()->addMonth()->toDateString(),
            'guests' => 25,
            'facilities' => ['Sound'],
            'branch_id' => Branch::factory(),
        ]);
    }
}
