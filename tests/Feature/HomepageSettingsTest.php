<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Menu;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HomepageSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const NAMES = ['Eskopsu Nabe', 'Eskopsu Honey', 'Eskopsu Aren', 'Eskopsu Salted Caramel'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function owner(): User
    {
        $this->withSession(['two_factor.passed' => true]);

        return User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function save(array $content): TestResponse
    {
        return $this->actingAs($this->owner())
            ->from(route('admin.homepage-content.edit'))
            ->put(route('admin.homepage-content.update'), ['content' => $content]);
    }

    private function menu(string $name, array $extra = []): Menu
    {
        return Menu::factory()->create([
            'name' => $name, 'category' => 'coffee', 'price' => 20000, 'photo' => null, 'tags' => ['Eskopsu'], ...$extra,
        ]);
    }

    /** @return list<string> nama menu di bagian pilihan beranda, sesuai urutan */
    private function shown(): array
    {
        preg_match_all('/data-name="([^"]+)"/', (string) $this->get('/')->assertOk()->getContent(), $match);

        return $match[1];
    }

    public function test_bawaan_sama_seperti_sebelum_ada_pilihan(): void
    {
        foreach (array_reverse(self::NAMES) as $name) {
            $this->menu($name);
        }

        $this->assertSame(self::NAMES, $this->shown());
        $response = $this->get('/')
            ->assertSee('<span>ESKOPSU.</span>', false)
            ->assertSee('Kopi susu khas Nabe dengan rasa lembut dan manis.')
            ->assertSee('Kopi susu dengan paduan karamel manis dan asin.')
            ->assertSee('Mulai Rp20.000');

        foreach (['nabe', 'honey', 'aren', 'salted-caramel'] as $flavor) {
            $response->assertSee('images/signature/eskopsu-'.$flavor.'.webp', false)
                ->assertSee('data-flavor="eskopsu-'.$flavor.'"', false);
        }
    }

    public function test_owner_memilih_menu_dan_urutannya(): void
    {
        $this->menu('Matcha Uji', ['tags' => ['Teh hijau pilihan'], 'photo' => 'menus/matcha.webp']);
        $this->menu('Latte Uji');
        $this->menu('Eskopsu Nabe');
        Storage::disk('public')->put('menus/matcha.webp', 'foto');

        $this->save(['featured' => [
            ['name' => 'Matcha Uji', 'description' => ''],
            ['name' => '', 'description' => 'tanpa menu'],
            ['name' => 'Latte Uji', 'description' => 'Latte pilihan kami.'],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(['Matcha Uji', 'Latte Uji'], $this->shown());
        $this->get('/')
            ->assertSee('Teh hijau pilihan.')
            ->assertSee('Latte pilihan kami.')
            ->assertSee('<span>PICKS.</span>', false)
            // Tanpa gambar khusus, foto menunya sendiri yang dipakai.
            ->assertSee('src="'.asset('storage/menus/matcha.webp').'"', false)
            ->assertSee('drink-cup is-framed', false)
            ->assertSee('drink-cup is-empty', false)
            ->assertDontSee('images/signature/', false);
    }

    public function test_menyimpan_teks_saja_tidak_mengubah_pilihan_menu(): void
    {
        $this->menu('Latte Uji');
        $this->save(['featured' => [['name' => 'Latte Uji']]]);

        $this->save(['promo_title' => 'PROMO BARU.']);

        $this->assertSame(['Latte Uji'], $this->shown());
    }

    public function test_pilihan_kosong_menyembunyikan_bagian_menu(): void
    {
        $this->menu('Eskopsu Nabe');
        $this->save(['featured' => [['name' => null, 'description' => null]]])->assertSessionHasNoErrors();

        $this->get('/')->assertOk()->assertDontSee('id="signature"', false);
    }

    public function test_pilihan_tidak_sah_ditolak(): void
    {
        $this->menu('Latte Uji');
        $this->menu('Habis Uji', ['is_available' => false]);

        $this->save(['featured' => [['name' => 'Latte Uji'], ['name' => 'Latte Uji']]])->assertSessionHasErrors('content.featured.1.name');
        $this->save(['featured' => [['name' => 'Habis Uji']]])->assertSessionHasErrors('content.featured.0.name');
        $this->save(['featured' => [['name' => 'Latte Uji', 'description' => str_repeat('a', 121)]]])->assertSessionHasErrors('content.featured.0.description');
        $this->save(['featured' => array_fill(0, 5, ['name' => null])])->assertSessionHasErrors('content.featured');
    }

    public function test_menu_pilihan_yang_tidak_tersedia_dilewati_dan_diperingatkan(): void
    {
        $this->menu('Eskopsu Nabe');
        $this->menu('Eskopsu Honey', ['is_available' => false]);

        $this->assertSame(['Eskopsu Nabe'], $this->shown());
        $this->actingAs($this->owner())->get(route('admin.homepage-content.edit'))->assertOk()
            ->assertSee('Tidak tampil di beranda karena sedang tidak tersedia')
            ->assertSee('Eskopsu Honey, Eskopsu Aren, Eskopsu Salted Caramel')
            ->assertSee('Eskopsu Honey (tidak tersedia)');

        // Menyimpan ulang tidak membuang menu yang sedang habis.
        $this->save(['featured' => [['name' => 'Eskopsu Honey'], ['name' => 'Eskopsu Nabe']]])->assertSessionHasNoErrors();
        Menu::where('name', 'Eskopsu Honey')->update(['is_available' => true]);
        $this->assertSame(['Eskopsu Honey', 'Eskopsu Nabe'], $this->shown());
    }

    public function test_ganti_nama_menu_ikut_mengubah_pilihan_bila_nama_lama_habis(): void
    {
        $branches = Branch::factory()->count(2)->create();
        [$first, $second] = [
            $this->menu('Eskopsu Nabe', ['branch_id' => $branches[0]->id, 'photo' => 'images/menu-drive/eskopsu-nabe.jpg']),
            $this->menu('Eskopsu Nabe', ['branch_id' => $branches[1]->id, 'photo' => 'images/menu-drive/eskopsu-nabe.jpg']),
        ];
        $rename = fn (Menu $menu) => $this->actingAs($this->owner())->put(route('admin.menus.update', $menu), [
            'branch_id' => $menu->branch_id, 'name' => 'Eskopsu Original', 'category' => 'coffee', 'price' => 20000, 'is_available' => '1',
        ])->assertSessionHasNoErrors();

        $rename($first);
        $this->assertSame(['Eskopsu Nabe'], $this->shown());

        $rename($second);
        $this->assertSame(['Eskopsu Original'], $this->shown());
        $this->get('/')
            ->assertSee('Kopi susu khas Nabe dengan rasa lembut dan manis.')
            // Foto resminya sama, jadi gambar khususnya tetap dipakai.
            ->assertSee('images/signature/eskopsu-nabe.webp', false);
    }

    public function test_instagram_dipakai_di_semua_tempat(): void
    {
        $check = function (string $url, string $handle): void {
            foreach (['/', '/career', '/status', '/privasi'] as $page) {
                $this->get($page)->assertOk()->assertSee('href="'.$url.'"', false)->assertSee('Instagram '.$handle);
            }
            // Tanpa lowongan terbuka, halaman Career mengarahkan ke Instagram.
            $this->get('/career')->assertSee('href="'.$url.'" target="_blank" rel="noopener" class="font-bold text-primary underline underline-offset-4">Instagram Nabe', false);
            $this->postJson(route('chatbot.message'), ['message' => 'ada promo?'])
                ->assertOk()->assertSee('Instagram '.$handle);
        };

        $check('https://www.instagram.com/nabecoffee.id/', '@nabecoffee.id');

        $this->save(['instagram_url' => 'https://instagram.com/nabe.baru?igsh=abc'])->assertSessionHasNoErrors();
        $check('https://instagram.com/nabe.baru?igsh=abc', '@nabe.baru');

        $this->save(['instagram_url' => ''])->assertSessionHasNoErrors();
        $check('https://www.instagram.com/nabecoffee.id/', '@nabecoffee.id');
    }

    public function test_bantuan_di_cek_status_memakai_instagram_dari_pengaturan(): void
    {
        $this->save(['instagram_url' => 'https://www.instagram.com/nabe.baru/']);
        $branch = Branch::factory()->create(['admin_whatsapp' => null]);
        $reservation = Reservation::factory()->create([
            'branch_id' => $branch->id,
            'customer_id' => Customer::factory()->create(['phone' => '081234567899'])->id,
        ]);

        $this->followingRedirects()->post('/status/cek', [
            'reservation_code' => $reservation->reservation_code,
            'phone' => '081234567899',
        ])->assertOk()
            ->assertSee('href="https://www.instagram.com/nabe.baru/"', false)
            ->assertSee('Bantuan Admin (@nabe.baru)');
    }

    #[DataProvider('badUrls')]
    public function test_alamat_selain_profil_instagram_ditolak(string $url): void
    {
        $this->save(['instagram_url' => $url])->assertSessionHasErrors('content.instagram_url');
    }

    /** @return array<string, array{string}> */
    public static function badUrls(): array
    {
        return [
            'http' => ['http://www.instagram.com/nabe/'],
            'domain lain' => ['https://example.com/nabe'],
            'domain mirip' => ['https://instagram.com.example.com/nabe'],
            'tanpa nama akun' => ['https://www.instagram.com/'],
            'bukan profil' => ['https://www.instagram.com/p/abc123/'],
            'skrip' => ['javascript:alert(1)'],
        ];
    }

    public function test_cabang_utama_bawaan_pilihan_dan_cadangan(): void
    {
        $first = Branch::factory()->create(['name' => 'Nabe Coffee Alfa', 'address' => 'Jalan Alfa 1', 'admin_whatsapp' => '081111111111']);
        $soragan = Branch::factory()->create(['name' => 'Nabe Coffee Soragan', 'address' => 'Jalan Soragan 29', 'admin_whatsapp' => '082222222222']);
        $third = Branch::factory()->create(['name' => 'Nabe Coffee Gama', 'address' => 'Jalan Gama 3', 'admin_whatsapp' => '083333333333']);
        $check = function (Branch $branch, string $phone): void {
            $this->get('/status')->assertSee('Cabang Utama ('.str_replace('Nabe Coffee ', '', $branch->name).')')
                ->assertSee($branch->address)->assertSee('https://wa.me/'.$phone, false);
            $this->get('/privasi')->assertSee('https://wa.me/'.$phone, false);
        };

        $check($soragan, '6282222222222');

        $this->save(['main_branch_id' => $third->id])->assertSessionHasNoErrors();
        $check($third, '6283333333333');

        $third->delete();
        $check($first, '6281111111111');

        $this->save(['main_branch_id' => 999999])->assertSessionHasErrors('content.main_branch_id');
    }

    public function test_hanya_owner_yang_boleh_mengubah(): void
    {
        $this->get(route('admin.homepage-content.edit'))->assertRedirect(route('login'));

        $this->withSession(['two_factor.passed' => true]);
        $admin = User::factory()->branchAdmin()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->actingAs($admin)->put(route('admin.homepage-content.update'), [
            'content' => ['instagram_url' => 'https://www.instagram.com/lain/'],
        ])->assertForbidden();

        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
