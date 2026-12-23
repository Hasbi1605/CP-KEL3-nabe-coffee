{{--
    Tombol keputusan reservasi: dipakai di dashboard, daftar, dan detail.
    Hanya aksi yang diizinkan status saat ini yang tampil.
--}}
@php
    $who = $reservation->customer->name.', '.$reservation->reservation_date->translatedFormat('j F').', '.$reservation->guest_count.' orang';
@endphp
@if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Confirmed))
    <form method="POST" action="{{ route('admin.reservations.accept', $reservation) }}" data-submit-guard data-keep-scroll data-confirm="Konfirmasi reservasi {{ $who }}?" data-confirm-label="Konfirmasi">
        @csrf
        <button type="submit" data-loading-text="Memproses..." class="act act-main">Terima</button>
    </form>
@endif
@if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Completed))
    <form method="POST" action="{{ route('admin.reservations.check-in', $reservation) }}" data-submit-guard data-keep-scroll data-confirm="{{ $reservation->customer->name }} sudah datang? Reservasi akan ditandai selesai." data-confirm-label="Ya, sudah datang">
        @csrf
        <button type="submit" data-loading-text="Memproses..." class="act act-main">Check-in</button>
    </form>
@endif
@if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Canceled))
    <form method="POST" action="{{ route('admin.reservations.reject', $reservation) }}" data-submit-guard data-keep-scroll data-danger data-confirm="Batalkan reservasi {{ $who }}? Kursinya dilepas kembali dan keputusan ini tidak bisa diurungkan." data-confirm-label="Batalkan reservasi">
        @csrf
        <button type="submit" data-loading-text="Memproses..." class="act act-danger">Tolak</button>
    </form>
@endif
