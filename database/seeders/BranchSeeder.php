<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    public function run(): void
    {
        // Data asli dari docs/PRD.md §3 (sesuai laporan)
        $branches = [
            [
                'name' => 'Nabe Coffee Kusumanegara',
                'address' => 'Jl. Kusumanegara No.11, Semaki, Umbulharjo, Kota Yogyakarta 55166',
                'opens_at' => '07:00:00',
                'closes_at' => '23:59:59',
                // Nomor WA admin resmi dari PM (3 Des 2026): Batikan dan
                // Kusumanegara memakai satu nomor admin yang sama.
                'admin_whatsapp' => '62895320865084',
                'telegram_chat_id' => null,
                'pic_email' => null,
                'maps_url' => null,
                'image' => 'images/branches/kusumanegara.jpg',
            ],
            [
                'name' => 'Nabe Coffee Demangan',
                'address' => 'Jl. Demangan Baru, Mrican, Caturtunggal, Depok, Sleman 55281',
                'opens_at' => '07:00:00',
                'closes_at' => '23:59:59',
                'admin_whatsapp' => '62895378125684',
                'telegram_chat_id' => null,
                'pic_email' => null,
                'maps_url' => null,
                'image' => 'images/branches/demangan.jpg',
            ],
            [
                'name' => 'Nabe Coffee Soragan',
                'address' => 'Jl. Soragan No.29, Ngestiharjo, Kasihan, Bantul 55184',
                'opens_at' => '07:00:00',
                'closes_at' => '23:59:59',
                'admin_whatsapp' => '6282375534060',
                'telegram_chat_id' => null,
                'pic_email' => null,
                'maps_url' => null,
                'image' => 'images/branches/soragan.jpg',
            ],
            [
                'name' => 'Nabe Coffee Batikan',
                'address' => 'Jl. Batikan No.9, Umbulharjo, Kota Yogyakarta 55161',
                'opens_at' => '09:00:00',
                'closes_at' => '22:00:00',
                // Sama dengan Kusumanegara: satu nomor admin untuk dua cabang.
                'admin_whatsapp' => '62895320865084',
                'telegram_chat_id' => null,
                'pic_email' => null,
                'maps_url' => null,
                'image' => 'images/branches/batikan.jpg',
            ],
        ];

        foreach ($branches as $branch) {
            // Idempoten berdasarkan nama cabang tanpa menimpa perubahan admin
            // (telegram_chat_id, pic_email, maps_url, jam, alamat, dll.).
            $record = Branch::firstOrCreate(['name' => $branch['name']], $branch);

            // Isi kolom yang masih kosong dari data resmi (nomor WA, foto
            // tampak luar) tanpa menimpa konfigurasi yang sudah diubah admin.
            $fill = [];
            if ($record->admin_whatsapp === null && $branch['admin_whatsapp'] !== null) {
                $fill['admin_whatsapp'] = $branch['admin_whatsapp'];
            }
            if ($record->image === null && $branch['image'] !== null) {
                $fill['image'] = $branch['image'];
            }
            if ($fill !== []) {
                $record->update($fill);
            }
        }
    }
}
