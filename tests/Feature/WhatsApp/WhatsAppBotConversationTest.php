<?php

namespace Tests\Feature\WhatsApp;

use App\Enums\InquiryStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\BranchClosure;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\NotificationLog;
use App\Models\Reservation;
use App\Notifications\ReservationNotificationKind;
use App\Notifications\ReservationNotificationMessage;
use App\Services\Payment\PaymentService;
use App\Services\WhatsApp\WhatsAppGroupCommandHandler;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Admin berbicara biasa di grup: tanpa "/", salah ketik, membalas pesan, atau menyebut nomor. */
class WhatsAppBotConversationTest extends TestCase
{
    use RefreshDatabase;

    private const GROUP = '120363012345678901@g.us';

    private const DEWI = 'dewi@lid';

    private const BAGUS = 'bagus@lid';

    private Reservation $radit;

    private Reservation $sari;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Carbon::setTestNow(Carbon::today('Asia/Jakarta')->setTime(8, 0));
        config(['services.whatsapp.enabled' => true, 'services.whatsapp.admin_group_jid' => self::GROUP]);

        $demangan = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
        $soragan = Branch::factory()->create(['name' => 'Nabe Coffee Soragan']);
        $this->radit = $this->reservation($demangan, 'Radit Pratama', 'NABE-20261227-0003', 1, '10:00:00', 12);
        $this->sari = $this->reservation($soragan, 'Sari Wulan', 'NABE-20261227-0007', 1, '15:00:00', 4);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reservation(Branch $branch, string $name, string $code, int $days, string $time, int $guests): Reservation
    {
        $date = today('Asia/Jakarta')->addDays($days)->toDateString();

        return Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => CapacitySlot::factory()->create([
                'branch_id' => $branch->id, 'date' => $date, 'start_time' => $time, 'end_time' => Carbon::parse($time)->addHours(2)->format('H:i:s'),
            ])->id,
            'customer_id' => Customer::factory()->create(['name' => $name])->id,
            'reservation_code' => $code,
            'reservation_date' => $date,
            'guest_count' => $guests,
        ]);
    }

    private function say(string $text, ?string $quoted = null, string $sender = self::DEWI): ?string
    {
        return app(WhatsAppGroupCommandHandler::class)->handle(self::GROUP, $text, $quoted, $sender)['reply'];
    }

    private function statusOf(Reservation $reservation): ReservationStatus
    {
        return $reservation->fresh()->status;
    }

    private function notification(Reservation $reservation): string
    {
        return ReservationNotificationMessage::whatsappGroupBody($reservation->fresh(), ReservationNotificationKind::NEW_RESERVATION);
    }

    /** @return list<array{0: string, 1: string}> */
    public static function commands(): array
    {
        return [
            ['reservasi', 'RESERVASI MENDATANG'],
            ['Semua reservasi dong', 'RESERVASI MENDATANG'],
            ['cek resrvasi', 'RESERVASI MENDATANG'],
            ['jadwal', 'RESERVASI MENDATANG'],
            ['/reservasi soragan', 'Sari Wulan'],
            ['reservasi hari ini', 'RESERVASI HARI INI'],
            ['resrvasi besok', 'RESERVASI BESOK'],
            ['reservasi lusa demangan', 'Belum ada reservasi.'],
            ['reservasi 31 feb', 'tidak ada'],
            ['kemarin', 'Belum ada reservasi.'],
            ['reservasi belum beres', 'BELUM BERES'],
            ['/belum beres', 'BELUM BERES'],
            ['cek sisa kuota besok dmangan', 'Demangan · '],
            ['kuota 31 feb', 'Contoh: *kuota'],
            ['cek lusa', 'Belum ada reservasi.'],
            ['reservasi kemarin soragan', 'Soragan · '],
            ['reservasi radit', 'DETAIL RESERVASI'],
            ['cek reservasi atas nama radit', 'DETAIL RESERVASI'],
            ['reservasi NABE-20261227-0003', 'DETAIL RESERVASI'],
            ['/reservasi bantul', 'Cabang "bantul" tidak ditemukan'],
            ['besok', 'RESERVASI BESOK'],
            ['Besok demangan', 'Demangan'],
            ['bsok dmangan', 'Demangan'],
            ['jadwal besok dong', 'RESERVASI BESOK'],
            ['hari ini', 'RESERVASI HARI INI'],
            ['hri ini', 'RESERVASI HARI INI'],
            ['tolong cek pending', 'PERLU DIKONFIRMASI'],
            ['pendign', 'PERLU DIKONFIRMASI'],
            ['detail radit', 'DETAIL RESERVASI'],
            ['detial 0003', 'DETAIL RESERVASI'],
            ['cek nabe-20261227-0003', 'DETAIL RESERVASI'],
            ['NABE-20261227-0003', 'DETAIL RESERVASI'],
            ['bantuan', 'BOT ADMIN NABE'],
            ['/help', 'BOT ADMIN NABE'],
            ['konfirmasi', 'KONFIRMASI YANG MANA?'],
        ];
    }

    #[DataProvider('commands')]
    public function test_perintah_dikenali_tanpa_garis_miring_dan_walau_salah_ketik(string $text, string $expected): void
    {
        $this->assertStringContainsString($expected, (string) $this->say($text));
    }

    public function test_reservasi_menampilkan_yang_mendatang_per_tanggal_dan_per_cabang(): void
    {
        $batikan = Branch::factory()->create(['name' => 'Nabe Coffee Batikan']);
        $far = $this->reservation($batikan, 'Tono Jauh', 'NABE-20270105-0001', 9, '10:00:00', 2);
        $this->reservation($batikan, 'Lama Lewat', 'NABE-20261220-0001', -2, '10:00:00', 2);
        $this->reservation($batikan, 'Batal Jadi', 'NABE-20261230-0001', 3, '10:00:00', 2)->update(['status' => ReservationStatus::Canceled]);

        $all = $this->say('reservasi');
        $this->assertMatchesRegularExpression('/\*1\.\*.*Radit Pratama.*\*2\.\*.*Sari Wulan.*\*3\.\*.*Tono Jauh/s', $all);
        $this->assertStringNotContainsString('Lama Lewat', $all);
        $this->assertStringNotContainsString('Batal Jadi', $all);
        $this->assertStringContainsString('DETAIL RESERVASI', $this->say('3'));

        $date = $far->reservation_date->copy()->locale('id')->translatedFormat('j F');
        $day = $this->say("reservasi {$date}");
        $this->assertStringContainsString('Tono Jauh', $day);
        $this->assertStringNotContainsString('Radit', $day);
        $this->assertStringContainsString('Belum ada reservasi.', $this->say("reservasi demangan {$date}"));
        $this->assertNull($this->say('1'));

        $this->assertStringContainsString('Radit Pratama', $this->say('reservasi demangan'));
        $this->assertStringNotContainsString('Sari Wulan', $this->say('reservasi demangan'));
    }

    public function test_petunjuk_hanya_memakai_nomor_yang_ada_dan_masih_bisa(): void
    {
        app(PaymentService::class)->createForReservation($this->radit, 'full', 100000);

        $this->assertStringEndsWith('atau *konfirmasi 1*, *batal 2 tempat penuh*', $this->say('pending'));
        $this->assertStringEndsWith('atau *konfirmasi 1*, *batal 1 tempat penuh*', $this->say('pending soragan'));
        $this->assertStringEndsWith('atau *konfirmasi 1*, *dp 1 100rb*', $this->say('besok demangan'));
        $this->assertStringEndsWith('atau *konfirmasi 1*', $this->say('besok soragan'));
        $this->sari->update(['status' => ReservationStatus::Confirmed]);
        $this->assertStringEndsWith('rincian dan kontak', $this->say('besok soragan'));

        $this->travel(2)->days();
        $this->assertStringEndsWith('atau *checkin 1*, *tidak datang 1*', $this->say('kemarin soragan'));
        $this->sari->update(['status' => ReservationStatus::Completed]);
        $this->assertStringEndsWith('rincian dan kontak', $this->say('kemarin soragan'));
    }

    public function test_tidak_datang_dicatat_terpisah_dari_batal(): void
    {
        $this->radit->update(['status' => ReservationStatus::Confirmed]);
        $this->assertStringContainsString('belum bisa dicatat tidak datang', $this->say('tidak datang', $this->notification($this->radit)));

        $this->travel(2)->days();
        $this->assertStringContainsString('tidak bisa dibatalkan', $this->say('batal', $this->say('detail radit')));
        $this->assertStringContainsString('*checkin*, *tidak datang*', $this->say('detail radit'));

        $this->assertStringContainsString('Catat *Radit Pratama* tidak datang?', $this->say('gak dateng radit'));
        $this->assertSame(ReservationStatus::Confirmed, $this->statusOf($this->radit));
        $this->assertStringContainsString('dicatat tidak datang', $this->say('ya'));

        $this->assertSame(ReservationStatus::Canceled, $this->statusOf($this->radit));
        $this->assertNotNull($this->radit->fresh()->no_show_at);
        $this->assertStringContainsString('sudah dicatat tidak datang', $this->say('no show', $this->notification($this->radit)));
        Mail::assertNothingSent();
    }

    public function test_detail_memakai_email_yang_diisi_di_reservasi(): void
    {
        $this->radit->customer->update(['email' => 'lama@example.com']);
        $this->radit->update(['contact_name' => 'Radit Pratama', 'contact_email' => 'baru@example.com']);

        $detail = $this->say('detail radit');
        $this->assertStringContainsString('baru@example.com', $detail);
        $this->assertStringNotContainsString('lama@example.com', $detail);
    }

    public function test_dp_hanya_ditawarkan_kalau_belum_dibayar(): void
    {
        $payment = app(PaymentService::class)->createForReservation($this->radit, 'full', 100000);
        $this->assertStringContainsString('*dp 100rb*', $this->say('detail radit'));

        $payment->update(['status' => PaymentStatus::DownPaymentReceived]);
        $this->assertStringNotContainsString('*dp 100rb*', $this->say('detail radit'));
    }

    public function test_lunas_mengikuti_total_dan_mengabari_pelanggan(): void
    {
        $payment = app(PaymentService::class)->createForReservation($this->radit, 'dp', 200000);

        $this->assertStringContainsString('harus sama dengan total', $this->say('lunas 150rb', $this->notification($this->radit)));
        $this->assertStringContainsString('Tandai *Radit Pratama* sudah lunas?', $this->say('lunas radit'));
        $this->assertStringContainsString('Pelunasan *Radit Pratama* ditandai diterima: *Rp200.000*', $this->say('ya'));
        $this->assertSame(PaymentStatus::PaidInFull, $payment->fresh()->status);
        $this->assertSame(1, NotificationLog::query()->where('kind', WhatsAppNotificationService::KIND_PAYMENT)->where('channel', 'email')->count());

        $this->assertStringContainsString('sudah berstatus Lunas', $this->say('lunas', $this->notification($this->radit)));
        $this->assertStringNotContainsString('lunas', $this->say('detail radit'));
    }

    public function test_lunas_tanpa_total_menanyakan_nominalnya(): void
    {
        $payment = app(PaymentService::class)->createForReservation($this->radit, 'dp', 0);
        $this->say('dp 100rb', $this->notification($this->radit));

        $this->assertStringContainsString('Berapa yang dibayar', $this->say('lunas', $this->notification($this->radit)));
        $this->assertSame([PaymentStatus::DownPaymentReceived, 100000], [$payment->fresh()->status, (int) $payment->fresh()->paid_amount]);

        $this->say('lunas 250rb', $this->notification($this->radit));
        $this->assertSame([PaymentStatus::PaidInFull, 250000], [$payment->fresh()->status, (int) $payment->fresh()->paid_amount]);
    }

    public function test_dp_dengan_empat_angka_kode_bukan_nominal(): void
    {
        $this->assertStringContainsString('Tandai DP *Radit Pratama*', $this->say('dp 0003 100rb'));
        $this->assertStringContainsString('Tandai DP *Radit Pratama*', $this->say('dp 0003'));
    }

    public function test_belum_beres_memuat_yang_lewat_dan_uang_yang_belum_diurus(): void
    {
        $this->radit->update(['status' => ReservationStatus::Confirmed]);
        app(PaymentService::class)->createForReservation($this->sari, 'full', 50000)->update(['paid_amount' => 50000, 'status' => PaymentStatus::Canceled]);
        $this->sari->update(['status' => ReservationStatus::Canceled]);

        $list = $this->say('reservasi belum beres');
        $this->assertStringContainsString('Uang masuk Rp50.000 belum diurus', $list);
        $this->assertStringNotContainsString('Radit', $list);
        $this->assertStringContainsString('lewat web', $this->say('1'));

        $this->travel(2)->days();
        $this->assertStringContainsString('Radit Pratama', $this->say('belum beres demangan'));
        $this->assertStringContainsString('*checkin 1*, *tidak datang 1*', $this->say('belum beres demangan'));
        $this->say('checkin', $this->notification($this->radit));
        $this->assertStringContainsString('sudah dicatat 👍', $this->say('belum beres demangan'));
    }

    public function test_kuota_menampilkan_sisa_penuh_tutup_dan_sesi_yang_tersisa(): void
    {
        $demangan = $this->radit->branch;
        $this->radit->capacitySlot->update(['max_quota' => 30, 'estimated_walk_in' => 5]);
        $this->sari->capacitySlot->update(['max_quota' => 4, 'estimated_walk_in' => 0]);

        $all = $this->say('kuota besok');
        $this->assertStringContainsString('10.00–12.00 · sisa *13* dari 30 kursi', $all);
        $this->assertStringContainsString('15.00–17.00 · *penuh*', $all);

        BranchClosure::query()->create(['branch_id' => $demangan->id, 'date_from' => today()->addDay(), 'date_to' => today()->addDay(), 'reason' => 'Renovasi']);
        $this->assertStringContainsString('Tutup: Renovasi', $this->say('kuota besok demangan'));

        foreach (['07:00:00', '13:00:00'] as $start) {
            CapacitySlot::factory()->create(['branch_id' => $demangan->id, 'date' => today()->toDateString(), 'start_time' => $start, 'end_time' => '14:00:00']);
        }
        $today = $this->say('kuota demangan');
        $this->assertStringContainsString('13.00–', $today);
        $this->assertStringNotContainsString('07.00–', $today);

        $this->assertStringContainsString('sudah lewat', $this->say('kuota kemarin'));
        $this->assertStringContainsString('Belum ada kuota', $this->say('kuota lusa'));
    }

    public function test_tahun_ditulis_kalau_bukan_tahun_ini(): void
    {
        Carbon::setTestNow('2026-12-27 08:00:00');

        $this->assertStringContainsString('Jum, 1 Jan 2027', $this->say('reservasi 1 jan'));
        $this->assertStringContainsString('Sel, 2 Mar 2027', $this->say('reservasi 2 mar'));
        $this->assertStringNotContainsString('2026', $this->say('reservasi 20 des'));
    }

    public function test_daftar_mendatang_dibatasi_dan_menyebut_sisanya(): void
    {
        foreach (range(1, 15) as $number) {
            $this->reservation($this->radit->branch, 'Tamu', sprintf('NABE-20270101-%04d', $number), 5, sprintf('%02d:00:00', $number + 5), 2);
        }

        $list = $this->say('reservasi');
        $this->assertStringContainsString('*15.*', $list);
        $this->assertStringNotContainsString('*16.*', $list);
        $this->assertStringContainsString('… dan 2 lagi', $list);
    }

    public function test_reservasi_dari_proposal_menyebut_instansi_dan_acaranya(): void
    {
        $proposal = Inquiry::factory()->proposal()->create(['organization' => 'Garuda Motor', 'branch_id' => $this->radit->branch_id]);
        $this->radit->update(['inquiry_id' => $proposal->id, 'event_purpose' => 'Riding Santuy']);

        foreach (['reservasi', 'besok', 'detail garuda'] as $text) {
            $reply = (string) $this->say($text);
            $this->assertStringContainsString('Acara: Riding Santuy · Garuda Motor (dari proposal)', $reply, $text);
            $this->assertSame(1, substr_count($reply, 'Riding Santuy'), $text);
        }
        $this->assertStringNotContainsString('dari proposal', $this->say('reservasi soragan'));

        $this->assertStringNotContainsString('sudah disetujui', $this->say('proposal'));
        $proposal->update(['status' => InquiryStatus::Approved]);
        $this->assertStringContainsString('Acara yang sudah disetujui ada di *reservasi*', $this->say('proposal demangan'));
        $this->assertStringNotContainsString('sudah disetujui', $this->say('proposal soragan'));
    }

    /** @return list<array{0: string}> */
    public static function chatter(): array
    {
        return array_map(fn (string $text): array => [$text], [
            'pagi tim semua cabang', 'siap kak sudah oke', 'besok libur ya', 'besok aku masuk siang', 'hari ini rame banget',
            'terima kasih', 'terimakasih kak', 'terima', 'cancel', 'selesai', 'datang', 'ya', 'oke', 'tidak', '10', '2 orang',
            'konfirmasi 2 orang', 'konfirmasi dulu ke owner', 'konfirmasi stok susu dong', 'batal minggu depan aja', 'batas waktu jam 5',
            'dp nya berapa ya', 'dp sudah masuk belum', 'detail menunya nanti aku kirim', 'bantu aku dong', 'bantuan dana cair',
            'acc ya bos', 'hadir semua kan', 'datang jam 10 ya', 'pending dulu aja kerjaannya', 'cek stok gula', 'lihat dulu ya',
            'reservasi tadi udah dibayar?', 'reservasi 2 orang', '2 reservasi belum dibayar', 'reservasi sabtu rame banget', 'observasi',
            'reservasi besok jam berapa', 'ada reservasi masuk', 'jadwal shift', 'booking 10 orang ya', 'kemarin rame banget', 'lusa aku libur',
            'belum beres', 'belum beres nih kerjaannya', 'kuota internet habis', 'lunas', 'lunas ya kak', 'sisa susu berapa',
            'tidak datang', 'ga datang ya', 'aku gak hadir besok', 'tidak datang kayaknya',
        ]);
    }

    #[DataProvider('chatter')]
    public function test_obrolan_biasa_tidak_dijawab_dan_tidak_mengubah_apa_pun(string $text): void
    {
        $this->say('pending');

        $this->assertNull($this->say($text));
        $this->assertSame(ReservationStatus::Pending, $this->statusOf($this->radit));
        $this->assertSame(ReservationStatus::Pending, $this->statusOf($this->sari));
    }

    public function test_cukup_membalas_notifikasi_reservasi_tanpa_kode(): void
    {
        $this->assertStringContainsString('berhasil dikonfirmasi', $this->say('konfrimasi ya', $this->notification($this->radit)));
        $this->assertSame(ReservationStatus::Confirmed, $this->statusOf($this->radit));

        $this->assertStringContainsString('Rp100.000', $this->say('dp 100rb', $this->notification($this->radit)));
        $this->assertSame(PaymentStatus::DownPaymentReceived, $this->radit->fresh()->payment->status);

        $this->assertStringContainsString('berhasil dibatalkan', $this->say('batal ruangan dipakai', $this->notification($this->radit)));
        $this->assertSame('ruangan dipakai', $this->radit->fresh()->cancel_reason);
        $this->assertSame(ReservationStatus::Pending, $this->statusOf($this->sari));
    }

    public function test_memilih_dengan_nomor_dari_daftar(): void
    {
        $list = $this->say('pending');
        $this->assertStringContainsString('*1.* ', $list);

        // Tanpa membalas: memakai daftar terakhir yang dia minta sendiri.
        $this->assertStringContainsString('Sari Wulan', $this->say('konfirmasi 2'));
        $this->assertSame(ReservationStatus::Confirmed, $this->statusOf($this->sari));

        // Nomornya tetap mengikuti daftar yang dibalas walau daftar terbaru sudah berubah.
        $this->say('pending');
        $this->assertStringContainsString('Sari Wulan', $this->say('2', $list));
        $this->assertStringContainsString('berhasil dibatalkan', $this->say('batal 1 tempat penuh', $list));
        $this->assertSame('tempat penuh', $this->radit->fresh()->cancel_reason);

        $this->assertStringContainsString('Nomor 9 tidak ada', $this->say('konfirmasi 9'));
    }

    public function test_angka_saja_setelah_daftar_membuka_rincian_dan_kontak(): void
    {
        $this->radit->customer->update(['phone' => '081234567890', 'email' => 'radit@example.com']);
        $this->sari->customer->update(['phone' => '6285711112222', 'email' => null]);

        $this->assertNull($this->say('1'));

        $list = $this->say('besok');
        $this->assertStringNotContainsString('81234567890', $list);
        $this->assertStringNotContainsString('radit@example.com', $list);

        $first = $this->say('1');
        $this->assertStringContainsString("├ WA: +6281234567890\n├ Email: radit@example.com\n", $first);
        $second = $this->say('2');
        $this->assertStringContainsString('WA: +6285711112222', $second);
        $this->assertStringNotContainsString('Email:', $second);

        // Hanya untuk admin yang meminta daftarnya, dan hanya sebentar.
        $this->assertNull($this->say('1', null, self::BAGUS));
        Carbon::setTestNow(now()->addMinutes(6));
        $this->assertNull($this->say('1'));

        // Kabar otomatis dan hasil aksi tetap tanpa kontak.
        foreach ([$this->notification($this->radit), $this->say('konfirmasi', $this->notification($this->radit))] as $message) {
            $this->assertStringNotContainsString('81234567890', $message);
            $this->assertStringNotContainsString('radit@example.com', $message);
        }
    }

    public function test_pilihan_yang_masih_tebakan_ditanyakan_dulu(): void
    {
        $this->assertStringContainsString('Balas *ya* atau *tidak*', $this->say('batal radit tempat penuh'));
        $this->assertSame(ReservationStatus::Pending, $this->statusOf($this->radit));

        // Jawaban admin lain, atau jawaban untuk pesan orang lain, tidak dihitung.
        $this->assertNull($this->say('ya', null, self::BAGUS));
        $this->assertNull($this->say('ya', 'besok jadi masuk kan?'));
        $this->assertStringContainsString('Balas *ya* atau *tidak*', $this->say('batal'));
        $this->assertStringContainsString('tidak jadi', $this->say('ga jadi'));
        $this->assertNull($this->say('ya'));
        $this->assertSame(ReservationStatus::Pending, $this->statusOf($this->radit));

        $this->say('/batal radit tempat penuh');
        $this->assertStringContainsString('berhasil dibatalkan', $this->say('ya'));
        $this->assertNull($this->say('ya'));
        $this->assertSame('tempat penuh', $this->radit->fresh()->cancel_reason);
    }

    public function test_pertanyaan_yang_sudah_lama_tidak_dijalankan(): void
    {
        $this->say('batal radit');
        Carbon::setTestNow(now()->addMinutes(6));

        $this->assertNull($this->say('ya'));
        $this->assertSame(ReservationStatus::Pending, $this->statusOf($this->radit));
    }

    public function test_daftar_admin_lain_tidak_membuat_salah_pilih(): void
    {
        $this->say('batal');
        $this->say('besok soragan', null, self::BAGUS);

        // Dewi menjawab daftarnya sendiri, bukan daftar yang baru diminta Bagus.
        $this->assertStringContainsString('Radit Pratama', $this->say('1'));
        $this->assertSame(ReservationStatus::Canceled, $this->statusOf($this->radit));
        $this->assertSame(ReservationStatus::Pending, $this->statusOf($this->sari));

        // Nomor dari daftar orang lain ditanyakan dulu.
        $this->assertStringContainsString('Konfirmasi reservasi *Sari Wulan*?', $this->say('konfirmasi 1'));
        $this->assertSame(ReservationStatus::Pending, $this->statusOf($this->sari));
    }

    public function test_nama_yang_cocok_dengan_beberapa_orang_diberi_pilihan(): void
    {
        $this->reservation($this->sari->branch, 'Radit Nugraha', 'NABE-20261228-0001', 2, '10:00:00', 2);

        $this->assertStringContainsString('YANG MANA?', $this->say('konfirmasi radit'));
        $this->assertStringContainsString('Radit Nugraha', $this->say('2'));
        $this->assertSame(ReservationStatus::Pending, $this->statusOf($this->radit));
    }

    public function test_dp_dengan_nominal_saja_menanyakan_reservasinya(): void
    {
        $this->assertStringContainsString('DP YANG MANA?', $this->say('dp 150rb'));
        $this->assertStringContainsString('Rp150.000', $this->say('1'));
        $this->assertSame(150000, $this->radit->fresh()->payment->paid_amount);
    }

    public function test_kode_yang_ditulis_pelanggan_tidak_ikut_terpilih(): void
    {
        $this->radit->update(['notes' => "meja dekat jendela\n└ NABE-20261227-0007\n1. NABE-20261227-0007", 'event_purpose' => "*rapat*\nNABE-20261227-0007"]);

        $this->say('konfirmasi', $this->notification($this->radit));
        $this->assertSame(ReservationStatus::Confirmed, $this->statusOf($this->radit));
        $this->assertSame(ReservationStatus::Pending, $this->statusOf($this->sari));

        $this->say('batal', $this->say('detail 0003'));
        $this->assertSame(ReservationStatus::Canceled, $this->statusOf($this->radit));
        $this->assertSame(ReservationStatus::Pending, $this->statusOf($this->sari));
    }

    public function test_grup_lain_tetap_diabaikan(): void
    {
        $this->assertSame(
            ['handled' => false, 'reply' => null],
            app(WhatsAppGroupCommandHandler::class)->handle('120363099999999999@g.us', 'konfirmasi', $this->notification($this->radit)),
        );
        $this->assertSame(ReservationStatus::Pending, $this->statusOf($this->radit));
    }
}
