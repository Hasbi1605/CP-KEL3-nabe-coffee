<?php

namespace Database\Factories;

use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'branch_id' => Branch::factory(),
            'capacity_slot_id' => CapacitySlot::factory(),
            'reservation_code' => 'NABE-'.fake()->unique()->numerify('########'),
            'guest_count' => fake()->numberBetween(1, 12),
            'status' => fake()->randomElement(['pending', 'confirmed', 'rescheduled', 'canceled', 'completed']),
            'is_large_group' => false, // dihitung ulang model saat creating
            'reservation_date' => fake()->dateTimeBetween('+1 day', '+7 days')->format('Y-m-d'),
            'notes' => null,
        ];
    }

    public function largeGroup(): static
    {
        return $this->state(fn (array $attributes) => [
            'guest_count' => fake()->numberBetween(10, 20),
        ]);
    }

    public function forStatus(ReservationStatus $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }
}
