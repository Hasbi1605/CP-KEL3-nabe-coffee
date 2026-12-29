<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\User;
use App\Services\Auth\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function verified(User $user): static
    {
        return $this->actingAs($user)->withSession([
            'two_factor.passed' => true,
            'auth.password_confirmed_at' => now()->timestamp,
        ]);
    }

    private function owner(array $overrides = []): User
    {
        return User::factory()->owner()->create($overrides + [
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function sessionRow(User $user, string $id): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);
    }

    public function test_owner_membuat_akun_dengan_sandi_sementara_yang_tampil_sekali(): void
    {
        $branch = Branch::factory()->create();
        $this->verified($this->owner());

        $this->get(route('admin.users.create'))->assertOk()->assertSee('Buat akun');
        $this->post(route('admin.users.store'), [
            'name' => 'Admin Baru', 'email' => '  Admin.Baru@Nabe.Coffee ',
            'role' => 'branch_admin', 'branch_id' => $branch->id,
        ])->assertRedirect(route('admin.users.index'));

        $user = User::query()->where('email', 'admin.baru@nabe.coffee')->firstOrFail();
        $password = session('temporary_password')['password'];

        $this->assertGreaterThanOrEqual(12, strlen($password));
        $this->assertDoesNotMatchRegularExpression('/[0O1lI]/', $password);
        $this->assertNotSame($password, $user->password);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertTrue($user->must_change_password);
        $this->assertSame($branch->id, $user->branch_id);

        $this->get(route('admin.users.index'))->assertOk()->assertSee($password)->assertSee('data-copy', false);
        $this->get(route('admin.users.index'))->assertOk()->assertDontSee($password);

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => $password])
            ->assertRedirect(route('two-factor.setup'));
    }

    public function test_validasi_email_unik_cabang_wajib_dan_cabang_owner_dikosongkan(): void
    {
        $branch = Branch::factory()->create();
        $this->verified($this->owner(['email' => 'owner@nabe.coffee']));

        $this->post(route('admin.users.store'), [
            'name' => 'X', 'email' => 'OWNER@nabe.coffee', 'role' => 'branch_admin', 'branch_id' => '',
        ])->assertSessionHasErrors(['email', 'branch_id']);
        $this->post(route('admin.users.store'), [
            'name' => 'X', 'email' => 'x@nabe.coffee', 'role' => 'superadmin', 'branch_id' => '',
        ])->assertSessionHasErrors('role');

        $this->post(route('admin.users.store'), [
            'name' => 'Owner Dua', 'email' => 'dua@nabe.coffee', 'role' => 'owner', 'branch_id' => $branch->id,
        ])->assertSessionHasNoErrors();
        $this->assertNull(User::query()->where('email', 'dua@nabe.coffee')->value('branch_id'));
    }

    public function test_ubah_nama_tidak_mencabut_sesi_tetapi_ubah_cabang_mencabut(): void
    {
        $admin = User::factory()->branchAdmin()->create(['remember_token' => 'lama']);
        $this->sessionRow($admin, 'sesi-admin');
        $this->verified($this->owner());
        $data = ['name' => 'Nama Baru', 'email' => $admin->email, 'role' => 'branch_admin', 'branch_id' => $admin->branch_id];

        $this->get(route('admin.users.edit', $admin))->assertOk()->assertSee('Reset kata sandi');
        $this->put(route('admin.users.update', $admin), $data)->assertRedirect(route('admin.users.index'));
        $this->assertSame('Nama Baru', $admin->fresh()->name);
        $this->assertSame('lama', $admin->fresh()->remember_token);
        $this->assertDatabaseHas('sessions', ['id' => 'sesi-admin']);

        $data['branch_id'] = Branch::factory()->create()->id;
        $this->put(route('admin.users.update', $admin), $data)->assertSessionHasNoErrors();
        $this->assertNotSame('lama', $admin->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-admin']);
    }

    public function test_nonaktifkan_mencabut_sesi_lalu_bisa_diaktifkan_lagi(): void
    {
        $admin = User::factory()->branchAdmin()->create(['remember_token' => 'lama']);
        $this->sessionRow($admin, 'sesi-admin');
        $this->verified($this->owner());

        $this->patch(route('admin.users.deactivate', $admin))->assertRedirect(route('admin.users.index'));
        $this->assertNotNull($admin->fresh()->disabled_at);
        $this->assertNotSame('lama', $admin->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-admin']);
        $this->get(route('admin.users.index'))->assertSee('Nonaktif');

        $this->patch(route('admin.users.activate', $admin))->assertRedirect(route('admin.users.index'));
        $this->assertNull($admin->fresh()->disabled_at);
    }

    public function test_reset_sandi_memberi_sandi_sementara_baru_dan_mencabut_sesi(): void
    {
        $admin = User::factory()->branchAdmin()->create();
        $this->sessionRow($admin, 'sesi-admin');
        $this->verified($this->owner());

        $this->post(route('admin.users.reset-password', $admin))->assertRedirect(route('admin.users.index'));

        $password = session('temporary_password')['password'];
        $this->assertTrue(Hash::check($password, $admin->fresh()->password));
        $this->assertTrue($admin->fresh()->must_change_password);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-admin']);
    }

    public function test_owner_tidak_bisa_menonaktifkan_menurunkan_atau_mereset_diri_sendiri(): void
    {
        $branch = Branch::factory()->create();
        $owner = $this->owner();
        $this->owner(); // ada Owner lain, jadi yang menolak adalah aturan akun sendiri
        $this->verified($owner);

        $this->patch(route('admin.users.deactivate', $owner))->assertSessionHasErrors('account');
        $this->post(route('admin.users.reset-password', $owner))->assertSessionHasErrors('account');
        $this->put(route('admin.users.update', $owner), [
            'name' => $owner->name, 'email' => $owner->email, 'role' => 'branch_admin', 'branch_id' => $branch->id,
        ])->assertSessionHasErrors('account');

        $fresh = $owner->fresh();
        $this->assertNull($fresh->disabled_at);
        $this->assertTrue($fresh->isOwner());
        $this->assertSame($owner->password, $fresh->password);
    }

    public function test_owner_aktif_terakhir_tidak_bisa_dinonaktifkan_atau_diturunkan(): void
    {
        // Lewat HTTP hanya bisa terjadi saat dua permintaan bertabrakan, jadi diuji di service.
        $last = $this->owner();
        $stale = $this->owner(['disabled_at' => now()]);
        $accounts = app(AccountService::class);
        $demote = ['name' => $last->name, 'email' => $last->email, 'role' => 'branch_admin', 'branch_id' => Branch::factory()->create()->id];

        foreach ([fn () => $accounts->deactivate($stale, $last), fn () => $accounts->update($stale, $last, $demote)] as $attempt) {
            try {
                $attempt();
                $this->fail('Owner aktif terakhir seharusnya dilindungi.');
            } catch (ValidationException $e) {
                $this->assertSame(['Harus ada minimal satu Owner aktif.'], $e->errors()['account']);
            }
        }

        $this->assertNull($last->fresh()->disabled_at);
        $this->assertTrue($last->fresh()->isOwner());
    }

    public function test_admin_cabang_dan_tamu_ditolak_di_kelola_akun(): void
    {
        $admin = User::factory()->branchAdmin()->create([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now(),
        ]);
        $target = User::factory()->branchAdmin()->create();
        $requests = [
            ['get', route('admin.users.create')],
            ['post', route('admin.users.store')],
            ['get', route('admin.users.edit', $target)],
            ['put', route('admin.users.update', $target)],
            ['patch', route('admin.users.deactivate', $target)],
            ['patch', route('admin.users.activate', $target)],
            ['post', route('admin.users.reset-password', $target)],
        ];

        foreach ($requests as [$method, $url]) {
            $this->{$method}($url)->assertForbidden();
        }

        $this->verified($admin);
        foreach ($requests as [$method, $url]) {
            $this->{$method}($url)->assertForbidden();
        }
    }
}
