<?php

namespace Database\Factories;

use App\Enums\NotificationStatus;
use App\Models\NotificationLog;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationLog>
 */
class NotificationLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reservation_id' => Reservation::factory(),
            'kind' => 'eticket',
            'recipient' => '6281234567890',
            'channel' => 'whatsapp',
            'status' => NotificationStatus::Sent,
            'attempts' => 1,
            'last_error' => null,
            'message' => 'E-tiket reservasi Nabe Coffee.',
            'payload' => null,
            'fallback_url' => null,
            'sent_at' => now(),
        ];
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => NotificationStatus::Failed,
            'attempts' => 3,
            'last_error' => 'Gateway WhatsApp tidak dapat dihubungi.',
            'fallback_url' => 'https://wa.me/6281234567890',
            'sent_at' => null,
        ]);
    }
}
