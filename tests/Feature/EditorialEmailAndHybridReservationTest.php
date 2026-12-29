<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Enums\NotificationStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Jobs\SendCustomerReservationEmail;
use App\Jobs\SendCustomerSubmissionEmail;
use App\Mail\ReservationNotificationMail;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\Menu;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\ReservationNotificationKind;
use App\Services\Notifications\SubmissionCustomerNotifier;
use App\Services\Payment\PaymentSettingsService;
use App\Services\Reservation\DatabaseReservationCreator;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EditorialEmailAndHybridReservationTest extends TestCase
{
    use RefreshDatabase;

    private function owner(string $email = 'owner@nabe.coffee'): User
    {
        $this->withSession(['two_factor.passed' => true]);

        return User::factory()->owner()->create([
            'email' => $email,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function slot(Branch $branch, string $date, string $start = '10:00:00', string $end = '12:00:00'): CapacitySlot
    {
        return CapacitySlot::factory()->create([
            'branch_id' => $branch->id,
            'date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'max_quota' => 40,
            'estimated_walk_in' => 0,
        ]);
    }

    public function test_hybrid_auto_confirm_untuk_reservasi_reguler_dan_preorder_outlet(): void
    {
        Mail::fake();
        Storage::fake('local');
        $branch = Branch::factory()->create([
            'name' => 'Nabe Coffee Kusumanegara',
            'pic_email' => 'admin-demo@example.com',
            'maps_url' => 'https://maps.google.com/?q=Nabe+Kusumanegara',
            'admin_whatsapp' => '081234567890',
        ]);
        $tomorrow = today()->addDay()->format('Y-m-d');
        $this->slot($branch, $tomorrow, '13:00:00', '15:00:00');
        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Eskopsu Nabe',
            'price' => 24000,
            'is_available' => true,
        ]);

        // Reguler + pre-order Bayar di Outlet (<=9 orang, bukan meeting room/event, tanpa DP wajib) -> langsung Confirmed!
        $ticket = app(DatabaseReservationCreator::class)->createPending([
            'branch_id' => $branch->id,
            'reservation_date' => $tomorrow,
            'reservation_time' => '13:00',
            'guests' => 4,
            'preorder_pathway' => 'preorder',
            'preorder_items' => [$menu->id => 2],
            'customer_name' => 'Nadia Putri',
            'customer_phone' => '081299990001',
            'customer_email' => 'nadia@example.com',
            'payment_scheme' => 'outlet',
        ]);

        $this->assertSame('confirmed', $ticket['status']);
        $this->assertTrue($ticket['auto_confirmed']);

        $reservation = Reservation::findOrFail($ticket['reservation_id']);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->status);

        // Pembeli langsung menerima E-Tiket (bukan Tanda Terima Pending), admin menerima 1 email.
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => WhatsAppNotificationService::KIND_ETICKET,
            'channel' => 'email',
            'recipient' => 'nadia@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);
        $this->assertDatabaseMissing('notification_logs', [
            'reservation_id' => $reservation->id,
            'kind' => WhatsAppNotificationService::KIND_RECEIVED,
        ]);

        $customerMail = Mail::sent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $m): bool => $m->hasTo('nadia@example.com')
        )->sole();

        $html = $customerMail->render();
        $this->assertStringContainsString('logo-nabe-160.png', $html);
        $this->assertStringContainsString('#006d8b', $html);
        $this->assertStringContainsString($reservation->reservation_code, $html);
        $this->assertStringContainsString('Eskopsu Nabe', $html);
        $this->assertStringContainsString('https://maps.google.com/?q=Nabe+Kusumanegara', $html);
        $this->assertStringNotContainsString('<svg', strtolower($html));

        $adminMails = Mail::sent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $m): bool => $m->hasTo('admin-demo@example.com')
        );
        $this->assertCount(1, $adminMails);
        $this->assertStringContainsString('logo-nabe-160.png', $adminMails->first()->render());
    }

    public function test_hybrid_tetap_pending_untuk_prioritas_tinggi_atau_dp_dan_tidak_kirim_email_admin_dobel(): void
    {
        Mail::fake();
        Storage::fake('local');
        $branch = Branch::factory()->create(['pic_email' => 'admin-demo@example.com']);
        $tomorrow = today()->addDay()->format('Y-m-d');
        $this->slot($branch, $tomorrow, '10:00:00', '12:00:00');
        $this->slot($branch, $tomorrow, '14:00:00', '16:00:00');
        $menu = Menu::factory()->create([
            'branch_id' => $branch->id,
            'name' => 'Latte DP',
            'price' => 30000,
            'is_available' => true,
        ]);

        $creator = app(DatabaseReservationCreator::class);

        // 1) Meeting room -> Pending + Tanda Terima Pending + tepat 1 email admin (HIGH_PRIORITY, bukan 2 email dobel).
        $meeting = $creator->createPending([
            'branch_id' => $branch->id,
            'reservation_date' => $tomorrow,
            'reservation_time' => '10:00',
            'guests' => 4,
            'preorder_pathway' => 'outlet',
            'facilities' => ['Meeting room'],
            'customer_name' => 'Tim Meeting',
            'customer_phone' => '081211110001',
            'customer_email' => 'meeting@example.com',
            'payment_scheme' => 'outlet',
        ]);

        $this->assertSame('pending', $meeting['status']);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $meeting['reservation_id'],
            'kind' => WhatsAppNotificationService::KIND_RECEIVED,
            'channel' => 'email',
            'recipient' => 'meeting@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);
        $this->assertSame(1, NotificationLog::query()
            ->where('reservation_id', $meeting['reservation_id'])
            ->where('recipient', 'admin-demo@example.com')
            ->count());
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $meeting['reservation_id'],
            'kind' => ReservationNotificationKind::HIGH_PRIORITY,
            'channel' => 'email',
            'recipient' => 'admin-demo@example.com',
        ]);

        // 2) Wajib DP aktif pada pre-order -> tamu reguler 2 orang dengan skema DP tetap Pending.
        app(PaymentSettingsService::class)->update([
            'dp_required' => true,
            'dp_type' => 'fixed',
            'dp_percent' => 30,
            'dp_fixed_amount' => 50000,
        ]);

        $dpBooking = $creator->createPending([
            'branch_id' => $branch->id,
            'reservation_date' => $tomorrow,
            'reservation_time' => '14:00',
            'guests' => 2,
            'preorder_pathway' => 'preorder',
            'preorder_items' => [$menu->id => 2],
            'customer_name' => 'Tamu DP',
            'customer_phone' => '081211110002',
            'customer_email' => 'dp@example.com',
            'payment_scheme' => 'dp',
        ]);

        $this->assertSame('pending', $dpBooking['status']);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $dpBooking['reservation_id'],
            'kind' => WhatsAppNotificationService::KIND_RECEIVED,
            'recipient' => 'dp@example.com',
        ]);
    }

    public function test_email_pembayaran_dp_refund_dan_ubah_batal_mandiri_pembeli(): void
    {
        Mail::fake();
        $branch = Branch::factory()->create(['pic_email' => 'admin-demo@example.com']);
        $tomorrow = today()->addDay()->format('Y-m-d');
        $dayAfter = today()->addDays(2)->format('Y-m-d');
        $slot1 = $this->slot($branch, $tomorrow, '10:00:00', '12:00:00');
        $slot2 = $this->slot($branch, $dayAfter, '14:00:00', '16:00:00');

        // A) Pembayaran DP & Refund selesai mengirim email ke pembeli.
        $resDp = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot1->id,
            'reservation_date' => $tomorrow,
            'guest_count' => 12,
            'customer_id' => Customer::factory()->create(['email' => 'bayar@example.com', 'phone' => '081233334444'])->id,
        ]);
        Payment::create([
            'reservation_id' => $resDp->id,
            'status' => PaymentStatus::AwaitingConfirmation,
            'total_amount' => 200000,
            'down_payment_amount' => 60000,
        ]);

        $owner = $this->owner();
        $this->actingAs($owner)
            ->post(route('admin.reservations.payment', $resDp), [
                'payment_status' => PaymentStatus::DownPaymentReceived->value,
                'paid_amount' => 60000,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $resDp->id,
            'kind' => WhatsAppNotificationService::KIND_PAYMENT,
            'channel' => 'email',
            'recipient' => 'bayar@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);

        // Aksi admin Reject lalu Refund -> kirim email refund ke pembeli (dan tidak spam email admin).
        $this->actingAs($owner)
            ->post(route('admin.reservations.reject', $resDp), ['reason' => 'Jadwal bentrok'])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('admin.reservations.refund', $resDp), ['refund_status' => RefundStatus::Refunded->value])
            ->assertRedirect();

        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $resDp->id,
            'kind' => WhatsAppNotificationService::KIND_REFUND,
            'channel' => 'email',
            'recipient' => 'bayar@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);
        $this->assertDatabaseMissing('notification_logs', [
            'reservation_id' => $resDp->id,
            'recipient' => 'admin-demo@example.com',
        ]);

        // B) Pembeli ubah jadwal mandiri: reguler langsung Confirmed + E-Tiket jadwal baru + admin dikabari.
        $resReg = Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot1->id,
            'reservation_date' => $tomorrow,
            'guest_count' => 2,
            'customer_id' => Customer::factory()->create(['email' => 'mandiri@example.com', 'phone' => '081255556666'])->id,
        ]);

        $this->withSession([
            'verified_reservation_id' => $resReg->id,
            'verified_reservation_code' => $resReg->reservation_code,
        ])->post(route('reservation.status.reschedule'), [
            'capacity_slot_id' => $slot2->id,
        ])->assertRedirect(route('reservation.status'));

        $this->assertSame(ReservationStatus::Confirmed, $resReg->fresh()->status);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $resReg->id,
            'kind' => WhatsAppNotificationService::KIND_ETICKET,
            'recipient' => 'mandiri@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $resReg->id,
            'kind' => ReservationNotificationKind::STATUS_CHANGED,
            'recipient' => 'admin-demo@example.com',
        ]);

        // C) Pembeli batalkan sendiri -> email konfirmasi pembatalan mandiri ke pembeli + kabar ke admin.
        $this->withSession([
            'verified_reservation_id' => $resReg->id,
            'verified_reservation_code' => $resReg->reservation_code,
        ])->post(route('reservation.status.cancel'))->assertRedirect(route('reservation.status'));

        $this->assertSame(ReservationStatus::Canceled, $resReg->fresh()->status);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $resReg->id,
            'kind' => WhatsAppNotificationService::KIND_SELF_CANCELED,
            'recipient' => 'mandiri@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'reservation_id' => $resReg->id,
            'kind' => ReservationNotificationKind::CANCELED,
            'recipient' => 'admin-demo@example.com',
        ]);
    }

    public function test_karier_dan_kerja_sama_mengirim_tanda_terima_update_status_tanpa_catatan_internal_dan_fix_owner_dummy(): void
    {
        Mail::fake();
        Storage::fake('local');

        $branch = Branch::factory()->create(['pic_email' => 'admin-aktif@example.com']);
        $owner = $this->owner('owner@nabe.coffee'); // dummy login email -> tidak boleh jadi tujuan email!

        // 1) Lamaran Karier: tanda terima ke pelamar + admin (lowongan umum -> fallback ke pic_email cabang aktif, bukan owner@nabe.coffee).
        $opening = JobOpening::factory()->create(['branch_id' => null, 'title' => 'Barista']);
        $this->post(route('career.store', $opening), [
            'name' => 'Raka Pratama',
            'whatsapp' => '081234567890',
            'email' => 'raka@example.com',
            'cv' => UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"),
        ])->assertSessionHasNoErrors();

        $application = JobApplication::sole();
        $this->assertDatabaseHas('notification_logs', [
            'subject_id' => $application->id,
            'kind' => SubmissionCustomerNotifier::KIND_APPLICATION_RECEIVED,
            'recipient' => 'raka@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'subject_id' => $application->id,
            'kind' => 'new_application',
            'recipient' => 'admin-aktif@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);
        $this->assertDatabaseMissing('notification_logs', ['recipient' => 'owner@nabe.coffee']);

        // 2) Update catatan internal saja (status tetap New) -> TIDAK mengirim email baru ke pelamar.
        $this->actingAs($owner)
            ->patch(route('admin.applications.update', $application), [
                'status' => ApplicationStatus::New->value,
                'note' => 'Catatan rahasia HR jangan bocor',
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('notification_logs', [
            'subject_id' => $application->id,
            'kind' => SubmissionCustomerNotifier::KIND_APPLICATION_STATUS,
        ]);

        // 3) Ubah status ke Reviewed -> OTOMATIS kirim email ke pelamar tanpa catatan internal!
        $this->actingAs($owner)
            ->patch(route('admin.applications.update', $application), [
                'status' => ApplicationStatus::Reviewed->value,
                'note' => 'Catatan rahasia HR jangan bocor',
            ])
            ->assertRedirect();

        $statusMail = Mail::sent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $m): bool => $m->hasTo('raka@example.com')
                && str_contains($m->mailSubject, 'Status Lamaran')
        )->sole();
        $renderedStatus = $statusMail->render();
        $this->assertStringContainsString('logo-nabe-160.png', $renderedStatus);
        $this->assertStringNotContainsString('Catatan rahasia HR jangan bocor', $renderedStatus);

        // 4) Proposal: tanda terima + update status Approved + booking sesi acara mengirim email daftar sesi.
        $tomorrow = today()->addDay()->format('Y-m-d');
        $slot = $this->slot($branch, $tomorrow, '15:00:00', '17:00:00');
        $this->post(route('proposal.store'), [
            'name' => 'Komunitas Kopi',
            'organization' => 'Komunitas Kopi Jogja',
            'whatsapp' => '081277778888',
            'email' => 'komunitas@example.com',
            'category' => array_key_first(InquiryType::Proposal->categories()),
            'branch_id' => $branch->id,
            'event_name' => 'Ngopi Bareng Komunitas',
            'event_date' => $tomorrow,
            'guests' => 20,
            'message' => 'Mohon dukungan ruang untuk kegiatan komunitas kopi akhir pekan.',
        ])->assertSessionHasNoErrors();

        $inquiry = Inquiry::sole();
        $this->assertDatabaseHas('notification_logs', [
            'subject_id' => $inquiry->id,
            'kind' => SubmissionCustomerNotifier::KIND_INQUIRY_RECEIVED,
            'recipient' => 'komunitas@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);

        $this->actingAs($owner)
            ->patch(route('admin.inquiries.update', $inquiry), [
                'status' => InquiryStatus::Approved->value,
                'note' => 'Catatan internal jangan bocor',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('notification_logs', [
            'subject_id' => $inquiry->id,
            'kind' => SubmissionCustomerNotifier::KIND_INQUIRY_STATUS,
            'recipient' => 'komunitas@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);
        $inquiryStatusMail = Mail::sent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $m): bool => $m->hasTo('komunitas@example.com')
                && str_contains($m->mailSubject, 'Status Proposal')
        )->sole();
        $this->assertStringNotContainsString('Catatan internal jangan bocor', $inquiryStatusMail->messageBody);
        $this->assertStringNotContainsString('Catatan internal jangan bocor', $inquiryStatusMail->render());

        $this->actingAs($owner)
            ->post(route('admin.inquiries.book', $inquiry), ['slots' => [$slot->id]])
            ->assertRedirect();

        $bookedCode = Reservation::where('inquiry_id', $inquiry->id)->sole()->reservation_code;
        $bookedMail = Mail::sent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $m): bool => $m->hasTo('komunitas@example.com')
                && str_contains($m->mailSubject, 'Jadwal Acara Proposal')
        )->sole();
        $this->assertStringContainsString($bookedCode, $bookedMail->render());
        $this->assertStringContainsString($bookedCode, $bookedMail->messageBody);
    }

    public function test_purpose_chips_negasi_batas_tamu_9_vs_10_dan_ruang_meeting(): void
    {
        Mail::fake();
        Storage::fake('local');
        $branch = Branch::factory()->create(['pic_email' => 'admin@example.com']);
        $tomorrow = today()->addDay()->format('Y-m-d');
        $slot = $this->slot($branch, $tomorrow, '10:00:00', '12:00:00');
        $slot->update(['max_quota' => 200]);

        $creator = app(DatabaseReservationCreator::class);

        $shouldConfirm = [
            ['guests' => 2, 'event_purpose' => 'Nongkrong', 'notes' => null, 'phone' => '081200010001'],
            ['guests' => 2, 'event_purpose' => 'Kerja bareng', 'notes' => null, 'phone' => '081200010002'],
            ['guests' => 2, 'event_purpose' => null, 'notes' => 'tidak ada acara khusus', 'phone' => '081200010003'],
            ['guests' => 2, 'event_purpose' => null, 'notes' => 'meja buat pacaran ya', 'phone' => '081200010004'],
            ['guests' => 9, 'event_purpose' => null, 'notes' => null, 'phone' => '081200010005'],
        ];

        foreach ($shouldConfirm as $i => $case) {
            $ticket = $creator->createPending([
                'branch_id' => $branch->id,
                'reservation_date' => $tomorrow,
                'reservation_time' => '10:00',
                'guests' => $case['guests'],
                'preorder_pathway' => 'outlet',
                'event_purpose' => $case['event_purpose'],
                'notes' => $case['notes'],
                'customer_name' => 'Reguler '.$i,
                'customer_phone' => $case['phone'],
                'customer_email' => "reg{$i}@example.com",
                'payment_scheme' => 'outlet',
            ]);
            $this->assertSame('confirmed', $ticket['status'], "Kasus reguler #{$i} seharusnya auto-confirm.");
        }

        $shouldStayPending = [
            ['guests' => 2, 'event_purpose' => 'Meeting', 'notes' => null, 'phone' => '081200020001'],
            ['guests' => 2, 'event_purpose' => 'Ulang tahun', 'notes' => null, 'phone' => '081200020002'],
            ['guests' => 2, 'event_purpose' => null, 'notes' => 'butuh ruang meeting', 'phone' => '081200020003'],
            ['guests' => 10, 'event_purpose' => null, 'notes' => null, 'phone' => '081200020004'],
        ];

        foreach ($shouldStayPending as $i => $case) {
            $ticket = $creator->createPending([
                'branch_id' => $branch->id,
                'reservation_date' => $tomorrow,
                'reservation_time' => '10:00',
                'guests' => $case['guests'],
                'preorder_pathway' => 'outlet',
                'event_purpose' => $case['event_purpose'],
                'notes' => $case['notes'],
                'customer_name' => 'Khusus '.$i,
                'customer_phone' => $case['phone'],
                'customer_email' => "khusus{$i}@example.com",
                'payment_scheme' => 'outlet',
            ]);
            $this->assertSame('pending', $ticket['status'], "Kasus khusus #{$i} seharusnya tetap pending.");
        }
    }

    public function test_reschedule_tidak_bisa_bypass_pembayaran_batal_atau_pending_dp_dan_admin_melihat_jadwal_lama(): void
    {
        Mail::fake();
        $branch = Branch::factory()->create(['pic_email' => 'admin@example.com']);
        $tomorrow = today()->addDay()->format('Y-m-d');
        $dayAfter = today()->addDays(2)->format('Y-m-d');
        $slot1 = $this->slot($branch, $tomorrow, '10:00:00', '12:00:00');
        $slot2 = $this->slot($branch, $dayAfter, '14:00:00', '16:00:00');

        // 1) Reservasi Pending dengan payment Canceled tidak boleh auto-confirm saat reschedule!
        $resCanceledPay = Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot1->id,
            'reservation_date' => $tomorrow,
            'guest_count' => 2,
            'customer_id' => Customer::factory()->create(['email' => 'bypass@example.com', 'phone' => '081244440001'])->id,
        ]);
        Payment::create([
            'reservation_id' => $resCanceledPay->id,
            'status' => PaymentStatus::Canceled,
            'total_amount' => 100000,
            'down_payment_amount' => 30000,
            'paid_amount' => null,
        ]);

        $this->withSession([
            'verified_reservation_id' => $resCanceledPay->id,
            'verified_reservation_code' => $resCanceledPay->reservation_code,
        ])->post(route('reservation.status.reschedule'), [
            'capacity_slot_id' => $slot2->id,
        ])->assertRedirect(route('reservation.status'));

        $this->assertSame(ReservationStatus::Rescheduled, $resCanceledPay->fresh()->status);

        // Email admin memuat Jadwal Sebelumnya (10:00 WIB) agar admin tahu perubahan jadwalnya.
        $adminMail = Mail::sent(
            ReservationNotificationMail::class,
            fn (ReservationNotificationMail $m): bool => $m->hasTo('admin@example.com')
        )->sole();
        $this->assertStringContainsString('10:00 WIB', $adminMail->messageBody);
        $this->assertStringContainsString('10:00 WIB', $adminMail->render());
    }

    public function test_email_pelanggan_dan_submission_diantrekan_via_queue_dan_retry_usang_ditolak(): void
    {
        Queue::fake();
        Storage::fake('local');

        $branch = Branch::factory()->create(['pic_email' => 'admin@example.com']);
        $tomorrow = today()->addDay()->format('Y-m-d');
        $this->slot($branch, $tomorrow, '10:00:00', '12:00:00');

        // 1) Reservasi pending mengantrekan SendCustomerReservationEmail.
        app(DatabaseReservationCreator::class)->createPending([
            'branch_id' => $branch->id,
            'reservation_date' => $tomorrow,
            'reservation_time' => '10:00',
            'guests' => 12,
            'preorder_pathway' => 'outlet',
            'customer_name' => 'Rombongan Queue',
            'customer_phone' => '081288880001',
            'customer_email' => 'queue@example.com',
            'payment_scheme' => 'outlet',
        ]);
        Queue::assertPushed(SendCustomerReservationEmail::class, fn ($job): bool => $job->kind === WhatsAppNotificationService::KIND_RECEIVED);

        // 2) Lamaran mengantrekan SendCustomerSubmissionEmail.
        $opening = JobOpening::factory()->create(['branch_id' => $branch->id]);
        $this->post(route('career.store', $opening), [
            'name' => 'Pelamar Queue',
            'whatsapp' => '081288880002',
            'email' => 'pelamar-q@example.com',
            'cv' => UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"),
        ])->assertSessionHasNoErrors();
        Queue::assertPushed(SendCustomerSubmissionEmail::class);

        // 3) Retry log status Karier usang (Reviewed gagal, kini Rejected) ditolak rapi.
        $owner = $this->owner('owner-real@example.com');
        $application = JobApplication::sole();
        $application->update(['status' => ApplicationStatus::Rejected]);

        $staleLog = $application->notificationLogs()->create([
            'kind' => SubmissionCustomerNotifier::KIND_APPLICATION_STATUS,
            'recipient' => 'pelamar-q@example.com',
            'channel' => 'email',
            'status' => NotificationStatus::Failed,
            'attempts' => 3,
            'last_error' => 'SMTP gagal',
            'message' => 'Status lama',
            'payload' => json_encode(['status_value' => ApplicationStatus::Reviewed->value]),
        ]);

        $this->assertFalse($staleLog->isRetryable());
        $this->actingAs($owner)
            ->post(route('admin.notifications.retry', $staleLog))
            ->assertRedirect()
            ->assertSessionHas('error');

        // 4) Retry proposal_booked saat semua sesi sudah batal ditolak rapi.
        $inquiry = Inquiry::factory()->proposal()->create(['branch_id' => $branch->id, 'status' => InquiryStatus::Approved]);
        $bookedLog = $inquiry->notificationLogs()->create([
            'kind' => SubmissionCustomerNotifier::KIND_PROPOSAL_BOOKED,
            'recipient' => $inquiry->email,
            'channel' => 'email',
            'status' => NotificationStatus::Failed,
            'attempts' => 3,
            'last_error' => 'SMTP gagal',
            'message' => 'Jadwal dipesan',
        ]);

        $this->assertFalse($bookedLog->isRetryable());
        $this->actingAs($owner)
            ->post(route('admin.notifications.retry', $bookedLog))
            ->assertRedirect()
            ->assertSessionHas('error');

        // 5) Job SendCustomerSubmissionEmail menolak pengiriman bila status berubah atau sesi dibatalkan sebelum worker jalan.
        Mail::fake();
        $app2 = JobApplication::factory()->create([
            'job_opening_id' => $opening->id,
            'email' => 'antre-usang@example.com',
            'status' => ApplicationStatus::Rejected,
        ]);
        $queuedStatusLog = $app2->notificationLogs()->create([
            'kind' => SubmissionCustomerNotifier::KIND_APPLICATION_STATUS,
            'recipient' => 'antre-usang@example.com',
            'channel' => 'email',
            'status' => NotificationStatus::Queued,
            'attempts' => 1,
            'message' => 'Selamat, Anda masuk tahap wawancara.',
            'payload' => json_encode(['status_value' => ApplicationStatus::Interview->value]),
        ]);

        (new SendCustomerSubmissionEmail(
            $queuedStatusLog->id,
            '[Nabe Coffee] Status Lamaran: Wawancara — '.$app2->code,
            'status_updated',
        ))->handle();

        Mail::assertNothingSent();
        $this->assertSame(NotificationStatus::Failed, $queuedStatusLog->fresh()->status);

        // 6) Job proposal_booked menolak pengiriman bila sesi acara dibatalkan sebelum worker jalan.
        $canceledEventRes = Reservation::factory()->forStatus(ReservationStatus::Canceled)->create([
            'branch_id' => $branch->id,
            'inquiry_id' => $inquiry->id,
        ]);
        $queuedBookedLog = $inquiry->notificationLogs()->create([
            'kind' => SubmissionCustomerNotifier::KIND_PROPOSAL_BOOKED,
            'recipient' => $inquiry->email,
            'channel' => 'email',
            'status' => NotificationStatus::Queued,
            'attempts' => 0,
            'message' => 'Jadwal acara proposal sudah dipesankan.',
        ]);

        (new SendCustomerSubmissionEmail(
            $queuedBookedLog->id,
            '[Nabe Coffee] Jadwal Acara Proposal Dipesankan — '.$inquiry->code,
            'event_booked',
            [$canceledEventRes->id],
        ))->handle();

        Mail::assertNothingSent();
        $this->assertSame(NotificationStatus::Failed, $queuedBookedLog->fresh()->status);
    }

    public function test_ringkasan_harian_menghitung_pending_dan_rescheduled_lebih_dari_25_serta_idempotent(): void
    {
        Mail::fake();
        $today = now('Asia/Jakarta')->toDateString();
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Soragan', 'pic_email' => 'digest@example.com']);
        $slot = $this->slot($branch, $today, '10:00:00', '12:00:00');
        $slot->update(['max_quota' => 200]);

        Reservation::factory()->count(26)->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $today,
            'guest_count' => 2,
        ]);
        Reservation::factory()->count(2)->forStatus(ReservationStatus::Rescheduled)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $today,
            'guest_count' => 2,
        ]);

        // Jalankan 2 kali di tanggal yang sama -> idempotent, tetap hanya 1 email & tercatat di notification_logs.
        $this->artisan('app:send-daily-digest', ['--date' => $today])->assertSuccessful();
        $this->artisan('app:send-daily-digest', ['--date' => $today])->assertSuccessful();

        Mail::assertSent(ReservationNotificationMail::class, 1);
        $digest = Mail::sent(ReservationNotificationMail::class)->sole();
        $this->assertSame(28, $digest->templateData['totals']['pending']);
        $this->assertCount(25, $digest->templateData['upcomingPending']);
        $this->assertDatabaseHas('notification_logs', [
            'kind' => 'daily_digest',
            'channel' => 'email',
            'recipient' => 'digest@example.com',
            'status' => NotificationStatus::Sent->value,
        ]);
    }

    public function test_ringkasan_harian_menggabungkan_cabang_dengan_email_sama_dan_terjadwal_0800_wib(): void
    {
        Mail::fake();
        $today = now('Asia/Jakarta')->toDateString();

        $b1 = Branch::factory()->create(['name' => 'Nabe Coffee Kusumanegara', 'pic_email' => 'nabecoffee28@gmail.com']);
        $b2 = Branch::factory()->create(['name' => 'Nabe Coffee Soragan', 'pic_email' => 'nabecoffee28@gmail.com']);

        $s1 = $this->slot($b1, $today, '10:00:00', '12:00:00');
        $s2 = $this->slot($b2, $today, '14:00:00', '16:00:00');

        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $b1->id,
            'capacity_slot_id' => $s1->id,
            'reservation_date' => $today,
            'guest_count' => 4,
            'contact_name' => 'Tamu Satu',
        ]);
        Reservation::factory()->forStatus(ReservationStatus::Pending)->create([
            'branch_id' => $b2->id,
            'capacity_slot_id' => $s2->id,
            'reservation_date' => $today,
            'guest_count' => 12,
            'contact_name' => 'Rombongan Dua',
        ]);

        $this->artisan('app:send-daily-digest', ['--date' => $today])->assertSuccessful();

        // Hanya 1 email gabungan untuk 2 cabang yang berbagi 1 pic_email.
        Mail::assertSent(ReservationNotificationMail::class, 1);
        $digest = Mail::sent(ReservationNotificationMail::class)->sole();
        $this->assertTrue($digest->hasTo('nabecoffee28@gmail.com'));

        $html = $digest->render();
        $this->assertStringContainsString('Nabe Coffee Kusumanegara', $html);
        $this->assertStringContainsString('Nabe Coffee Soragan', $html);
        $this->assertStringContainsString('Tamu Satu', $html);
        $this->assertStringContainsString('Rombongan Dua', $html);
        $this->assertStringNotContainsString('<svg', strtolower($html));

        // Pastikan terdaftar di schedule pukul 08:00 Asia/Jakarta.
        $events = collect(app(Schedule::class)->events());
        $digestEvent = $events->first(fn ($event): bool => str_contains((string) $event->command, 'app:send-daily-digest'));
        $this->assertNotNull($digestEvent);
        $this->assertSame('0 8 * * *', $digestEvent->expression);
        $this->assertSame('Asia/Jakarta', $digestEvent->timezone);
    }

    public function test_pengingat_h1_tidak_meminta_balas_pesan_email_noreply(): void
    {
        Mail::fake();
        $tomorrow = today()->addDay()->format('Y-m-d');
        $branch = Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);
        $slot = $this->slot($branch, $tomorrow, '18:00:00', '20:00:00');

        Reservation::factory()->forStatus(ReservationStatus::Confirmed)->create([
            'branch_id' => $branch->id,
            'capacity_slot_id' => $slot->id,
            'reservation_date' => $tomorrow,
            'customer_id' => Customer::factory()->create(['email' => 'besok@example.com'])->id,
        ]);

        $this->artisan('app:send-h1-reminders')->assertSuccessful();

        $mail = Mail::sent(ReservationNotificationMail::class)->sole();
        $this->assertStringNotContainsString('membalas pesan ini', $mail->messageBody);
        $this->assertStringNotContainsString('membalas pesan ini', $mail->render());
    }
}
