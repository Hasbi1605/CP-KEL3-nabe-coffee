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
                ['label' => 'Bisa mulai kapan?', 'type' => 'multiple', 'answer' => ['Pagi', 'Malam']],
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

    public function test_nomor_tidak_menunjuk_daftar_lama_setelah_daftar_kosong(): void
    {
        $this->proposal->update(['status' => InquiryStatus::Rejected]);

        foreach (['proposal', 'pending', 'hari ini'] as $empty) {
            $this->assertStringContainsString('Ariq Fairuza', (string) $this->say('lamaran'));
            $this->assertStringNotContainsString('*1.*', (string) $this->say($empty));
            $this->assertNull($this->say('1'), $empty);
            $this->assertStringContainsString('tidak ada di daftar terakhir', (string) $this->say('/detail 1'), $empty);
        }
    }

    public function test_filter_cabang_dan_yang_sudah_selesai_tidak_muncul(): void
    {
        $this->assertStringContainsString('Tidak ada yang menunggu', $this->say('lamaran demangan'));
        $this->ariq->opening->update(['branch_id' => null]);
        $this->assertStringContainsString('Ariq Fairuza', $this->say('lamaran demangan'));

        $this->ariq->update(['status' => ApplicationStatus::Rejected]);
        $this->assertStringNotContainsString('Ariq Fairuza', $this->say('lamaran'));
    }

    public function test_detail_proposal_memuat_kontak_dan_isinya(): void
    {
        $this->assertStringNotContainsString('85733334444', $this->say('proposal'));

        // Pesan lama di grup menulis kodenya dengan "Kode:".
        $old = "*NADIA*\n├ Tentang: Kelas Merajut\n└ Kode: {$this->proposal->code}";
        foreach ([$this->say('1'), $this->say('detail', $old), $this->say('detail', $this->announcement($this->proposal))] as $detail) {
            foreach (['Kelas Merajut', 'WA: +6285733334444', 'Email: nadia@example.com', 'Klub Rajut', '25 orang', 'Kelas merajut untuk pemula.'] as $text) {
                $this->assertStringContainsString($text, $detail);
            }
        }
    }

    public function test_lamaran_di_grup_hanya_nama_posisi_dan_tautan(): void
    {
        $messages = [
            $this->announcement($this->ariq),
            $this->say('lamaran'),
            $this->say('1'),
            $this->say('detail ariq'),
            $this->say('detail', $this->announcement($this->ariq)),
        ];

        foreach ($messages as $message) {
            $this->assertStringContainsString('Ariq Fairuza', $message);
            $this->assertStringContainsString('Kitchen', $message);
            foreach (['81211112222', 'ariq@example.com', 'Bisa mulai kapan', 'Pagi', $this->ariq->cv] as $secret) {
                $this->assertStringNotContainsString($secret, $message);
            }
        }
        $this->assertStringContainsString($this->ariq->adminUrl(), $messages[2]);

        // Statusnya pun tidak bisa diubah dari grup.
        foreach (['ditinjau', 'wawancara', 'dibahas'] as $text) {
            $this->say($text, $this->announcement($this->ariq));
        }
        $this->assertSame(ApplicationStatus::New, $this->ariq->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_partnership_di_grup_hanya_nama_dan_jenisnya(): void
    {
        $messages = [
            $this->announcement($this->partnership),
            $this->say('partnership'),
            $this->say('1'),
            $this->say('detail rian'),
        ];

        foreach ($messages as $message) {
            $this->assertStringContainsString('Rian Supplier', $message);
            foreach (['85755556666', 'rian@example.com', 'Kopi Rahasia', 'Penawaran'] as $secret) {
                $this->assertStringNotContainsString($secret, $message);
            }
        }

        // Khusus Owner, jadi statusnya tidak bisa diubah dari grup.
        $this->assertStringNotContainsString('dibahas', $messages[0].$messages[1].$messages[2]);
        $this->assertStringContainsString($this->partnership->adminUrl(), $this->say('dibahas', $messages[0]));
        $this->assertNull($this->say('dibahas rian'));
        $this->assertSame(InquiryStatus::New, $this->partnership->fresh()->status);
    }

    public function test_proposal_disetujui_tetap_muncul_sampai_tempatnya_dipesan(): void
    {
        $this->proposal->update(['status' => InquiryStatus::Approved, 'event_date' => today()->addDays(5)]);

        $list = $this->say('proposal');
        $this->assertStringContainsString('Disetujui · tempat belum dipesan', $list);
        $this->assertStringNotContainsString('dibahas', $list);
        $this->assertStringContainsString('Pilih sesi dan pesan tempatnya lewat web', $this->say('1'));

        $this->reservation('Nadia Putri')->update(['inquiry_id' => $this->proposal->id]);
        $this->assertStringContainsString('Tidak ada yang menunggu', $this->say('proposal'));
    }

    public function test_menandai_dibahas_mengirim_satu_email_dan_hanya_bisa_maju(): void
    {
        $this->say('proposal');
        $this->assertStringContainsString('ditandai *Dibahas*', $this->say('dibahas 1'));
        $this->assertStringContainsString('sudah berstatus Dibahas', $this->say('dibahas', $this->announcement($this->proposal)));
        $this->assertStringContainsString('sudah berstatus Dibahas', $this->say($this->proposal->code.' dibahas'));
        $this->assertSame(1, NotificationLog::query()->where('kind', SubmissionCustomerNotifier::KIND_INQUIRY_STATUS)->count());

        $this->proposal->update(['status' => InquiryStatus::Approved]);
        $this->assertStringContainsString('ubah lewat web', $this->say('dibahas', $this->announcement($this->proposal)));
        $this->assertSame(InquiryStatus::Approved, $this->proposal->fresh()->status);
    }

    public function test_pilihan_dari_nama_atau_salah_ketik_ditanyakan_dulu(): void
    {
        $this->assertStringContainsString('Balas *ya* atau *tidak*', $this->say('dibahas nadia'));
        $this->assertStringContainsString('tidak jadi', $this->say('tidak'));
        $this->assertStringContainsString('Balas *ya* atau *tidak*', $this->say('dibahsa', $this->announcement($this->proposal)));
        $this->assertSame(InquiryStatus::New, $this->proposal->fresh()->status);

        $this->assertNull($this->say('ya', null, 'bagus@lid'));
        $this->assertStringContainsString('ditandai *Dibahas*', $this->say('ya'));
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
        $this->assertStringContainsString('hanya untuk proposal', $this->say('dibahas', $message));
    }

    public function test_alasan_batal_yang_memuat_hari_ini_tidak_berubah(): void
    {
        $reservation = $this->reservation('Bima');
        $this->say('batal hari ini tutup', ReservationNotificationMessage::whatsappGroupBody($reservation, ReservationNotificationKind::NEW_RESERVATION));

        $this->assertSame('hari ini tutup', $reservation->fresh()->cancel_reason);
    }

    public function test_kode_di_cerita_pengirim_tidak_ikut_terpilih(): void
    {
        $code = $this->partnership->code;
        $this->proposal->update(['message' => "halo\n{$code}\n1. {$code}"]);
        $this->say('dibahas', $this->say('detail '.$this->proposal->code));

        $this->assertSame(InquiryStatus::Discussing, $this->proposal->fresh()->status);
        $this->assertSame(InquiryStatus::New, $this->partnership->fresh()->status);
    }

    public function test_ringkasan_pagi_menyebut_yang_belum_dibaca(): void
    {
        $this->reservation('Bima')->update(['reservation_date' => today()->subDays(3)]);
        $fake = new FakeWhatsAppGateway(false);
        $this->app->instance(WhatsAppGateway::class, $fake);
        $this->artisan('app:send-daily-digest')->assertExitCode(0);

        $this->assertStringContainsString('Belum dibaca: *1* lamaran, *1* proposal, *1* partnership', $fake->sent[0]['message']);
        $this->assertStringContainsString('*1* belum beres', $fake->sent[0]['message']);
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
