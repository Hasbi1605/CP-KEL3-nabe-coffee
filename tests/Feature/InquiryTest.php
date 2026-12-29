<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Pengajuan Partnership dan Proposal beserta kotak masuknya di CMS (8.5). */
class InquiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** @return array<string, mixed> */
    private function contact(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Sinta Ayu',
            'organization' => 'Roti Pagi',
            'whatsapp' => '0812-3456-7890',
            'email' => 'sinta@example.com',
            'category' => 'Supplier',
            'message' => 'Kami ingin menawarkan roti segar setiap pagi.',
        ];
    }

    /** @return array<string, mixed> */
    private function proposal(Branch $branch, array $overrides = []): array
    {
        return $overrides + $this->contact([
            'category' => 'Acara komunitas',
            'event_name' => 'Malam Puisi',
            'event_date' => now()->addWeek()->toDateString(),
            'guests' => 40,
            'branch_id' => $branch->id,
            'facilities' => [Inquiry::FACILITIES[0]],
        ]);
    }

    private function owner(): User
    {
        return $this->withTwoFactor(['role' => 'owner', 'branch_id' => null]);
    }

    private function branchAdmin(Branch $branch): User
    {
        return $this->withTwoFactor(['role' => 'branch_admin', 'branch_id' => $branch->id]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function withTwoFactor(array $attributes): User
    {
        $this->withSession(['two_factor.passed' => true]);

        return User::factory()->create($attributes + [
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function test_kedua_halaman_bisa_dibuka(): void
    {
        Branch::factory()->create(['name' => 'Nabe Coffee Demangan']);

        $this->get(route('partnership.create'))->assertOk()->assertSee('Kolaborasi brand');
        $this->get(route('proposal.create'))->assertOk()->assertSee('Demangan');
    }

    public function test_partnership_tersimpan_dengan_pdf_di_disk_privat(): void
    {
        $response = $this->post(route('partnership.store'), $this->contact([
            'attachment' => UploadedFile::fake()->createWithContent('profil.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"),
        ]));

        $inquiry = Inquiry::sole();
        $response->assertRedirect(route('partnership.create').'#form')
            ->assertSessionHas('inquiry', ['code' => $inquiry->code, 'name' => 'Sinta Ayu']);
        $this->assertStringStartsWith('PAR-', $inquiry->code);
        $this->assertSame('081234567890', $inquiry->whatsapp);
        Storage::disk('local')->assertExists($inquiry->attachment);

        $this->followRedirects($response)->assertSee($inquiry->code)->assertSee('TERIMA KASIH, SINTA.');
    }

    public function test_proposal_tersimpan_lengkap_dengan_data_acara(): void
    {
        $branch = Branch::factory()->create();

        $response = $this->post(route('proposal.store'), $this->proposal($branch))->assertSessionHasNoErrors();

        $inquiry = Inquiry::sole();
        $this->assertStringStartsWith('PRO-', $inquiry->code);
        $this->assertSame('Malam Puisi', $inquiry->event_name);
        $this->assertSame(40, $inquiry->guests);
        $this->assertSame([Inquiry::FACILITIES[0]], $inquiry->facilities);
        $this->assertTrue($inquiry->branch->is($branch));

        // Poster di tanda terima tetap memuat acaranya.
        $this->followRedirects($response)->assertSee($inquiry->code)->assertSee('Malam Puisi')->assertSee('40 orang');
    }

    public function test_isian_yang_salah_ditolak(): void
    {
        $branch = Branch::factory()->create();

        $this->post(route('partnership.store'), $this->contact([
            'whatsapp' => '12345',
            'category' => 'Acara komunitas',
            'message' => 'Halo',
            'attachment' => UploadedFile::fake()->create('foto.jpg', 100, 'image/jpeg'),
        ]))->assertSessionHasErrors(['whatsapp', 'category', 'message', 'attachment']);

        $this->post(route('partnership.store'), $this->contact([
            'attachment' => UploadedFile::fake()->create('besar.pdf', 2049, 'application/pdf'),
        ]))->assertSessionHasErrors(['attachment' => 'Ukuran berkas maksimal 2 MB.']);

        $this->post(route('proposal.store'), $this->proposal($branch, [
            'event_date' => now()->toDateString(),
            'guests' => 0,
            'branch_id' => 999,
            'facilities' => ['Helikopter'],
        ]))->assertSessionHasErrors(['event_date', 'guests', 'branch_id', 'facilities.0']);

        $this->assertDatabaseCount('inquiries', 0);
    }

    public function test_isian_dari_bot_tidak_disimpan(): void
    {
        $this->post(route('partnership.store'), $this->contact(['website' => 'http://spam.test']))
            ->assertRedirect(route('partnership.create'));

        $this->assertDatabaseCount('inquiries', 0);
    }

    public function test_pengunjung_tidak_bisa_membuka_kotak_masuk(): void
    {
        $inquiry = Inquiry::factory()->create();

        $this->get(route('admin.inquiries.index'))->assertRedirect(route('login'));
        $this->get(route('admin.inquiries.attachment', $inquiry))->assertRedirect(route('login'));
    }

    public function test_owner_melihat_dua_tab_dan_bisa_memfilter_status(): void
    {
        $partner = Inquiry::factory()->create(['organization' => 'Roti Pagi']);
        $approved = Inquiry::factory()->create(['organization' => 'Susu Segar', 'status' => 'approved']);
        $proposal = Inquiry::factory()->proposal()->create();

        $this->actingAs($this->owner());
        $this->get(route('admin.inquiries.index'))->assertOk()
            ->assertSee($partner->code)->assertSee($approved->code)->assertDontSee($proposal->code);
        $this->get(route('admin.inquiries.index', ['type' => 'partnership', 'status' => 'approved']))
            ->assertSee($approved->code)->assertDontSee($partner->code);
        $this->get(route('admin.inquiries.index', ['type' => 'proposal']))
            ->assertSee($proposal->code)->assertDontSee($partner->code);
    }

    public function test_admin_cabang_hanya_mengakses_proposal_cabangnya(): void
    {
        $branch = Branch::factory()->create();
        $own = Inquiry::factory()->proposal()->create(['branch_id' => $branch->id]);
        $other = Inquiry::factory()->proposal()->create();
        $partner = Inquiry::factory()->create();

        $this->actingAs($this->branchAdmin($branch));
        $this->get(route('admin.inquiries.index', ['type' => 'partnership']))->assertOk()
            ->assertSee($own->code)->assertDontSee($other->code)->assertDontSee($partner->code)
            ->assertSee('Kiriman dari halaman Proposal di website.')->assertDontSee('Partnership')->assertDontSee('Kerja Sama');
        $this->get(route('admin.inquiries.show', $own))->assertOk()->assertDontSee('Hapus Pengajuan');

        foreach ([$other, $partner] as $forbidden) {
            $this->get(route('admin.inquiries.show', $forbidden))->assertForbidden();
            $this->get(route('admin.inquiries.attachment', $forbidden))->assertForbidden();
            $this->patch(route('admin.inquiries.update', $forbidden), ['status' => 'approved'])->assertForbidden();
        }
        $this->delete(route('admin.inquiries.destroy', $own))->assertForbidden();
        $this->assertDatabaseCount('inquiries', 3);
    }

    public function test_status_dan_catatan_bisa_diperbarui(): void
    {
        $inquiry = Inquiry::factory()->proposal()->create();
        $this->actingAs($this->owner());

        $this->patch(route('admin.inquiries.update', $inquiry), ['status' => 'approved', 'note' => 'Oke, 40 kursi.'])
            ->assertRedirect(route('admin.inquiries.show', $inquiry));
        $this->patch(route('admin.inquiries.update', $inquiry), ['status' => 'entah'])->assertSessionHasErrors('status');

        $this->assertSame('approved', $inquiry->refresh()->status->value);
        // Tempatnya dipesankan admin, jadi balasan WhatsApp mengajak membicarakan jamnya.
        $this->get(route('admin.inquiries.show', $inquiry))->assertSee('Oke, 40 kursi.')
            ->assertSee(rawurlencode('Yuk bicarakan jam dan tempatnya'), false);
    }

    public function test_pdf_bisa_diunduh_dan_ikut_terhapus(): void
    {
        $path = UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')->store('inquiries', 'local');
        $inquiry = Inquiry::factory()->create(['attachment' => $path]);
        $this->actingAs($this->owner());

        $this->get(route('admin.inquiries.attachment', $inquiry))->assertDownload($inquiry->code.'.pdf');
        $this->delete(route('admin.inquiries.destroy', $inquiry))->assertRedirect();

        $this->assertModelMissing($inquiry);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_tanggal_acara_paling_jauh_setahun(): void
    {
        $branch = Branch::factory()->create();

        $this->post(route('proposal.store'), $this->proposal($branch, ['event_date' => today()->addYears(10)->toDateString()]))->assertSessionHasErrors('event_date');
        $this->post(route('proposal.store'), $this->proposal($branch, ['event_date' => today()->addYear()->toDateString()]))->assertSessionHasNoErrors();
    }
}
