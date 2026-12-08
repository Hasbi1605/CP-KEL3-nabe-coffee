<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Akun awal Owner dan Admin Cabang.
 *
 * Kredensial TIDAK ditulis di kode. Atur lewat environment:
 *
 *   SEED_OWNER_NAME="Owner Nabe Coffee"
 *   SEED_OWNER_EMAIL=owner@domain-kamu
 *   SEED_OWNER_PASSWORD=<password dari password manager>
 *   SEED_BRANCH_ADMIN_PASSWORD=<password admin cabang>
 *
 * Tanpa password pada environment, pembuatan akun dilewati dengan aman
 * (dicatat sebagai peringatan) agar akun berpassword tekaan tidak pernah
 * tercipta di lingkungan mana pun, termasuk produksi. Lingkungan testing
 * memakai kredensial uji deterministik internal, bukan kredensial asli.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $isTesting = app()->environment('testing');

        $ownerEmail = (string) (config('seeding.owner_email') ?? ($isTesting ? 'owner@nabe.coffee' : ''));
        $ownerName = (string) (config('seeding.owner_name') ?: 'Owner Nabe Coffee');
        $ownerPassword = (string) (config('seeding.owner_password') ?? ($isTesting ? 'password' : ''));
        $adminPassword = (string) (config('seeding.branch_admin_password') ?? ($isTesting ? 'password' : ''));

        if ($ownerEmail === '' || $ownerPassword === '') {
            $this->command?->warn('UserSeeder: SEED_OWNER_EMAIL/SEED_OWNER_PASSWORD belum diatur; akun owner tidak dibuat.');

            return;
        }

        User::firstOrCreate(
            ['email' => $ownerEmail],
            [
                'name' => $ownerName,
                'password' => Hash::make($ownerPassword),
                'role' => 'owner',
                'branch_id' => null,
            ],
        );

        if ($adminPassword === '') {
            $this->command?->warn('UserSeeder: SEED_BRANCH_ADMIN_PASSWORD belum diatur; akun admin cabang tidak dibuat.');

            return;
        }

        foreach (Branch::all() as $branch) {
            $slug = Str::slug(str_replace('Nabe Coffee ', '', $branch->name));

            User::firstOrCreate(
                ['email' => 'admin-'.$slug.'@nabe.coffee'],
                [
                    'name' => 'Admin '.$branch->name,
                    'password' => Hash::make($adminPassword),
                    'role' => 'branch_admin',
                    'branch_id' => $branch->id,
                ],
            );
        }
    }
}
