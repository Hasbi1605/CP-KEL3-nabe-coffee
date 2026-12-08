<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserListAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_ditolak_403_saat_membuka_daftar_pengguna_owner(): void
    {
        // Konsisten dengan middleware owner pada CRUD data master:
        // tamu dan non-owner ditolak 403, bukan diarahkan ke login.
        $this->get(route('admin.users.index'))->assertForbidden();
    }
}
