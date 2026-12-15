<?php

namespace Tests\Feature;

use App\Models\Branch;
use Database\Seeders\BranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_card_without_data_renders_nothing_static(): void
    {
        $view = $this->blade('<x-branch-card />');

        $view->assertDontSee('Nabe Coffee Kusumanegara');
        $view->assertDontSee('Nabe Coffee Demangan');
        $view->assertDontSee('Nabe Coffee Soragan');
        $view->assertDontSee('Nabe Coffee Batikan');
        $view->assertDontSee('WhatsApp segera hadir');
        $view->assertDontSee('WhatsApp Belum Dikonfigurasi');
        $view->assertDontSee('· konfirmasi');
        $view->assertDontSee('https://wa.me/', false);
    }

    public function test_branch_card_uses_database_values_for_hours_maps_and_whatsapp(): void
    {
        $branch = Branch::create([
            'name' => 'Nabe Coffee Uji Peta',
            'address' => 'Jl. Uji Peta No. 77, Yogyakarta',
            'opens_at' => '08:30:00',
            'closes_at' => '21:15:00',
            'admin_whatsapp' => '0812-3456-7890',
            'maps_url' => 'https://maps.example.test/nabe-uji-peta',
        ]);

        $view = $this->blade('<x-branch-card :branch="$branch" />', ['branch' => $branch]);

        $view->assertSee('Nabe Coffee Uji Peta');
        $view->assertSee('Jl. Uji Peta No. 77, Yogyakarta');
        $view->assertSee('08.30–21.15');
        $view->assertSee('https://maps.example.test/nabe-uji-peta', false);
        $view->assertSee('https://wa.me/6281234567890', false);
        $view->assertSee('Hubungi WhatsApp');
        $view->assertDontSee('· konfirmasi');
    }

    public function test_branch_card_without_whatsapp_shows_professional_empty_state(): void
    {
        $branch = Branch::create([
            'name' => 'Nabe Coffee Tanpa Kontak',
            'address' => 'Jl. Tanpa Kontak No. 1, Yogyakarta',
            'opens_at' => '07:00:00',
            'closes_at' => '22:00:00',
            'admin_whatsapp' => null,
        ]);

        $view = $this->blade('<x-branch-card :branch="$branch" />', ['branch' => $branch]);

        $view->assertSee('Nabe Coffee Tanpa Kontak');
        $view->assertDontSee('https://wa.me/', false);
        $view->assertDontSee('WhatsApp segera hadir');
        $view->assertDontSee('WhatsApp Belum Dikonfigurasi');
    }

    public function test_official_branch_seeder_assigns_pm_whatsapp_numbers_with_shared_batikan_kusumanegara(): void
    {
        $this->seed(BranchSeeder::class);

        $byName = Branch::all()->keyBy('name');

        $this->assertSame('6282375534060', $byName['Nabe Coffee Soragan']->admin_whatsapp);
        $this->assertSame('62895378125684', $byName['Nabe Coffee Demangan']->admin_whatsapp);
        $this->assertSame('62895320865084', $byName['Nabe Coffee Batikan']->admin_whatsapp);
        $this->assertSame('62895320865084', $byName['Nabe Coffee Kusumanegara']->admin_whatsapp);
    }

    public function test_storefront_reflects_branch_database_changes_and_official_whatsapp_links(): void
    {
        $this->seed(BranchSeeder::class);
        $branch = Branch::where('name', 'Nabe Coffee Soragan')->firstOrFail();
        $branch->update([
            'name' => 'Nabe Coffee Soragan Diubah',
            'address' => 'Jl. Alamat Diubah No. 99, Bantul',
            'opens_at' => '06:45:00',
            'closes_at' => '20:30:00',
            'maps_url' => 'https://maps.example.test/soragan-diubah',
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Soragan Diubah');
        $response->assertSee('Jl. Alamat Diubah No. 99, Bantul');
        $response->assertSee('06.45');
        $response->assertSee('20.30');
        $response->assertSee('https://maps.example.test/soragan-diubah', false);
        // Ketiga pemetaan nomor resmi PM; Batikan dan Kusumanegara berbagi satu nomor.
        $response->assertSee('https://wa.me/6282375534060', false);
        $response->assertSee('https://wa.me/62895378125684', false);
        $response->assertSee('https://wa.me/62895320865084', false);
        $response->assertDontSee('WhatsApp segera hadir');
        $response->assertDontSee('WhatsApp Belum Dikonfigurasi');
        $response->assertDontSee('· konfirmasi');
    }

    public function test_official_branch_seeder_assigns_exterior_photos_and_homepage_renders_them(): void
    {
        $this->seed(BranchSeeder::class);

        $expected = [
            'Nabe Coffee Kusumanegara' => 'images/branches/kusumanegara.jpg',
            'Nabe Coffee Demangan' => 'images/branches/demangan.jpg',
            'Nabe Coffee Soragan' => 'images/branches/soragan.jpg',
            'Nabe Coffee Batikan' => 'images/branches/batikan.jpg',
        ];

        $byName = Branch::all()->keyBy('name');
        foreach ($expected as $name => $image) {
            $this->assertSame($image, $byName[$name]->image);
            $this->assertFileExists(public_path($image));
            $this->assertStringEndsWith($image, (string) $byName[$name]->imageUrl());
        }

        $response = $this->get('/');

        $response->assertOk();
        foreach ($expected as $image) {
            $response->assertSee($image, false);
        }
        $response->assertSee('object-cover', false);
        $response->assertSee('loading="lazy"', false);
        $response->assertDontSee('unsplash');
    }

    public function test_branch_card_falls_back_to_neutral_logo_when_image_missing_or_external(): void
    {
        foreach ([null, 'images/branches/tidak-ada.jpg', 'https://images.unsplash.com/photo-contoh'] as $image) {
            $branch = Branch::factory()->create([
                'name' => 'Nabe Coffee Tanpa Foto Valid',
                'image' => $image,
            ]);

            $this->assertNull($branch->imageUrl());

            $view = $this->blade('<x-branch-card :branch="$branch" />', ['branch' => $branch]);

            $view->assertSee('images/brand/logo-nabe-480.png', false);
            $view->assertDontSee('unsplash');
            $view->assertDontSee('images/branches/kusumanegara.jpg');
            $view->assertDontSee('images/branches/tidak-ada.jpg');
        }
    }

    public function test_branch_image_url_resolves_storage_upload_only_when_file_exists(): void
    {
        $this->assertNull(Branch::resolveImageUrl('storage/branches/belum-ada.jpg'));
        $this->assertNull(Branch::resolveImageUrl('branches/belum-ada.jpg'));

        $path = storage_path('app/public/branches/foto-uji-106.jpg');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, 'dummy');

        try {
            $this->assertStringEndsWith(
                'storage/branches/foto-uji-106.jpg',
                (string) Branch::resolveImageUrl('storage/branches/foto-uji-106.jpg')
            );
            $this->assertStringEndsWith(
                'storage/branches/foto-uji-106.jpg',
                (string) Branch::resolveImageUrl('branches/foto-uji-106.jpg')
            );
        } finally {
            unlink($path);
        }
    }

    public function test_branch_card_renders_valid_folded_map_svg_icon(): void
    {
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara']);

        $view = $this->blade('<x-branch-card :branch="$branch" />', ['branch' => $branch]);

        $view->assertSee('Peta Lokasi Google Maps');
        $view->assertDontSee('M9 6.75V15m6-6v8.25m.53 3.28', false);
        $view->assertSee('M9 6.75V15m6-6v8.25m.503 3.498', false);
    }

    public function test_every_official_branch_renders_a_day_and_night_pair_with_an_always_visible_map(): void
    {
        $this->seed(BranchSeeder::class);
        foreach ([
            'Kusumanegara' => ['kusumanegara.jpg', 'kusumanegara-night.jpg'],
            'Demangan' => ['demangan-day.jpg', 'demangan.jpg'],
            'Soragan' => ['soragan-day.jpg', 'soragan.jpg'],
            'Batikan' => ['batikan.jpg', 'batikan-night.jpg'],
        ] as $name => [$day, $night]) {
            $branch = Branch::where('name', 'Nabe Coffee '.$name)->firstOrFail();
            $view = $this->blade('<x-branch-card :branch="$branch" />', ['branch' => $branch]);

            $view->assertSeeInOrder([
                'images/branches/'.$day, $name.' pada siang hari',
                'images/branches/'.$night, $name.' pada malam hari',
                'data-day-switch', 'aria-pressed="true">Siang', 'aria-pressed="false">Malam',
                '<iframe', 'title="Peta Google Maps '.$branch->name.'"', 'output=embed', 'loading="lazy"', '</iframe>',
            ], false);
            $view->assertDontSee('<details', false);
            $view->assertDontSee('<summary', false);

            $size = getimagesize(public_path('images/branches/'.$day));
            $this->assertSame($size[3], getimagesize(public_path('images/branches/'.$night))[3]);
            $this->assertSame(2, substr_count((string) $view, $size[3]));
        }
    }
}
