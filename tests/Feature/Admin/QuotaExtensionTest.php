<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class QuotaExtensionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        // Kamis, 24 Des 2026.
        Carbon::setTestNow('2026-12-24 08:00:00');
        $this->branch = Branch::factory()->create(['name' => 'Nabe Coffee Soragan']);
    }

    private function signIn(string $role = 'owner'): void
    {
        $user = User::factory()->{$role}()->create(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
        $this->withSession(['two_factor.passed' => true])->actingAs($user);
    }

    private function slot(string $date, string $start = '09:00', int $quota = 20, ?Branch $branch = null, int $walkIn = 2): CapacitySlot
    {
        return CapacitySlot::factory()->create([
            'branch_id' => ($branch ?? $this->branch)->id,
            'date' => $date,
            'start_time' => $start,
            'end_time' => substr($start, 0, 2) + 2 .':00',
            'max_quota' => $quota,
            'estimated_walk_in' => $walkIn,
        ]);
    }

    private function week(string $from): void
    {
        foreach (range(0, 6) as $i) {
            $this->slot(Carbon::parse($from)->addDays($i)->toDateString(), quota: 20 + $i);
        }
    }

    /** @return list<string> */
    private function summary(string $date): array
    {
        return CapacitySlot::query()->where('branch_id', $this->branch->id)->whereDate('date', $date)->orderBy('start_time')->get()
            ->map(fn (CapacitySlot $slot) => substr($slot->start_time, 0, 5).'-'.substr($slot->end_time, 0, 5).' '.$slot->max_quota.'/'.$slot->estimated_walk_in)
            ->all();
    }

    private function extend(string $until, ?int $branchId = null): TestResponse
    {
        return $this->post(route('admin.capacity-slots.extend'), ['branch_id' => $branchId, 'until' => $until]);
    }

    public function test_menyalin_sesi_dari_hari_yang_sama_pada_tanggal_terakhirnya(): void
    {
        $this->week('2026-12-20'); // Minggu 20 s.d. Sabtu 26 Des
        $this->slot('2026-12-19', '18:00', 99); // Sabtu lama, kalah oleh Sabtu 26
        $this->slot('2026-12-25', '18:00', 40, walkIn: 5); // Jumat punya dua sesi
        $this->signIn();

        $this->extend('2027-01-02', $this->branch->id)
            ->assertRedirect(route('admin.capacity-slots.index'))
            ->assertSessionHas('success', '8 sesi kuota berhasil dibuat.')
            ->assertSessionMissing('error');

        $this->assertSame(['09:00-11:00 20/2'], $this->summary('2026-12-27'));
        $this->assertSame(['09:00-11:00 25/2', '18:00-20:00 40/5'], $this->summary('2027-01-01'));
        $this->assertSame(['09:00-11:00 26/2'], $this->summary('2027-01-02'));
        $this->assertSame([], $this->summary('2027-01-03'));
    }

    public function test_diulang_tidak_menggandakan_dan_tidak_menimpa(): void
    {
        $this->week('2026-12-20');
        $this->signIn();
        $this->extend('2026-12-31');
        $edited = CapacitySlot::whereDate('date', '2026-12-28')->sole();
        $edited->update(['max_quota' => 7]);
        $total = CapacitySlot::count();

        $this->extend('2026-12-31')->assertSessionHas('error', 'Tidak ada sesi baru. Kuota sudah sampai tanggal itu.');

        $this->assertSame($total, CapacitySlot::count());
        $this->assertSame(7, $edited->refresh()->max_quota);
    }

    public function test_tidak_membuat_tanggal_yang_sudah_lewat(): void
    {
        $this->week('2026-12-01'); // kuota terakhir 7 Des
        $this->signIn();

        $this->extend('2026-12-26')->assertSessionHas('success', '3 sesi kuota berhasil dibuat.');
        $this->assertSame(0, CapacitySlot::whereDate('date', '>', '2026-12-07')->whereDate('date', '<', '2026-12-24')->count());
    }

    public function test_cabang_tanpa_jadwal_dan_hari_tanpa_pola_disebutkan(): void
    {
        Branch::factory()->create(['name' => 'Nabe Coffee Batikan']);
        $this->slot('2026-12-25'); // hanya Jumat
        $this->signIn();

        $this->extend('2027-01-02')
            ->assertSessionHas('success', '1 sesi kuota berhasil dibuat.')
            ->assertSessionHas('error', 'Belum ada jadwal untuk disalin di Nabe Coffee Batikan. Tambahkan kuota cabang itu dulu. Ada hari yang dilewati di Nabe Coffee Soragan karena hari itu tidak punya jadwal dalam 4 minggu terakhir.');
        $this->assertSame(['09:00-11:00 20/2'], $this->summary('2027-01-01'));
    }

    public function test_hanya_cabang_yang_dipilih(): void
    {
        $other = Branch::factory()->create();
        $this->slot('2026-12-25');
        $this->slot('2026-12-25', branch: $other);
        $this->signIn();

        $this->extend('2027-01-01', $other->id);

        $this->assertSame(1, $this->branch->capacitySlots()->count());
        $this->assertSame(2, $other->capacitySlots()->count());
    }

    public function test_batas_tanggal_92_hari(): void
    {
        $this->week('2026-12-20');
        $this->signIn();

        $this->extend(today()->addDays(93)->toDateString())->assertSessionHasErrors('until');
        $this->extend(today()->subDay()->toDateString())->assertSessionHasErrors('until');
        $this->assertSame(7, CapacitySlot::count());
        $this->extend(today()->addDays(92)->toDateString())->assertSessionHasNoErrors();
        $this->assertSame(today()->addDays(92)->toDateString(), Carbon::parse(CapacitySlot::max('date'))->toDateString());
    }

    public function test_hanya_owner(): void
    {
        $this->signIn('branchAdmin');

        $this->extend('2027-01-02')->assertForbidden();
    }

    public function test_dashboard_owner_memperingatkan_cabang_yang_kuotanya_hampir_habis(): void
    {
        $enough = Branch::factory()->create(['name' => 'Nabe Coffee Aman']);
        $empty = Branch::factory()->create(['name' => 'Nabe Coffee Kosong']);
        $this->slot(today()->addDays(14)->toDateString());
        $this->slot(today()->addDays(15)->toDateString(), branch: $enough);
        $this->signIn();

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Kuota hampir habis.')
            ->assertSee('Nabe Coffee Soragan: kuota terakhir 7 Jan 2027')
            ->assertSee('Nabe Coffee Kosong: belum ada kuota')
            ->assertSee(route('admin.capacity-slots.index', ['extend' => $empty->id]).'#perpanjang', false)
            ->assertDontSee(route('admin.capacity-slots.index', ['extend' => $enough->id]), false);

        $this->get(route('admin.capacity-slots.index', ['extend' => $empty->id]))
            ->assertSee('value="'.$empty->id.'" selected', false)
            ->assertSee(route('admin.capacity-slots.extend'), false);
    }

    public function test_dashboard_tanpa_peringatan_saat_kuota_cukup_dan_untuk_admin_cabang(): void
    {
        $this->slot(today()->addDays(30)->toDateString());
        $this->signIn();
        $this->get(route('admin.dashboard'))->assertDontSee('Kuota hampir habis.');

        CapacitySlot::query()->delete();
        $this->signIn('branchAdmin');
        $this->get(route('admin.dashboard'))->assertDontSee('Kuota hampir habis.');
    }
}
