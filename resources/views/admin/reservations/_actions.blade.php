{{--
    Tombol keputusan reservasi: dipakai di dashboard, daftar, dan detail.
    Hanya aksi yang diizinkan status saat ini yang tampil.
--}}
@php
    $who = $reservation->contactName().', '.$reservation->reservation_date->translatedFormat('j F').', '.$reservation->guest_count.' orang';
    $confirmed = $reservation->status === \App\Enums\ReservationStatus::Confirmed;
    $started = $reservation->hasStarted();
@endphp
@if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Confirmed))
    <form method="POST" action="{{ route('admin.reservations.accept', $reservation) }}" data-submit-guard data-keep-scroll data-confirm="Konfirmasi reservasi {{ $who }}?" data-confirm-label="Konfirmasi">
        @csrf
        <button type="submit" data-loading-text="Memproses..." class="act act-main">Terima</button>
    </form>
@endif
@if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Completed))
    <form method="POST" action="{{ route('admin.reservations.check-in', $reservation) }}" data-submit-guard data-keep-scroll data-confirm="{{ $reservation->contactName() }} sudah datang? Reservasi akan ditandai selesai." data-confirm-label="Ya, sudah datang">
        @csrf
        <button type="submit" data-loading-text="Memproses..." class="act act-main">Check-in</button>
    </form>
@endif
@if ($confirmed && $started)
    <form method="POST" action="{{ route('admin.reservations.no-show', $reservation) }}" data-submit-guard data-keep-scroll data-danger data-confirm="{{ $reservation->contactName() }} tidak datang? Keputusan ini tidak bisa diurungkan." data-confirm-label="Ya, tidak datang">
        @csrf
        <button type="submit" data-loading-text="Memproses..." class="act act-danger">Tidak datang</button>
    </form>
@elseif ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Canceled))
    <form method="POST" action="{{ route('admin.reservations.reject', $reservation) }}" data-submit-guard data-keep-scroll data-danger data-confirm="{{ $confirmed ? 'Batalkan' : 'Tolak' }} reservasi {{ $who }}? Keputusan ini tidak bisa diurungkan." data-confirm-label="{{ $confirmed ? 'Batalkan reservasi' : 'Tolak reservasi' }}" @unless ($started) data-ask-reason @endunless>
        @csrf
        <button type="submit" data-loading-text="Memproses..." class="act act-danger">{{ $confirmed ? 'Batalkan' : 'Tolak' }}</button>
    </form>
@endif
