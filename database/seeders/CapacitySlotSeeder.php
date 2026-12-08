<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\CapacitySlot;
use Illuminate\Database\Seeder;

class CapacitySlotSeeder extends Seeder
{
    /**
     * 3 sesi harian deterministik yang berada di dalam jam operasional seluruh cabang
     * (termasuk Batikan 09.00–22.00) tanpa ketergantungan Faker (--no-dev aman).
     *
     * @var list<array{start_time: string, end_time: string, max_quota: int, estimated_walk_in: int}>
     */
    public const DEFAULT_SESSIONS = [
        [
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'max_quota' => 30,
            'estimated_walk_in' => 4,
        ],
        [
            'start_time' => '13:00:00',
            'end_time' => '16:00:00',
            'max_quota' => 30,
            'estimated_walk_in' => 5,
        ],
        [
            'start_time' => '17:00:00',
            'end_time' => '21:00:00',
            'max_quota' => 30,
            'estimated_walk_in' => 5,
        ],
    ];

    public function run(): void
    {
        // Hari ini (0) hingga +7 hari ke depan, 3 sesi per hari per cabang.
        // Memakai firstOrCreate agar idempoten dan tidak menimpa perubahan kuota admin.
        foreach (Branch::all() as $branch) {
            for ($day = 0; $day <= 7; $day++) {
                $date = now()->addDays($day)->format('Y-m-d');

                foreach (self::DEFAULT_SESSIONS as $session) {
                    $exists = CapacitySlot::query()
                        ->where('branch_id', $branch->id)
                        ->whereDate('date', $date)
                        ->where('start_time', $session['start_time'])
                        ->where('end_time', $session['end_time'])
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    CapacitySlot::create([
                        'branch_id' => $branch->id,
                        'date' => $date,
                        'start_time' => $session['start_time'],
                        'end_time' => $session['end_time'],
                        'max_quota' => $session['max_quota'],
                        'estimated_walk_in' => $session['estimated_walk_in'],
                    ]);
                }
            }
        }
    }
}
