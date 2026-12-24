<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BranchPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->withSession(['two_factor.passed' => true]);
        $this->actingAs(User::factory()->owner()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]));
    }

    /** @return array<string, mixed> */
    private function data(array $extra = []): array
    {
        return ['name' => 'Nabe Coffee Uji', 'opens_at' => '07:00', 'closes_at' => '22:00', ...$extra];
    }

    public function test_foto_diunggah_dan_tampil_di_beranda_beserta_ukuran_kecil(): void
    {
        $this->post(route('admin.branches.store'), $this->data(['photo' => UploadedFile::fake()->image('cabang.jpg', 1800, 1200)]))
            ->assertSessionHasNoErrors();

        $branch = Branch::sole();
        $small = 'branches/w640/'.basename($branch->image);
        $this->assertStringStartsWith('branches/', $branch->image);
        Storage::disk('public')->assertExists([$branch->image, $small]);

        $this->get('/')->assertOk()
            ->assertSee(asset('storage/'.$branch->image), false)
            ->assertSee(asset('storage/'.$small).' 640w', false);
    }

    public function test_foto_baru_mengganti_dan_menghapus_foto_lama(): void
    {
        $this->post(route('admin.branches.store'), $this->data(['photo' => UploadedFile::fake()->image('a.jpg', 900, 600)]));
        $branch = Branch::sole();
        $old = $branch->image;

        // Menyimpan tanpa foto baru tidak mengubah apa pun.
        $this->put(route('admin.branches.update', $branch), $this->data())->assertSessionHasNoErrors();
        $this->assertSame($old, $branch->refresh()->image);

        $this->put(route('admin.branches.update', $branch), $this->data(['photo' => UploadedFile::fake()->image('b.jpg', 900, 600)]))
            ->assertSessionHasNoErrors();

        $this->assertNotSame($old, $branch->refresh()->image);
        Storage::disk('public')->assertMissing([$old, 'branches/w640/'.basename($old)]);
        Storage::disk('public')->assertExists($branch->image);
    }

    public function test_foto_bisa_dihapus_dan_ikut_terhapus_bersama_cabang(): void
    {
        $this->post(route('admin.branches.store'), $this->data(['photo' => UploadedFile::fake()->image('a.jpg', 900, 600)]));
        $branch = Branch::sole();
        $old = $branch->image;

        $this->put(route('admin.branches.update', $branch), $this->data(['remove_photo' => '1']));
        $this->assertNull($branch->refresh()->image);
        Storage::disk('public')->assertMissing($old);

        $this->put(route('admin.branches.update', $branch), $this->data(['photo' => UploadedFile::fake()->image('b.jpg', 900, 600)]));
        $path = $branch->refresh()->image;
        $this->delete(route('admin.branches.destroy', $branch))->assertRedirect(route('admin.branches.index'));
        Storage::disk('public')->assertMissing([$path, 'branches/w640/'.basename($path)]);
    }

    public function test_foto_bawaan_repo_tidak_pernah_dihapus_dari_disk(): void
    {
        $asset = 'images/branches/soragan.jpg';
        Storage::disk('public')->put($asset, 'penanda');
        $branch = Branch::factory()->create(['image' => $asset]);

        $this->put(route('admin.branches.update', $branch), $this->data(['remove_photo' => '1']));
        $this->assertNull($branch->refresh()->image);

        $branch->update(['image' => $asset]);
        $this->delete(route('admin.branches.destroy', $branch));

        Storage::disk('public')->assertExists($asset);
        $this->assertFileExists(public_path($asset));
    }

    public function test_berkas_yang_bukan_foto_atau_terlalu_besar_ditolak(): void
    {
        foreach ([
            UploadedFile::fake()->create('menu.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->image('besar.jpg')->size(2049),
            UploadedFile::fake()->create('gambar.gif', 10, 'image/gif'),
        ] as $file) {
            $this->post(route('admin.branches.store'), $this->data(['photo' => $file]))->assertSessionHasErrors('photo');
        }

        $this->assertDatabaseCount('branches', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_form_cabang_menyediakan_unggahan_foto(): void
    {
        $branch = Branch::factory()->create(['image' => 'images/branches/soragan.jpg']);

        $this->get(route('admin.branches.create'))->assertSee('multipart/form-data', false)->assertDontSee('remove_photo');
        $this->get(route('admin.branches.edit', $branch))
            ->assertSee('multipart/form-data', false)
            ->assertSee(asset('images/branches/soragan.jpg'), false)
            ->assertSee('name="remove_photo"', false);
    }
}
