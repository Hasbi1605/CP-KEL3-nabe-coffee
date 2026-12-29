<?php

namespace Tests\Feature;

use App\Models\JobOpening;
use App\Models\User;
use App\Services\Menu\HomepageContentService;
use App\Services\Payment\PaymentSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SecurityUploadAndCmsHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function verifiedOwner(): User
    {
        return User::factory()->owner()->create([
            'password' => 'SandiOwnerKuat#2026',
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function test_pdf_publik_menolak_berkas_palsu_dan_konten_aktif_termasuk_escape_compact_objstm_dan_stream_besar(): void
    {
        $opening = JobOpening::factory()->create();

        $base = [
            'name' => 'Rina Pelamar',
            'whatsapp' => '081234567890',
            'email' => 'rina@example.com',
        ];

        // 1) Polyglot / HTML berkedok PDF tanpa magic bytes %PDF- -> ditolak.
        $this->post(route('career.store', $opening), $base + [
            'cv' => UploadedFile::fake()->createWithContent('cv.pdf', '<html><script>alert(1)</script></html>'),
        ])->assertSessionHasErrors('cv');

        // 2) Berbagai payload aktif berbahaya (compact, #xx hex escape, FlateDecode /ObjStm, setelah stream 1.2 MB, stream palsu).
        $objStmJs = gzcompress('10 0 <</Type/Action/S/JavaScript/JS(app.alert(1))>>');
        $objStmLaunch = gzcompress('10 0 <</Type/Action/S/Launch/F(cmd.exe)>>');
        $largeStreamPayload = str_repeat('ABCD1234', 150_000); // ~1.2 MB stream biner

        $maliciousPdfs = [
            'openaction-js' => "%PDF-1.7\n1 0 obj << /Type /Catalog /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >> endobj\n%%EOF\n",
            'compact-launch' => "%PDF-1.7\n1 0 obj<</S/Launch/F(cmd.exe)>>endobj\n%%EOF\n",
            'hex-javascript' => "%PDF-1.7\n1 0 obj << /S /J#61vaScript /J#53 (app.alert(1)) >> endobj\n%%EOF\n",
            'openaction-uri' => "%PDF-1.7\n1 0 obj << /Type /Catalog /OpenAction << /S /URI /URI (https://evil.example) >> >> endobj\n%%EOF\n",
            'objstm-js' => "%PDF-1.7\n1 0 obj <</Type/ObjStm/N 1/First 5/Filter/FlateDecode/Length ".strlen($objStmJs).">>\nstream\n{$objStmJs}\nendstream\nendobj\n%%EOF\n",
            'objstm-launch' => "%PDF-1.7\n1 0 obj <</Type/ObjStm/N 1/First 5/Filter/FlateDecode/Length ".strlen($objStmLaunch).">>\nstream\n{$objStmLaunch}\nendstream\nendobj\n%%EOF\n",
            'after-large-stream' => "%PDF-1.7\n1 0 obj <</Length ".strlen($largeStreamPayload).">>\nstream\n{$largeStreamPayload}\nendstream\nendobj\n2 0 obj <</S /Launch /F (cmd.exe)>> endobj\n%%EOF\n",
            'fake-stream-smuggle' => "%PDF-1.7\n% fake >>\nstream\n1 0 obj <</S /Launch /F (cmd.exe)>> endobj\nendstream\n%%EOF\n",
            'comment-paren-bypass-objstm' => "%PDF-1.7\n%(\n1 0 obj <</Type/ObjStm/N 1/First 5/Filter/FlateDecode/Length ".strlen($objStmJs).">>\nstream\n{$objStmJs}\nendstream\nendobj\n%%EOF\n",
            'embedded-file' => "%PDF-1.7\n1 0 obj << /Type /EmbeddedFile >> endobj\n%%EOF\n",
            'richmedia' => "%PDF-1.7\n1 0 obj << /Type /Annot /Subtype /RichMedia >> endobj\n%%EOF\n",
        ];

        $idx = 1;
        foreach ($maliciousPdfs as $label => $payload) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$idx}"])
                ->post(route('career.store', $opening), $base + [
                    'cv' => UploadedFile::fake()->createWithContent("jahat-{$label}.pdf", $payload),
                ]);
            $response->assertSessionHasErrors('cv');
            $this->assertDatabaseCount('job_applications', 0);
            $idx++;
        }

        // 3) PDF sah dengan /ObjStm yang byte terakhir checksum zlib-nya bernilai 0x0A dan 0x0D -> TIDAK terpotong & DITERIMA!
        $checksumEndsWith = function (int $byte): string {
            for ($n = 0; $n < 5000; $n++) {
                $z = gzcompress('10 0 <</Type/Page/Note('.bin2hex(pack('N', $n)).')>>');
                if (ord($z[strlen($z) - 1]) === $byte) {
                    return $z;
                }
            }
            $this->fail('Gagal membuat stream zlib berakhiran byte 0x'.dechex($byte));
        };
        $objStm0A = $checksumEndsWith(0x0A);
        $objStm0D = $checksumEndsWith(0x0D);

        $safePhotoStream = str_repeat('IMGDATA/AA/JS/', 50_000); // ~700 KB biner aman
        $validCv = "%PDF-1.7\n"
            ."1 0 obj << /Type /Catalog /Pages 2 0 R /OpenAction [1 0 R /XYZ null null 0] >> endobj\n"
            ."2 0 obj << /Type /Annot /Subtype /Link /A << /S /URI /URI (https://linkedin.com/in/js/rina) >> >> endobj\n"
            ."3 0 obj << /Type /Encoding /Differences [97 /aa /js] >> endobj\n"
            .'4 0 obj <</Type/ObjStm/N 1/First 5/Filter/FlateDecode/Length '.strlen($objStm0A).">>\nstream\n{$objStm0A}\nendstream\nendobj\n"
            .'5 0 obj <</Type/ObjStm/N 1/First 5/Filter/FlateDecode/Length '.strlen($objStm0D).">>\nstream\n{$objStm0D}\nendstream\nendobj\n"
            .'6 0 obj <</Subtype/Image/Length '.strlen($safePhotoStream).">>\nstream\n{$safePhotoStream}\nendstream\nendobj\n"
            ."%%EOF\n";

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.50'])
            ->post(route('career.store', $opening), $base + [
                'cv' => UploadedFile::fake()->createWithContent('cv-asli.pdf', $validCv),
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('job_applications', 1);
    }

    public function test_pdf_rekayasa_dos_openaction_dan_banjir_stream_ditolak_cepat_di_bawah_1_detik(): void
    {
        $opening = JobOpening::factory()->create();
        $base = [
            'name' => 'Uji DoS',
            'whatsapp' => '081234567891',
            'email' => 'dos@example.com',
        ];

        // 1) Banjir /OpenAction N 0 R (dulu kuadratik > 25 detik).
        $openActionFlood = "%PDF-1.7\n".str_repeat('/OpenAction 1 0 R ', 4000)."\n1 0 obj << /S /GoTo >> endobj\n%%EOF\n";
        $t1 = microtime(true);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.61'])
            ->post(route('career.store', $opening), $base + [
                'cv' => UploadedFile::fake()->createWithContent('dos-openaction.pdf', $openActionFlood),
            ])
            ->assertSessionHasErrors('cv');
        $this->assertLessThan(1.0, microtime(true) - $t1);

        // 2) Banjir >>stream berulang hampir 1.8 MB (dulu kuadratik > 25 detik).
        $streamFlood = "%PDF-1.7\n<<".str_repeat("A>>\nstream\n", 150_000)."\n%%EOF\n";
        $t2 = microtime(true);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.62'])
            ->post(route('career.store', $opening), $base + [
                'cv' => UploadedFile::fake()->createWithContent('dos-stream.pdf', $streamFlood),
            ])
            ->assertSessionHasErrors('cv');
        $this->assertLessThan(1.0, microtime(true) - $t2);

        // 3) Banjir komentar %\n polos (~1.6 MB, tanpa \r -> dulu memicu strpos("\r") ke EOF O(N^2)).
        $commentFlood = "%PDF-1.7\n".str_repeat("%\n", 800_000)."1 0 obj<<>>endobj\n%%EOF\n";
        $t3 = microtime(true);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.63'])
            ->post(route('career.store', $opening), [
                'name' => 'Uji Komentar Polos',
                'whatsapp' => '081234567892',
                'email' => 'dos-comment-plain@example.com',
                'cv' => UploadedFile::fake()->createWithContent('dos-comment-plain.pdf', $commentFlood),
            ])
            ->assertSessionHasNoErrors();
        $this->assertLessThan(1.0, microtime(true) - $t3);

        // 4) Banjir komentar %\n terkompresi di dalam /ObjStm (~4 KB di wire -> ~3.6 MB terdekompresi).
        $compressedCommentFlood = gzcompress(str_repeat("%\n", 1_800_000));
        $objStmCommentFlood = "%PDF-1.7\n1 0 obj <</Type/ObjStm/N 1/First 0/Filter/FlateDecode/Length ".strlen($compressedCommentFlood).">>\nstream\n{$compressedCommentFlood}\nendstream\nendobj\n%%EOF\n";
        $t4 = microtime(true);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.64'])
            ->post(route('career.store', $opening), [
                'name' => 'Uji Komentar ObjStm',
                'whatsapp' => '081234567893',
                'email' => 'dos-comment-objstm@example.com',
                'cv' => UploadedFile::fake()->createWithContent('dos-comment-objstm.pdf', $objStmCommentFlood),
            ])
            ->assertSessionHasNoErrors();
        $this->assertLessThan(1.0, microtime(true) - $t4);
    }

    public function test_pdf_publik_ditolak_saat_kuota_folder_privat_penuh(): void
    {
        config()->set('services.uploads.max_private_bytes', 100);

        Storage::disk('local')->put('applications/existing.pdf', str_repeat('A', 90));
        $opening = JobOpening::factory()->create();

        $this->post(route('career.store', $opening), [
            'name' => 'Rina Pelamar',
            'whatsapp' => '081234567890',
            'email' => 'rina@example.com',
            'cv' => UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"),
        ])->assertSessionHasErrors('cv');

        $this->assertDatabaseCount('job_applications', 0);
    }

    public function test_maps_url_cabang_hanya_mengizinkan_domain_dan_path_resmi_google_maps(): void
    {
        $owner = $this->verifiedOwner();
        $session = ['two_factor.passed' => true, 'auth.password_confirmed_at' => now()->timestamp];

        $base = [
            'name' => 'Nabe Coffee Uji Maps',
            'address' => 'Jl. Uji No. 1',
            'opens_at' => '08:00',
            'closes_at' => '22:00',
        ];

        // Domain luar, spoofing subdomain, traversal, maupun open-redirect google.com/url & goo.gl umum -> ditolak.
        foreach ([
            'https://evil.example/maps',
            'https://maps.google.com.evil.example/?q=nabe',
            'https://phishing-google.com/maps',
            'https://www.google.com/url?q=https://evil.example',
            'https://www.google.com/maps/../url?q=https://evil.example',
            'https://www.google.com/maps/%2e%2e/url?q=https://evil.example',
            'https://www.google.com/maps/%252e%252e/url?q=https://evil.example',
            'https://www.google.com/mapsx',
            'https://maps.google.com/url?q=https://evil.example',
            'https://maps.google.com/%75rl?q=https://evil.example',
            'https://goo.gl/bukan-maps',
        ] as $badUrl) {
            $this->actingAs($owner)->withSession($session)
                ->post(route('admin.branches.store'), $base + ['maps_url' => $badUrl])
                ->assertSessionHasErrors('maps_url');
        }

        // Domain & path resmi Google Maps -> diterima.
        $this->actingAs($owner)->withSession($session)
            ->post(route('admin.branches.store'), $base + [
                'maps_url' => 'https://www.google.com/maps/place/Nabe+Coffee',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('branches', [
            'name' => 'Nabe Coffee Uji Maps',
            'maps_url' => 'https://www.google.com/maps/place/Nabe+Coffee',
        ]);
    }

    public function test_webhook_secret_kosong_di_env_tetap_fallback_ke_gateway_secret(): void
    {
        $prevGateway = getenv('WHATSAPP_GATEWAY_SECRET');
        $prevWebhook = getenv('WHATSAPP_WEBHOOK_SECRET');

        try {
            putenv('WHATSAPP_GATEWAY_SECRET=gw-rahasia-uji');
            putenv('WHATSAPP_WEBHOOK_SECRET=');
            $_ENV['WHATSAPP_GATEWAY_SECRET'] = 'gw-rahasia-uji';
            $_ENV['WHATSAPP_WEBHOOK_SECRET'] = '';
            $_SERVER['WHATSAPP_GATEWAY_SECRET'] = 'gw-rahasia-uji';
            $_SERVER['WHATSAPP_WEBHOOK_SECRET'] = '';

            $services = require base_path('config/services.php');
            $this->assertSame('gw-rahasia-uji', $services['whatsapp']['webhook_secret']);

            putenv('WHATSAPP_WEBHOOK_SECRET=wh-terpisah-uji');
            $_ENV['WHATSAPP_WEBHOOK_SECRET'] = 'wh-terpisah-uji';
            $_SERVER['WHATSAPP_WEBHOOK_SECRET'] = 'wh-terpisah-uji';

            $servicesSplit = require base_path('config/services.php');
            $this->assertSame('wh-terpisah-uji', $servicesSplit['whatsapp']['webhook_secret']);
        } finally {
            foreach (['WHATSAPP_GATEWAY_SECRET' => $prevGateway, 'WHATSAPP_WEBHOOK_SECRET' => $prevWebhook] as $k => $v) {
                if ($v === false) {
                    putenv($k);
                    unset($_ENV[$k], $_SERVER[$k]);
                } else {
                    putenv("{$k}={$v}");
                    $_ENV[$k] = $v;
                    $_SERVER[$k] = $v;
                }
            }
        }
    }

    public function test_cms_homepage_dan_payment_settings_mengembalikan_validation_exception_saat_lock_penuh(): void
    {
        $homepageLock = Cache::lock('cms:homepage-content', 10);
        $this->assertTrue($homepageLock->get());

        try {
            $this->expectException(ValidationException::class);
            app(HomepageContentService::class)->update(['outlet_info_title' => 'Terkunci']);
        } finally {
            $homepageLock->release();
        }
    }

    public function test_payment_settings_service_mengembalikan_validation_exception_saat_lock_penuh(): void
    {
        $paymentLock = Cache::lock('cms:payment-settings', 10);
        $this->assertTrue($paymentLock->get());

        try {
            $this->expectException(ValidationException::class);
            app(PaymentSettingsService::class)->update([
                'dp_required' => true,
                'dp_type' => 'percent',
                'dp_percent' => 30,
                'dp_fixed_amount' => 50000,
            ]);
        } finally {
            $paymentLock->release();
        }
    }

    public function test_pesan_masa_tunggu_login_dan_step_up_mencerminkan_limiter_yang_benar_benar_penuh(): void
    {
        $owner = $this->verifiedOwner();

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/login', [
                'email' => $owner->email,
                'password' => 'salah-'.$i,
            ])->assertSessionHasErrors('email');
        }

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'SandiOwnerKuat#2026',
        ])->assertSessionHasErrors('email');

        $message = (string) session('errors')->first('email');
        preg_match('/(\d+)\s+detik/', $message, $match);
        $this->assertNotEmpty($match[1] ?? null);
        $this->assertLessThanOrEqual(60, (int) $match[1]);

        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($owner)->withSession(['two_factor.passed' => true])
                ->post(route('admin.password.confirm.store'), ['current_password' => 'salah-'.$i])
                ->assertSessionHasErrors('current_password');
        }

        $this->actingAs($owner)->withSession(['two_factor.passed' => true])
            ->post(route('admin.password.confirm.store'), ['current_password' => 'SandiOwnerKuat#2026'])
            ->assertSessionHasErrors('current_password');

        $confirmMsg = (string) session('errors')->first('current_password');
        preg_match('/(\d+)\s+detik/', $confirmMsg, $confirmMatch);
        $this->assertNotEmpty($confirmMatch[1] ?? null);
        $this->assertLessThanOrEqual(60, (int) $confirmMatch[1]);
    }
}
