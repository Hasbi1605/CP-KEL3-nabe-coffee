<?php

namespace Tests\Feature;

use App\Models\JobOpening;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LinkPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_links_show_image_title_and_description(): void
    {
        $this->assertFileExists(public_path('images/brand/pratinjau-nabe.jpg'));

        $this->get('/')
            ->assertSee('<meta property="og:image" content="'.asset('images/brand/pratinjau-nabe.jpg').'">', false)
            ->assertSee('<meta property="og:title" content="Nabe Coffee Jogja — Light Up Your Day · Kafe &amp; Reservasi 4 Cabang">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);

        $this->get(route('menu.index'))->assertSee('<meta property="og:title" content="Menu &amp; Harga Nabe Coffee Jogja — Katalog Lengkap">', false);
    }

    public function test_job_opening_title_is_escaped_in_preview(): void
    {
        $opening = JobOpening::factory()->create(['title' => 'Barista "Senior" <b>']);

        $this->get(route('career.show', $opening))
            ->assertOk()
            ->assertSee('content="Lowongan Barista &quot;Senior&quot; &lt;b&gt; di Nabe Coffee.', false)
            ->assertDontSee('Lowongan Barista "Senior" <b>', false);
    }
}
