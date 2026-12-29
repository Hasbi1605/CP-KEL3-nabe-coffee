<?php

namespace Tests\Feature;

use App\Models\JobOpening;
use App\Models\User;
use App\Services\Menu\HomepageContentService;
use App\Services\Payment\PaymentSettingsService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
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

    public function test_pdf_publik_menolak_berkas_palsu_dan_konten_aktif_berbahaya_namun_menerima_cv_asli_dengan_tautan(): void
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

        // 2) PDF dengan skrip /JavaScript dan /OpenAction -> ditolak.
        $maliciousPdfs = [
            "%PDF-1.7\n1 0 obj << /Type /Catalog /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >> endobj\n%%EOF\n",
            "%PDF-1.7\n1 0 obj << /Type /Action /S /Launch /F (cmd.exe) >> endobj\n%%EOF\n",
            "%PDF-1.7\n1 0 obj << /Type /EmbeddedFile >> endobj\n%%EOF\n",
            "%PDF-1.7\n1 0 obj << /Type /Annot /Subtype /RichMedia >> endobj\n%%EOF\n",
        ];

        foreach ($maliciousPdfs as $idx => $payload) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$idx}"])
                ->post(route('career.store', $opening), $base + [
                    'cv' => UploadedFile::fake()->createWithContent("jahat-{$idx}.pdf", $payload),
                ])
                ->assertSessionHasErrors('cv');
        }

        // 3) PDF asli standar yang memuat tautan /URI (mis. LinkedIn) + stream biner acak -> DITERIMA.
        $validCv = "%PDF-1.4\n1 0 obj << /Type /Annot /Subtype /Link /A << /S /URI /URI (https://linkedin.com/in/rina) >> >> endobj\n"
            ."2 0 obj << /Length 20 >>\nstream\nrandom/AA/JSbinary\nendstream\nendobj\n%%EOF\n";

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.50'])
            ->post(route('career.store', $opening), $base + [
                'cv' => UploadedFile::fake()->createWithContent('cv-asli.pdf', $validCv),
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('job_applications', 1);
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

    public function test_maps_url_cabang_hanya_mengizinkan_domain_resmi_google_maps(): void
    {
        $owner = $this->verifiedOwner();
        $session = ['two_factor.passed' => true, 'auth.password_confirmed_at' => now()->timestamp];

        $base = [
            'name' => 'Nabe Coffee Uji Maps',
            'address' => 'Jl. Uji No. 1',
            'opens_at' => '08:00',
            'closes_at' => '22:00',
        ];

        // Domain luar / spoofing subdomain -> ditolak.
        foreach ([
            'https://evil.example/maps',
            'https://maps.google.com.evil.example/?q=nabe',
            'https://phishing-google.com/maps',
        ] as $badUrl) {
            $this->actingAs($owner)->withSession($session)
                ->post(route('admin.branches.store'), $base + ['maps_url' => $badUrl])
                ->assertSessionHasErrors('maps_url');
        }

        // Domain resmi Google Maps -> diterima.
        $this->actingAs($owner)->withSession($session)
            ->post(route('admin.branches.store'), $base + [
                'maps_url' => 'https://maps.app.goo.gl/abcd1234',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('branches', [
            'name' => 'Nabe Coffee Uji Maps',
            'maps_url' => 'https://maps.app.goo.gl/abcd1234',
        ]);
    }

    public function test_cms_homepage_dan_payment_settings_memakai_cache_lock_saat_menulis(): void
    {
        $homepageLock = Cache::lock('cms:homepage-content', 10);
        $this->assertTrue($homepageLock->get());

        try {
            $this->expectException(LockTimeoutException::class);
            // Atur waktu tunggu minimum lewat refleksi/override tidak diperlukan; lock akan timeout setelah 3 dtk.
            // Uji langsung dengan payment lock terpisah di tes ini menggunakan cache store array.
            app(HomepageContentService::class)->update(['outlet_info_title' => 'Terkunci']);
        } finally {
            $homepageLock->release();
        }
    }

    public function test_payment_settings_service_memakai_cache_lock_saat_menulis(): void
    {
        $paymentLock = Cache::lock('cms:payment-settings', 10);
        $this->assertTrue($paymentLock->get());

        try {
            $this->expectException(LockTimeoutException::class);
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
