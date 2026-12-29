<?php

namespace Tests\Feature;

use App\Enums\NotificationStatus;
use App\Jobs\SendSubmissionNotification;
use App\Mail\ReservationNotificationMail;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/** Cek status dan notifikasi staf untuk lamaran serta pengajuan (8.4, 8.5). */
class SubmissionStatusAndNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        config(['services.telegram.enabled' => true, 'services.telegram.bot_token' => 'test-token', 'services.telegram.branch_chat_ids' => []]);
    }

    private function branch(string $suffix = 'A'): Branch
    {
        return Branch::factory()->create([
            'name' => 'Nabe Coffee '.$suffix,
            'telegram_chat_id' => '-100'.$suffix,
            'pic_email' => strtolower($suffix).'@nabe.test',
        ]);
    }

    private function user(string $role, ?Branch $branch = null): User
    {
        return User::factory()->create([
            'role' => $role,
            'branch_id' => $branch?->id,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function loginAs(User $user): void
    {
        $this->withSession(['two_factor.passed' => true])->actingAs($user);
    }

    private function apply(JobOpening $opening): TestResponse
    {
        return $this->post(route('career.store', $opening), [
            'name' => 'Bagas Putra',
            'whatsapp' => '0812 3456 7890',
            'email' => 'bagas@example.com',
            'cv' => UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"),
            'answers' => ['q1' => 'jawaban-rahasia'],
        ]);
    }

    private function propose(Branch $branch): TestResponse
    {
        return $this->post(route('proposal.store'), $this->contact('Acara komunitas') + [
            'event_name' => 'Malam Puisi',
            'event_date' => now()->addWeek()->toDateString(),
            'guests' => 40,
            'branch_id' => $branch->id,
        ]);
    }

    /** @return array<string, string> */
    private function contact(string $category): array
    {
        return [
            'name' => 'Sinta Ayu',
            'organization' => 'Roti Pagi',
            'whatsapp' => '0812-3456-7890',
            'email' => 'sinta@example.com',
            'category' => $category,
            'message' => 'Kami ingin bekerja sama dengan Nabe.',
        ];
    }

    private function lookup(string $code, string $phone = '+62 812 3456 7890'): TestResponse
    {
        return $this->followingRedirects()->post(route('reservation.status.lookup'), ['reservation_code' => $code, 'phone' => $phone]);
    }

    public function test_status_lamaran_tampil_tanpa_catatan_cv_dan_jawaban(): void
    {
        $opening = JobOpening::factory()->create(['title' => 'Barista Senja', 'branch_id' => $this->branch()->id]);
        $application = JobApplication::factory()->create(['job_opening_id' => $opening->id, 'note' => 'catatan-internal', 'status' => 'rejected']);

        $this->lookup(strtolower($application->code), '6281234567890')->assertOk()
            ->assertSee($application->code)->assertSee('Barista Senja')->assertSee('Belum bisa kami lanjutkan kali ini')
            ->assertSee($application->created_at->translatedFormat('j F Y'))
            ->assertDontSee('catatan-internal')->assertDontSee('contoh.pdf')->assertDontSee('Minggu depan')
            ->assertDontSee('Ditolak');
    }

    public function test_status_proposal_dan_partnership(): void
    {
        $proposal = Inquiry::factory()->proposal()->create(['status' => 'discussing', 'note' => 'catatan-internal']);
        $partnership = Inquiry::factory()->create(['status' => 'approved', 'category' => 'Lokasi', 'note' => 'catatan-internal']);

        $this->lookup($proposal->code)->assertSee('Kelas Merajut')->assertSee('Sedang kami bahas')
            ->assertSee($proposal->branch->name)->assertDontSee('catatan-internal');
        $this->lookup($partnership->code)->assertSee('Lokasi')->assertSee('Pengajuanmu disetujui')
            ->assertDontSee('Kelas Merajut')->assertDontSee('catatan-internal');
    }

    public function test_nomor_salah_atau_kode_beda_jenis_ditolak_dengan_pesan_sama(): void
    {
        $application = JobApplication::factory()->create();
        $inquiry = Inquiry::factory()->create();
        $suffix = substr($application->code, 4);

        foreach ([
            [$application->code, '089999999999'],
            [$inquiry->code, '089999999999'],
            ['PAR-'.$suffix, '081234567890'],
            ['JOB-'.substr($inquiry->code, 4), '081234567890'],
            ['JOB-TIDAKADA', '081234567890'],
        ] as [$code, $phone]) {
            $this->lookup($code, $phone)->assertSee('Data tidak ditemukan.')->assertDontSee('id="submission-result"', false);
            $this->assertNull(session('verified_submission'));
        }
    }

    public function test_cek_kode_lain_menggantikan_sesi_dan_reset_menghapusnya(): void
    {
        $application = JobApplication::factory()->create();
        session()->put(['verified_reservation_id' => 1, 'verified_reservation_code' => 'NABE-X']);

        $this->lookup($application->code);
        $this->assertNull(session('verified_reservation_id'));
        $this->assertSame($application->id, session('verified_submission')['id']);

        $this->lookup('NABE-20260101-0001');
        $this->assertNull(session('verified_submission'));

        $this->lookup($application->code);
        $this->post(route('reservation.status.reset'));
        $this->assertNull(session('verified_submission'));
    }

    public function test_tanda_terima_menautkan_cek_status(): void
    {
        $response = $this->apply(JobOpening::factory()->create());

        $this->followRedirects($response)->assertSee(route('reservation.status'), false)->assertSee('Simpan kode ini.');
    }

    public function test_lowongan_tutup_410_noindex_dan_draf_404(): void
    {
        JobOpening::factory()->create(['title' => 'Kasir Masih Buka']);
        $closed = JobOpening::factory()->create(['status' => 'closed']);
        $late = JobOpening::factory()->create(['closes_at' => today()->subDay()]);
        $draft = JobOpening::factory()->create(['status' => 'draft']);

        foreach ([$closed, $late] as $opening) {
            $this->get(route('career.show', $opening))->assertStatus(410)
                ->assertHeader('X-Robots-Tag', 'noindex')
                ->assertSee('LOWONGAN SUDAH DITUTUP.')->assertSee('Kasir Masih Buka');
            $this->apply($opening)->assertRedirect(route('career.show', $opening));
        }
        $this->get(route('career.show', $draft))->assertNotFound();
        $this->assertDatabaseCount('job_applications', 0);
        $this->assertDatabaseCount('notification_logs', 0);
    }

    public function test_lamaran_cabang_hanya_ke_email_owner_tanpa_data_pribadi(): void
    {
        $branch = $this->branch();
        $this->branch('B');
        $owner = $this->user('owner');

        $this->apply(JobOpening::factory()->create(['branch_id' => $branch->id]));
        $application = JobApplication::sole();

        $this->assertSame([$owner->email], NotificationLog::where('kind', 'new_application')->orderBy('id')->pluck('recipient')->all());
        $this->assertSame(1, $application->notificationLogs()->where('kind', 'new_application')->where('status', NotificationStatus::Sent)->count());
        $this->assertDatabaseHas('notification_logs', [
            'subject_id' => $application->id,
            'kind' => 'application_received',
            'recipient' => 'bagas@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);
        Http::assertNothingSent();
        Mail::assertSent(ReservationNotificationMail::class, fn ($mail): bool => $mail->hasTo($owner->email));
        Mail::assertNotSent(ReservationNotificationMail::class, fn ($mail): bool => $mail->hasTo('a@nabe.test'));

        $message = NotificationLog::where('kind', 'new_application')->first()->message;
        foreach ([$application->code, 'Bagas Putra', 'Barista', route('admin.applications.show', $application)] as $part) {
            $this->assertStringContainsString($part, $message);
        }
        foreach (['3456', 'bagas@example.com', 'jawaban-rahasia', '.pdf'] as $secret) {
            $this->assertStringNotContainsString($secret, $message);
        }
    }

    public function test_proposal_ke_cabang_sedangkan_partnership_dan_lowongan_umum_ke_semua_owner(): void
    {
        $branch = $this->branch();
        $owners = [$this->user('owner')->email, $this->user('owner')->email];
        $disabled = $this->user('owner');
        $disabled->forceFill(['disabled_at' => now()])->save();
        $this->user('branch_admin', $branch);

        $this->propose($branch)->assertSessionHasNoErrors();
        $this->assertSame(['-100A', 'a@nabe.test'], Inquiry::sole()->notificationLogs()->where('kind', 'new_inquiry')->orderBy('id')->pluck('recipient')->all());

        Http::fake();
        NotificationLog::query()->delete();
        $this->post(route('partnership.store'), $this->contact('Supplier'))->assertSessionHasNoErrors();
        $this->apply(JobOpening::factory()->create());

        $this->assertSame(4, NotificationLog::where('channel', 'email')->whereIn('recipient', $owners)->count());
        $this->assertFalse(NotificationLog::where('recipient', $disabled->email)->exists());
        $this->assertSame(0, NotificationLog::where('channel', 'telegram')->count());
    }

    public function test_tujuan_kosong_dicatat_gagal_lalu_bisa_dikirim_ulang(): void
    {
        $branch = Branch::factory()->create(['telegram_chat_id' => null, 'pic_email' => null]);
        $this->propose($branch)->assertSessionHasNoErrors();

        $this->assertSame([
            'Telegram chat ID cabang belum dikonfigurasi.',
            'Email penanggung jawab cabang belum dikonfigurasi.',
        ], NotificationLog::where('kind', 'new_inquiry')->orderBy('id')->pluck('last_error')->all());
        $this->assertSame(2, NotificationLog::where('kind', 'new_inquiry')->where('status', NotificationStatus::Failed)->count());

        $branch->update(['pic_email' => 'baru@nabe.test']);
        $log = NotificationLog::where('kind', 'new_inquiry')->where('channel', 'email')->sole();
        $this->loginAs($this->user('branch_admin', $branch));
        $this->post(route('admin.notifications.retry', $log))->assertSessionHas('success');

        $this->assertSame(NotificationStatus::Sent, $log->refresh()->status);
        $this->assertSame('baru@nabe.test', $log->recipient);
    }

    public function test_proposal_tidak_mencatat_telegram_saat_telegram_nonaktif(): void
    {
        config(['services.telegram.enabled' => false]);
        $this->propose($this->branch())->assertSessionHasNoErrors();

        $log = NotificationLog::where('kind', 'new_inquiry')->sole();
        $this->assertSame('email', $log->channel);
        $this->assertSame(NotificationStatus::Sent, $log->status);
        Http::assertNothingSent();
    }

    public function test_tanpa_akun_owner_tercatat_gagal(): void
    {
        $this->post(route('partnership.store'), $this->contact('Supplier'));

        $this->assertSame('Email Owner belum tersedia.', NotificationLog::where('kind', 'new_inquiry')->sole()->last_error);
    }

    public function test_kirim_ulang_mengantre_job_pengajuan(): void
    {
        Queue::fake();
        $inquiry = Inquiry::factory()->create();
        $log = $inquiry->notificationLogs()->create(['kind' => 'new_inquiry', 'recipient' => 'x@nabe.test', 'channel' => 'email', 'status' => 'failed']);
        $this->loginAs($this->user('owner'));

        $this->post(route('admin.notifications.retry', $log))->assertSessionHas('success');

        Queue::assertPushed(SendSubmissionNotification::class, fn ($job): bool => $job->notificationLogId === $log->id);
    }

    public function test_kegagalan_notifikasi_tidak_menggagalkan_kiriman(): void
    {
        $branch = $this->branch();
        config(['services.telegram.bot_token' => '']);

        $this->propose($branch)->assertSessionHasNoErrors()->assertSessionHas('inquiry');
        // Kanal email staf tetap jalan walau Telegram gagal.
        $this->assertSame(NotificationStatus::Sent, NotificationLog::where('kind', 'new_inquiry')->where('channel', 'email')->sole()->status);

        NotificationLog::creating(fn () => throw new RuntimeException('log rusak'));
        $this->apply(JobOpening::factory()->create(['branch_id' => $branch->id]))
            ->assertSessionHasNoErrors()->assertSessionHas('application');
        $this->assertDatabaseCount('job_applications', 1);
    }

    public function test_log_admin_cabang_terisolasi(): void
    {
        [$mine, $other] = [$this->branch(), $this->branch('B')];
        $this->user('owner');
        $records = [
            'own' => Inquiry::factory()->proposal()->create(['branch_id' => $mine->id]),
            // Lamaran khusus Owner walau lowongannya untuk cabang ini.
            'application' => JobApplication::factory()->create(['job_opening_id' => JobOpening::factory()->create(['branch_id' => $mine->id])]),
            'ownProposal' => Inquiry::factory()->proposal()->create(['branch_id' => $mine->id]),
            'foreign' => JobApplication::factory()->create(['job_opening_id' => JobOpening::factory()->create(['branch_id' => $other->id])]),
            'foreignProposal' => Inquiry::factory()->proposal()->create(['branch_id' => $other->id]),
            'general' => JobApplication::factory()->create(),
            // Cabang terisi pun partnership tetap hanya untuk Owner.
            'partnership' => Inquiry::factory()->create(['branch_id' => $mine->id]),
        ];
        $logs = array_map(fn ($record) => $record->notificationLogs()->create([
            'kind' => 'new', 'recipient' => 'x@nabe.test', 'channel' => 'email', 'status' => 'failed',
        ]), $records);

        $this->loginAs($this->user('branch_admin', $mine));
        $page = $this->get(route('admin.notifications.index'))->assertOk()->assertSee('Coba kirim ulang');
        foreach ($records as $key => $record) {
            str_starts_with($key, 'own')
                ? $page->assertSee($record->code)
                : $page->assertDontSee($record->code);
        }
        $this->get(route('admin.notifications.index', ['search' => $records['partnership']->code]))->assertDontSee('x@nabe.test');
        foreach (['application', 'foreign', 'foreignProposal', 'general', 'partnership'] as $key) {
            $this->post(route('admin.notifications.retry', $logs[$key]))->assertForbidden();
        }

        $this->loginAs($this->user('owner'));
        $this->get(route('admin.notifications.index'))->assertSee($records['partnership']->code)->assertSee($records['general']->code);
        $this->get(route('admin.notifications.index', ['branch_id' => $other->id]))
            ->assertSee($records['foreignProposal']->code)->assertDontSee($records['own']->code);

        $this->delete(route('admin.applications.destroy', $records['application']));
        $this->assertModelMissing($logs['application']);
    }

    public function test_tautan_whatsapp_admin_mengikuti_status(): void
    {
        $application = JobApplication::factory()->create(['status' => 'interview']);
        $inquiry = Inquiry::factory()->create(['status' => 'rejected']);
        $this->loginAs($this->user('owner'));

        $this->get(route('admin.applications.show', $application))->assertSee('Hubungi lewat WhatsApp')
            ->assertSee('https://wa.me/6281234567890?text=', false)->assertSee(rawurlencode('wawancara'), false);
        $this->get(route('admin.inquiries.show', $inquiry))->assertSee('Hubungi lewat WhatsApp')
            ->assertSee(rawurlencode('belum bisa kami lanjutkan'), false);
    }
}
