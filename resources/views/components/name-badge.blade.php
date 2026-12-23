{{-- Kartu nama bertali yang ikut terisi saat formulir diketik. Hiasan, jadi disembunyikan dari pembaca layar. --}}
@props(['name' => 'Nama kamu', 'role' => 'Tim Nabe', 'place' => 'Nabe Coffee'])

<div class="badge-hang" aria-hidden="true">
    <div class="name-badge" data-name-badge>
        <span class="badge-strap"></span>
        <div class="badge-card">
            <span class="badge-dome"></span>
            <p class="badge-hello">Halo, saya</p>
            <p class="badge-name" data-badge-name>{{ $name }}</p>
            <p class="badge-role"><span>{{ $role }}</span><span>{{ $place }}</span></p>
        </div>
    </div>
</div>
