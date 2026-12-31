<?php

namespace Tests\Feature;

use App\Services\Media\ImageVariants;
use Tests\TestCase;

class ImageVariantsTest extends TestCase
{
    public function test_foto_resmi_menawarkan_ukuran_kecil(): void
    {
        $this->assertSame(
            asset('images/menu-cutout/w200/affogato.webp').' 200w, '.asset('images/menu-cutout/w320/affogato.webp').' 320w, '.asset('images/menu-cutout/w540/affogato.webp').' 540w, '.asset('images/menu-cutout/affogato.webp').' 800w',
            ImageVariants::srcset(asset('images/menu-cutout/affogato.webp'), 800),
        );
        $this->assertSame(asset('images/branches/w1000/batikan.webp'), ImageVariants::url('images/branches/batikan.jpg', 700));

        $this->blade('<x-photo src="images/branches/batikan.jpg" sizes="50vw" width="1600" height="1280" alt="Batikan" />')
            ->assertSee('width="1600" height="1280"', false)
            ->assertSee('images/branches/w640/batikan.webp 640w', false)
            ->assertDontSee('batikan.jpg 1600w', false);
    }

    public function test_unggahan_admin_dan_alamat_asing_tetap_memakai_foto_aslinya(): void
    {
        foreach ([null, '', asset('storage/menus/foto.jpg'), 'https://contoh.test/images/branches/batikan.jpg', 'images/../branches/batikan.jpg'] as $image) {
            $this->assertNull(ImageVariants::srcset($image));
            $this->assertSame($image, ImageVariants::url($image, 640));
        }

        $this->blade('<x-photo :src="$src" sizes="50vw" alt="" />', ['src' => asset('storage/menus/foto.jpg')])
            ->assertSee('src="'.asset('storage/menus/foto.jpg').'"', false)
            ->assertDontSee('srcset', false);
    }

    public function test_setiap_foto_menu_dan_cabang_resmi_punya_ukuran_kecil(): void
    {
        $photos = [...glob(public_path('images/menu-cutout/*.webp')), ...glob(public_path('images/branches/*.jpg')), ...glob(public_path('images/signature/*.webp'))];
        $this->assertNotEmpty($photos);

        foreach ($photos as $photo) {
            $path = 'images/'.basename(dirname($photo)).'/'.basename($photo);
            $variants = ImageVariants::for($path);
            $this->assertNotEmpty($variants, $path);

            foreach ($variants as $width => $url) {
                $file = public_path(substr($url, strlen(asset(''))));
                $this->assertSame($width, getimagesize($file)[0], $file);
                $this->assertLessThan(filesize($photo), filesize($file), $file);
            }
        }
    }
}
