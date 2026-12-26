<?php

namespace Tests\Feature\WhatsApp;

use App\Enums\ApplicationStatus;
use App\Enums\InquiryStatus;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\NotificationLog;
use App\Models\Reservation;
use App\Notifications\ReservationNotificationKind;
use App\Notifications\ReservationNotificationMessage;
use App\Services\Notifications\SubmissionCustomerNotifier;
use App\Services\WhatsApp\Bot\SubmissionDesk;
use App\Services\WhatsApp\FakeWhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGroupCommandHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Lamaran, proposal, dan partnership lewat grup WhatsApp admin. */
class WhatsAppBotSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private const GROUP = '120363012345678901@g.us';

    private Branch $demangan;

    private JobApplication $ariq;

    private Inquiry $proposal;

    private Inquiry $partnership;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['services.whatsapp.enabled' => true, 'services.whatsapp.admin_group_jid' => self::GROUP]);

        $this->demangan = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
        $soragan = Branch::factory()->create(['name' => 'Nabe Coffee Soragan']);
        $this->ariq = JobApplication::factory()->create([
            'job_opening_id' => JobOpening::factory()->create(['title' => 'Kitchen', 'branch_id' => $soragan->id])->id,
            'name' => 'Ariq Fairuza',
            'whatsapp' => '081211112222',
            'email' => 'ariq@example.com',
            'answers' => [
                ['label' => 'Bisa mulai kapan?', 'type' => 'date', 'answer' => '2027-01-04'],
                ['label' => 'Shift', 'type' => 'multiple', 'answer' => ['Pagi', 'Malam']],
                ['label' => 'Pengalaman', 'type' => 'long', 'answer' => null],
            ],
        ]);
        $this->proposal = Inquiry::factory()->proposal()->create([
            'name' => 'Nadia Putri',
            'organization' => 'Klub Rajut',
            'whatsapp' => '6285733334444',
            'email' => 'nadia@example.com',
            'branch_id' => $this->demangan->id,
            'message' => 'Kelas merajut untuk pemula.',
        ]);
        $this->partnership = Inquiry::factory()->create([
            'name' => 'Rian Supplier',
            'organization' => 'Kopi Rahasia',
            'whatsapp' => '6285755556666',
            'email' => 'rian@example.com',
            'message' => 'Penawaran harga khusus.',
        ]);
    }

    private function say(string $text, ?string $quoted = null, string $sender = 'dewi@lid'): ?string
    {
        return app(WhatsAppGroupCommandHandler::class)->handle(self::GROUP, $text, $quoted, $sender)['reply'];
    }

    private function announcement(JobApplication|Inquiry $record): string
    {
        return app(SubmissionDesk::class)->announcement($record->fresh());
    }

    /** @return list<array{0: string, 1: string}> */
    public static function lists(): array
    {
        return [
            ['lamaran', 'Ariq Fairuza'], ['Lamaran baru', 'Ariq Fairuza'], ['cek lamran', 'Ariq Fairuza'], ['carier', 'Ariq Fairuza'],
            ['lamaran soragan', 'Ariq Fairuza'], ['/lamaran', 'Ariq Fairuza'],
            ['proposal', 'Nadia Putri'], ['propsal demangan', 'Nadia Putri'], ['ada proposal masuk', 'Nadia Putri'],
            ['partnership', 'Rian Supplier'], ['partnersip', 'Rian Supplier'], ['kerja sama', 'Rian Supplier'],
        ];
    }

    #[DataProvider('lists')]
    public function test_daftar_dikenali(string $text, string $expected): void
    {
        $this->assertStringContainsString('*1.* *'.$expected.'*', (string) $this->say($text));
    }

    /** @return list<array{0: string}> */
    public static function chatter(): array
    {
        return array_map(fn (string $text): array => [$text], [
            'proposal capstone sudah dikirim', 'lamaran kerjaku ditolak', 'wawancara', 'dibahas', 'ditinjau', 'dibaca ya',
            'wawancara besok jam 10', 'dibahas nanti aja', 'review dulu ya', 'partnership sama siapa', 'besok masuk',
            'dibalas dong', 'interview kerja di mana', 'karier kamu gimana',
        ]);
    }

    #[DataProvider('chatter')]
    public function test_obrolan_biasa_didiamkan(string $text): void
    {
        $this->assertNull($this->say($text));
        $this->assertSame(ApplicationStatus::New, $this->ariq->fresh()->status);
        $this->assertSame(InquiryStatus::New, $this->proposal->fresh()->status);
    }

    public function test_filter_cabang_dan_yang_sudah_selesai_tidak_muncul(): void
    {
        $this->assertStringContainsString('Tidak ada yang menunggu', $this->say('lamaran demangan'));
        $this->ariq->opening->update(['branch_id' => null]);
        $this->assertStringContainsString('Ariq Fairuza', $this->say('lamaran demangan'));

        $this->ariq->update(['status' => ApplicationStatus::Rejected]);
        $this->assertStringNotContainsString('Ariq Fairuza', $this->say('lamaran'));
    }

    public function test_detail_lamaran_dan_proposal_memuat_kontak_dan_isinya(): void
    {
        $list = $this->say('lamaran');
        $this->assertStringNotContainsString('81211112222', $list);

        $detail = $this->say('1');
        $this->assertStringContainsString('WA: +6281211112222', $detail);
        $this->assertStringContainsString('Email: ariq@example.com', $detail);
        $this->assertStringContainsString('Bisa mulai kapan? 4 Januari 2027', $detail);
        $this->assertStringContainsString('Shift: Pagi, Malam', $detail);
        $this->assertStringContainsString('Pengalaman: -', $detail);
        $this->assertStringContainsString($this->ariq->adminUrl(), $detail);
        $this->assertStringNotContainsString($this->ariq->cv, $detail);

        // Pesan lama di grup menulis kodenya dengan "Kode:".
        $this->assertStringContainsString('Kitchen', $this->say('detail', "*ARIQ*\n├ Posisi: Kitchen\n└ Kode: {$this->ariq->code}"));

        $detail = $this->say('detail', $this->announcement($this->proposal));
        foreach (['Kelas Merajut', 'WA: +6285733334444', 'Klub Rajut', '25 orang', 'Kelas merajut untuk pemula.'] as $text) {
            $this->assertStringContainsString($text, $detail);
        }
    }

    public function test_partnership_di_grup_hanya_nama_dan_jenisnya(): void
    {
        $messages = [
            $this->announcement($this->partnership),
            $this->say('partnership'),
            $this->say('1'),
            $this->say('detail rian'),
            $this->say('dibahas', $this->announcement($this->partnership)),
        ];

        foreach ($messages as $message) {
            $this->assertStringContainsString('Rian Supplier', $message);
            foreach (['85755556666', 'rian@example.com', 'Kopi Rahasia', 'Penawaran'] as $secret) {
                $this->assertStringNotContainsString($secret, $message);
            }
        }
        $this->assertSame(InquiryStatus::Discussing, $this->partnership->fresh()->status);
    }

    public function test_menandai_status_mengirim_satu_email_dan_hanya_bisa_maju(): void
    {
        $this->assertStringContainsString('ditandai *Ditinjau*', $this->say('ditinjau', $this->announcement($this->ariq)));
        $this->assertStringContainsString('sudah berstatus Ditinjau', $this->say('ditinjau', $this->announcement($this->ariq)));
        $this->assertSame(1, NotificationLog::query()->where('kind', SubmissionCustomerNotifier::KIND_APPLICATION_STATUS)->count());

        $this->say('lamaran');
        $this->assertStringContainsString('ditandai *Wawancara*', $this->say('wawancara 1'));
        $this->assertStringContainsString('ubah lewat web', $this->say('ditinjau', $this->announcement($this->ariq)));
        $this->assertSame(ApplicationStatus::Interview, $this->ariq->fresh()->status);
        $this->assertSame(2, NotificationLog::query()->where('kind', SubmissionCustomerNotifier::KIND_APPLICATION_STATUS)->count());

        $this->assertStringContainsString('ditandai *Dibahas*', $this->say($this->proposal->code.' dibahas'));
        $this->assertStringContainsString('tidak dipakai untuk proposal', $this->say('wawancara', $this->announcement($this->proposal)));
    }

    public function test_pilihan_dari_nama_atau_salah_ketik_ditanyakan_dulu(): void
    {
        $this->assertStringContainsString('Balas *ya* atau *tidak*', $this->say('wawancara ariq'));
        $this->assertStringContainsString('tidak jadi', $this->say('tidak'));
        $this->assertStringContainsString('Balas *ya* atau *tidak*', $this->say('wawncara', $this->announcement($this->ariq)));
        $this->assertSame(ApplicationStatus::New, $this->ariq->fresh()->status);

        $this->assertNull($this->say('ya', null, 'bagus@lid'));
        $this->assertStringContainsString('ditandai *Wawancara*', $this->say('ya'));
        $this->assertNull($this->say('ya'));
    }

    public function test_terima_dan_tolak_diarahkan_ke_web(): void
    {
        foreach (['terima', 'acc', 'konfirmasi', 'tolak belum cocok', 'batal'] as $text) {
            $this->assertStringContainsString($this->ariq->adminUrl(), $this->say($text, $this->announcement($this->ariq)), $text);
        }
        $this->assertStringContainsString('hanya untuk reservasi', $this->say('checkin', $this->announcement($this->ariq)));
        $this->assertSame(ApplicationStatus::New, $this->ariq->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_nama_yang_ada_di_reservasi_dan_lamaran_diberi_pilihan(): void
    {
        $reservation = $this->reservation('Ariq Santoso');

        $this->assertStringContainsString('YANG MANA?', $this->say('detail ariq'));
        $this->assertStringContainsString('DETAIL RESERVASI', $this->say('1'));
        $this->assertStringContainsString('DETAIL LAMARAN', $this->say('2'));

        $message = ReservationNotificationMessage::whatsappGroupBody($reservation, ReservationNotificationKind::NEW_RESERVATION);
        $this->assertStringContainsString('hanya untuk lamaran', $this->say('wawancara', $message));
    }

    public function test_alasan_batal_yang_memuat_hari_ini_tidak_berubah(): void
    {
        $reservation = $this->reservation('Bima');
        $this->say('batal hari ini tutup', ReservationNotificationMessage::whatsappGroupBody($reservation, ReservationNotificationKind::NEW_RESERVATION));

        $this->assertSame('hari ini tutup', $reservation->fresh()->cancel_reason);
    }

    public function test_kode_di_jawaban_pelamar_tidak_ikut_terpilih(): void
    {
        $this->ariq->update(['answers' => [['label' => 'Cerita', 'type' => 'long', 'answer' => "halo\n{$this->proposal->code}\n1. {$this->proposal->code}"]]]);
        $this->say('ditinjau', $this->say('detail '.$this->ariq->code));

        $this->assertSame(ApplicationStatus::Reviewed, $this->ariq->fresh()->status);
        $this->assertSame(InquiryStatus::New, $this->proposal->fresh()->status);
    }

    public function test_ringkasan_pagi_menyebut_yang_belum_dibaca(): void
    {
        $fake = new FakeWhatsAppGateway(false);
        $this->app->instance(WhatsAppGateway::class, $fake);
        $this->artisan('app:send-daily-digest')->assertExitCode(0);

        $this->assertStringContainsString('Belum dibaca: *1* lamaran, *1* proposal, *1* partnership', $fake->sent[0]['message']);
    }

    private function reservation(string $name): Reservation
    {
        $date = today('Asia/Jakarta')->addDay()->toDateString();

        return Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $this->demangan->id,
            'capacity_slot_id' => CapacitySlot::factory()->create(['branch_id' => $this->demangan->id, 'date' => $date])->id,
            'customer_id' => Customer::factory()->create(['name' => $name])->id,
            'reservation_date' => $date,
        ]);
    }
}
