<?php

namespace Tests\Feature\Admin;

use App\Models\Menu;
use App\Models\Promotion;
use App\Services\Media\ImageVariants;
use App\Services\Media\PhotoStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\File\File;
use Tests\TestCase;

class PhotoStoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_foto_besar_disimpan_sebagai_webp_dengan_ukuran_kecil(): void
    {
        $path = PhotoStore::store(UploadedFile::fake()->image('besar.jpg', 2400, 1800), 'menus');

        $this->assertMatchesRegularExpression('#^menus/\w{40}\.webp$#', $path);
        $this->assertPhoto($path, 1600, 1200);
        $small = 'menus/w640/'.basename($path);
        $this->assertPhoto($small, 640, 480);

        $url = asset('storage/'.$path);
        $this->assertSame(asset('storage/'.$small).' 640w, '.$url.' 1600w', ImageVariants::srcset($url, 800));

        PhotoStore::delete($path);
        Storage::disk('public')->assertMissing([$path, $small]);
    }

    public function test_foto_tegak_dibatasi_sisi_terpanjangnya(): void
    {
        $this->assertPhoto(PhotoStore::store(UploadedFile::fake()->image('tegak.jpg', 1500, 3000), 'menus'), 800, 1600);
    }

    public function test_foto_kecil_tidak_diperbesar(): void
    {
        $path = PhotoStore::store(UploadedFile::fake()->image('kecil.png', 300, 200), 'promotions');

        $this->assertPhoto($path, 300, 200);
        Storage::disk('public')->assertMissing('promotions/w640/'.basename($path));
        $this->assertNull(ImageVariants::srcset('storage/'.$path));
    }

    public function test_foto_hp_yang_miring_ditegakkan_dan_metadatanya_hilang(): void
    {
        $upload = UploadedFile::fake()->image('hp.jpg', 400, 300);
        $jpeg = file_get_contents($upload->getPathname());
        // Orientation 6: kamera dipegang tegak, gambarnya tersimpan mendatar.
        $exif = "Exif\0\0II*\0".pack('VvvvVvvV', 8, 1, 0x0112, 3, 1, 6, 0, 0);
        $file = tempnam(sys_get_temp_dir(), 'uji');
        file_put_contents($file, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));
        $this->assertSame(6, exif_read_data($file)['Orientation']);

        $path = PhotoStore::store(new File($file), 'menus');
        unlink($file);

        $this->assertPhoto($path, 300, 400);
        $this->assertStringNotContainsString('Exif', Storage::disk('public')->get($path));
    }

    public function test_latar_transparan_tetap_transparan(): void
    {
        $image = imagecreatetruecolor(40, 40);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        $file = tempnam(sys_get_temp_dir(), 'uji');
        imagepng($image, $file);

        $path = PhotoStore::store(new File($file), 'menus');
        unlink($file);

        $result = imagecreatefromwebp(Storage::disk('public')->path($path));
        $this->assertSame(127, imagecolorsforindex($result, imagecolorat($result, 20, 20))['alpha']);
    }

    public function test_berkas_yang_tidak_bisa_dibuka_ditolak_dan_tidak_disimpan_mentah(): void
    {
        $path = PhotoStore::store(UploadedFile::fake()->createWithContent('rusak.jpg', '<?php echo 1; ?>'), 'menus');

        $this->assertFalse($path);
        $this->assertSame([], Storage::disk('public')->allFiles('menus'));
    }

    public function test_perintah_mengubah_unggahan_lama(): void
    {
        $old = UploadedFile::fake()->image('lama.jpg', 900, 600)->store('menus', 'public');
        $banner = UploadedFile::fake()->image('promo.png', 1000, 500)->store('promotions', 'public');
        $menus = Menu::factory()->count(2)->create(['photo' => $old]);
        $official = Menu::factory()->create(['photo' => 'images/menu-drive/affogato.jpg']);
        $promotion = Promotion::factory()->create(['banner' => $banner]);

        $this->artisan('photos:webp')->expectsOutputToContain('2 foto diubah')->assertSuccessful();

        $new = $menus[0]->fresh()->photo;
        $this->assertStringEndsWith('.webp', $new);
        $this->assertSame($new, $menus[1]->fresh()->photo);
        $this->assertStringEndsWith('.webp', $promotion->fresh()->banner);
        $this->assertSame('images/menu-drive/affogato.jpg', $official->fresh()->photo);
        Storage::disk('public')->assertMissing([$old, $banner]);
        Storage::disk('public')->assertExists([$new, $promotion->fresh()->banner]);

        $this->artisan('photos:webp')->expectsOutputToContain('0 foto diubah')->assertSuccessful();
    }

    private function assertPhoto(string $path, int $width, int $height): void
    {
        $size = getimagesizefromstring((string) Storage::disk('public')->get($path));
        $this->assertSame([$width, $height, 'image/webp'], [$size[0], $size[1], $size['mime']]);
    }
}
