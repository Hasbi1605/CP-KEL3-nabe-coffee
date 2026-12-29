@extends('layouts.app')

@section('title', 'Cek Status Reservasi — Nabe Coffee')
@section('description', 'Cek, ubah jadwal, atau batalkan reservasimu di Nabe Coffee Yogyakarta dengan kode reservasi dan nomor WhatsApp.')
@section('canonical', route('reservation.status'))
@section('robots', 'noindex, follow')

@section('content')
    <section class="flow-page {{ $reservation || $submission ? '' : 'is-lookup' }}">
        @php
            $hasRescheduleErrors = $errors->has('capacity_slot_id')
                || $errors->has('reservation_date')
                || $errors->has('reservation_time')
                || $errors->has('reschedule')
                || session()->has('slot_alternatives');

            $status = $reservation?->status;
            $stages = match ($status) {
                \App\Enums\ReservationStatus::Canceled => ['Menunggu', $reservation->statusLabel()],
                \App\Enums\ReservationStatus::Rescheduled => ['Dijadwal Ulang', 'Dikonfirmasi', 'Selesai'],
                default => ['Menunggu', 'Dikonfirmasi', 'Selesai'],
            };
            $activeStep = $status === \App\Enums\ReservationStatus::Canceled ? 1 : array_search($status?->label(), $stages, true);

            // Hitungan hari hanya untuk kunjungan yang masih akan terjadi.
            $daysLeft = $reservation && ! in_array($status, [\App\Enums\ReservationStatus::Canceled, \App\Enums\ReservationStatus::Completed], true)
                ? (int) today()->diffInDays($reservation->reservation_date, false)
                : -1;
            $countdown = match (true) {
                $daysLeft < 0 => null,
                $daysLeft === 0 => 'Hari ini!',
                $daysLeft === 1 => 'Besok!',
                default => $daysLeft.' hari lagi',
            };
        @endphp

        <h1 class="flow-title {{ $reservation || $submission ? 'is-small' : '' }}">YOUR PLANS, AT A GLANCE.</h1>

        <div>
            @if ($reservation === null && $submission === null)
            {{-- Tiket contoh ikut terisi saat kode diketik --}}
            <div class="lookup-ticket" aria-hidden="true" data-lookup-ticket>
                <div class="ticket">
                    <div class="ticket-top"><p data-lookup-code data-sample="NABE-20261201-7K4M9P">NABE-20261201-7K4M9P</p></div>
                    <div class="ticket-tear"></div>
                    <div class="ticket-body"><p data-lookup-date></p></div>
                </div>
            </div>
            {{-- Panel Pencarian Tiket --}}
            <div class="form-card lookup-form">
                <div><h2 class="text-ink text-[clamp(36px,4vw,60px)] mb-3">LET'S FIND YOUR TICKET.</h2>
                <p class="text-[16px] text-muted">
                    Masukkan kode dan nomor WhatsApp yang kamu pakai.
                </p></div>

                @if (session('lookup_error'))
                    <div id="lookup-error" tabindex="-1" class="rounded-2xl bg-blush p-4 text-[14px] font-medium text-blush-ink" role="alert">
                        {{ session('lookup_error') }}
                    </div>
                @endif

                <form method="POST" action="{{ route('reservation.status.lookup') }}" class="space-y-4">
                    @csrf

                    <x-input
                        name="reservation_code"
                        label="Kode reservasi, lamaran, atau pengajuan"
                        placeholder="NABE-20261201-7K4M9P"
                        :value="old('reservation_code', $reservation?->reservation_code ?? '')"
                        required
                        autocomplete="off"
                    />

                    <x-input
                        name="phone"
                        type="tel"
                        label="Nomor WhatsApp"
                        placeholder="08xxxxxxxxxx"
                        :value="old('phone', '')"
                        required
                        autocomplete="tel"
                    />

                    <x-turnstile action="status_lookup" />

                    <x-button type="submit" variant="primary" class="w-full">
                        Cek status <span aria-hidden="true">&rarr;</span>
                    </x-button>
                </form>

                <p class="text-[14px] text-muted">
                    Kodenya muncul setelah kamu memesan atau mengirim formulir.
                </p>
            </div>

            @endif

            @if ($submission !== null)
                @include('reservations.partials.submission')
            @endif

            {{-- Detail Tiket Terverifikasi --}}
            @if ($reservation !== null)
                <div id="reservation-result" tabindex="-1" role="region" aria-label="Hasil cek reservasi" class="status-result">
                    <div class="ticket is-printed">
                        <div class="ticket-top">
                            <div class="flex flex-wrap items-center gap-x-4">
                                <strong id="ticket-code" class="ticket-code">{{ $reservation->reservation_code }}</strong>
                                <button type="button" id="copy-code" class="hidden min-h-11 cursor-pointer text-[14px] font-bold underline underline-offset-4" aria-live="polite">Salin kode</button>
                            </div>
                            <p class="ticket-when">{{ $reservation->reservation_date->locale('id')->translatedFormat('l, j F') }}
                                @if ($reservation->capacitySlot)
                                    <span>{{ str_replace(':', '.', substr((string) $reservation->capacitySlot->start_time, 0, 5)) }}</span>
                                @endif
                            </p>
                            <p class="ticket-where">{{ $reservation->branch->name }}, {{ $reservation->guest_count }} orang</p>
                            <span class="ticket-stamp" data-status="{{ $status->value }}">{{ $reservation->statusLabel() }}</span>
                            @if ($countdown)
                                <p class="ticket-soon">{{ $countdown }}</p>
                            @endif
                        </div>
                        <div class="ticket-tear" aria-hidden="true"></div>
                        <div class="ticket-body space-y-7">
                    <h2 class="font-sans normal-case tracking-normal text-[24px] font-bold text-ink">Hai, {{ $reservation->contactName() }}.</h2>

                    {{-- Tahap status --}}
                    <ol class="stage-line" style="grid-template-columns: repeat({{ count($stages) }}, 1fr)" aria-label="Tahap status reservasi" data-timeline="{{ $status->value }}">
                        @foreach ($stages as $index => $label)
                            <li class="{{ $index <= $activeStep ? 'is-done' : '' }}" @if ($index === $activeStep) aria-current="step" @endif>
                                <span aria-hidden="true"></span>
                                <small>{{ $label }}</small>
                            </li>
                        @endforeach
                    </ol>

                    @if ($reservation->status === \App\Enums\ReservationStatus::Rescheduled)
                        <div class="rounded-2xl bg-sky p-4 text-[15px] text-primary-dark" role="status">
                            Jadwal reservasi telah diubah. Admin cabang akan mengonfirmasi jadwal barumu.
                        </div>
                    @elseif ($reservation->status === \App\Enums\ReservationStatus::Canceled)
                        <div class="rounded-2xl bg-soft p-4 text-[15px] text-ink" role="status">
                            @if ($reservation->no_show_at)
                                Kami menunggumu, tapi tidak bertemu. Semoga lain kali bisa mampir.
                            @elseif ($reservation->cancel_reason)
                                Maaf, reservasi ini kami batalkan. Alasannya: {{ $reservation->cancel_reason }}
                            @else
                                Reservasi ini telah dibatalkan. Kuota tempat pada slot tersebut sudah dilepaskan.
                            @endif
                        </div>
                    @endif

                    {{-- Detail Aman Reservasi --}}
                    <dl class="ticket-facts border-t border-line pt-6">
                        <div>
                            <dt>Cabang</dt>
                            <dd>{{ $reservation->branch->name }}</dd>
                        </div>
                        <div>
                            <dt>Tanggal Kunjungan</dt>
                            <dd>
                                {{ $reservation->reservation_date->locale('id')->translatedFormat('l, j F Y') }}
                            </dd>
                        </div>
                        <div>
                            <dt>Jam Slot</dt>
                            <dd>
                                @if ($reservation->capacitySlot)
                                    {{ substr((string) $reservation->capacitySlot->start_time, 0, 5) }}–{{ substr((string) $reservation->capacitySlot->end_time, 0, 5) }} WIB
                                @else
                                    -
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt>Jumlah Tamu</dt>
                            <dd class="flex flex-wrap items-center gap-2">
                                <span>{{ $reservation->guest_count }} orang</span>
                                @if ($reservation->is_large_group)
                                    <x-badge variant="primary">Prioritas tinggi</x-badge>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt>Status Pembayaran</dt>
                            <dd>{{ $paymentSummary }}</dd>
                        </div>
                        <div>
                            <dt>Acara &amp; Fasilitas</dt>
                            <dd>{{ $reservation->event_purpose ?: 'Kunjungan biasa' }} &middot; {{ implode(', ', $reservation->facilities ?? []) ?: 'Tidak ada permintaan' }}</dd>
                        </div>
                        @if ($reservation->notes)
                            <div>
                                <dt>Catatan</dt>
                                <dd class="wrap-anywhere">{{ $reservation->notes }}</dd>
                            </div>
                        @endif
                    </dl>

                    @if ($reservation->items->isNotEmpty())
                        <div class="border-t border-line pt-5">
                            <h4 class="font-sans normal-case tracking-normal text-[16px] font-bold text-ink mb-3">
                                Rincian Menu Pre-Order
                            </h4>
                            <div class="overflow-x-auto">
                                <table class="status-table w-full text-left text-[15px]">
                                    <thead>
                                        <tr class="border-b border-line text-[13px] text-muted">
                                            <th class="px-3.5 py-2.5">Menu</th>
                                            <th class="px-3.5 py-2.5 text-center">Jumlah</th>
                                            <th class="px-3.5 py-2.5 text-right">Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($reservation->orderLines() as $line)
                                            <tr class="border-b border-line/60 last:border-b-0">
                                                <td class="px-3.5 py-2 font-medium text-ink">{{ $line['label'] }}@if ($line['detail'])<small class="block text-muted">{{ $line['detail'] }}</small>@endif</td>
                                                <td class="px-3.5 py-2 text-center text-muted">{{ $line['quantity'] }}×</td>
                                                <td class="px-3.5 py-2 text-right font-medium text-ink">Rp{{ number_format($line['subtotal'], 0, ',', '.') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr class="border-t border-line">
                                            <th colspan="2" class="px-3.5 py-2.5 text-right text-[14px] text-muted">Total Pre-Order</th>
                                            <td class="px-3.5 py-2.5 text-right font-bold text-primary">Rp{{ number_format($reservation->preorderTotal(), 0, ',', '.') }}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    @endif

                        </div>
                    </div>

                    <div class="status-side">
                    @if (session('status_success'))
                        <div class="rounded-2xl bg-sage p-4 text-[15px] font-medium text-sage-ink" role="status">
                            {{ session('status_success') }}
                        </div>
                    @endif

                    @if (session('status_error'))
                        <div class="rounded-2xl bg-blush p-4 text-[15px] font-medium text-blush-ink" role="alert">
                            {{ session('status_error') }}
                        </div>
                    @endif

                    {{-- Aksi Ubah Jadwal & Batalkan Reservasi (sesuai transisi ReservationStatus) --}}
                    @php
                        $canReschedule = ! $reservation->hasStarted() && $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Rescheduled);
                        $canCancel = ! $reservation->hasStarted() && $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Canceled);
                    @endphp

                    @if ($canReschedule || $canCancel)
                        <div class="space-y-5">
                            <h3 class="font-display font-bold uppercase text-[clamp(34px,3.2vw,50px)] leading-none text-ink">Ada perubahan rencana?</h3>
                            <div class="flex flex-wrap gap-3">
                                @if ($canReschedule)
                                    <button
                                        type="button"
                                        data-status-toggle="reschedule"
                                        aria-expanded="{{ $hasRescheduleErrors ? 'true' : 'false' }}"
                                        aria-controls="customer-reschedule-panel"
                                        class="btn inline-flex items-center justify-center bg-primary font-bold text-white hover:brightness-95 cursor-pointer"
                                    >
                                        <span>Ubah jadwal</span>
                                    </button>
                                @endif

                                @if ($canCancel)
                                    <button
                                        type="button"
                                        data-status-toggle="cancel"
                                        aria-expanded="false"
                                        aria-controls="customer-cancel-panel"
                                        class="btn inline-flex items-center justify-center border border-primary font-bold text-primary hover:bg-primary/5 cursor-pointer"
                                    >
                                        <span>Batalkan reservasi</span>
                                    </button>
                                @endif
                            </div>

                            @if ($canReschedule)
                                <div
                                    id="customer-reschedule-panel"
                                    class="{{ $hasRescheduleErrors ? '' : 'hidden' }} rounded-3xl border border-line bg-white p-5 sm:p-6 space-y-4"
                                >
                                    <div>
                                        <h4 class="font-sans normal-case tracking-normal text-[17px] font-bold text-ink">Pilih jadwal baru</h4>
                                        <p class="mt-1 text-[14px] text-muted">
                                            Di {{ $reservation->branch->name }}, untuk {{ $reservation->guest_count }} tamu.
                                        </p>
                                    </div>

                                    @if ($errors->has('reschedule'))
                                        <p class="text-[12px] font-medium text-red" role="alert">{{ $errors->first('reschedule') }}</p>
                                    @endif

                                    <form method="POST" action="{{ route('reservation.status.reschedule') }}" class="space-y-4">
                                        @csrf

                                        <div>
                                            <label for="capacity_slot_id" class="mb-2 block font-sans text-[13px] font-bold text-ink">
                                                Slot tanggal &amp; jam tersedia
                                            </label>
                                            <select
                                                id="capacity_slot_id"
                                                name="capacity_slot_id"
                                                class="w-full border border-line bg-white px-3.5 text-ink"
                                            >
                                                @if ($upcomingSlots->isEmpty())
                                                    <option value="">Belum ada slot kuota mendatang di cabang ini</option>
                                                @else
                                                    <option value="">Pilih slot jadwal baru...</option>
                                                    @foreach ($upcomingSlots as $slotOption)
                                                        <option
                                                            value="{{ $slotOption['id'] }}"
                                                            data-date="{{ $slotOption['date'] }}"
                                                            data-time="{{ $slotOption['time'] }}"
                                                            data-left="{{ $slotOption['remaining_quota'] }}"
                                                            data-enough="{{ $slotOption['enough'] ? '1' : '0' }}"
                                                            data-closed="{{ $slotOption['closed'] ? '1' : '0' }}"
                                                            @selected((string) old('capacity_slot_id') === (string) $slotOption['id'])
                                                            @disabled($slotOption['is_current'])
                                                        >
                                                            {{ $slotOption['label'] }}
                                                        </option>
                                                    @endforeach
                                                @endif
                                            </select>
                                            <div id="slot-picker" class="slot-picker" hidden></div>
                                            @error('capacity_slot_id')
                                                <p class="mt-1.5 text-[12px] font-medium text-red" role="alert">{{ $message }}</p>
                                            @enderror
                                            @error('reservation_date')
                                                <p class="mt-1.5 text-[12px] font-medium text-red" role="alert">{{ $message }}</p>
                                            @enderror
                                            @error('reservation_time')
                                                <p class="mt-1.5 text-[12px] font-medium text-red" role="alert">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        @if (is_array(session('slot_alternatives')) && count(session('slot_alternatives')) > 0)
                                            <div class="rounded-2xl bg-soft p-4 space-y-2">
                                                <p class="text-[14px] font-bold text-ink">Alternatif Slot Tersedia</p>
                                                <ul class="space-y-1.5 text-[14px] text-muted">
                                                    @foreach (session('slot_alternatives') as $alt)
                                                        <li>
                                                            <strong class="text-ink">{{ $alt['title'] ?? 'Alternatif' }}:</strong>
                                                            {{ $alt['label'] ?? '' }}
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        @endif

                                        <x-button type="submit" variant="primary" :disabled="$upcomingSlots->isEmpty()">
                                            Simpan jadwal baru
                                        </x-button>
                                    </form>
                                </div>
                            @endif

                            @if ($canCancel)
                                <div
                                    id="customer-cancel-panel"
                                    class="hidden rounded-3xl bg-blush/60 p-5 sm:p-6 space-y-4"
                                >
                                    <p class="text-[15px] font-medium text-ink">
                                        Yakin ingin membatalkan reservasi <span class="font-mono font-bold">{{ $reservation->reservation_code }}</span>? Kuota slot akan langsung dilepaskan dan reservasi tidak dapat diaktifkan kembali.
                                    </p>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <form method="POST" action="{{ route('reservation.status.cancel') }}">
                                            @csrf
                                            <button
                                                type="submit"
                                                class="btn inline-flex items-center justify-center bg-red font-bold text-white hover:brightness-95 cursor-pointer"
                                            >
                                                Ya, batalkan reservasi
                                            </button>
                                        </form>
                                        <button
                                            type="button"
                                            data-status-close="cancel"
                                            class="min-h-11 text-[15px] font-bold text-ink hover:text-primary underline cursor-pointer"
                                        >
                                            Tetap reservasi
                                        </button>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="status-links">
                        @if ($adminWhatsappUrl)
                            <a href="{{ $adminWhatsappUrl }}" target="_blank" rel="noopener noreferrer">Hubungi Admin {{ $reservation->branch->name }} via WhatsApp <span aria-hidden="true">&nearr;</span></a>
                        @else
                            <a href="{{ $instagram['url'] }}" target="_blank" rel="noopener noreferrer">Bantuan Admin ({{ $instagram['handle'] }}) <span aria-hidden="true">&nearr;</span></a>
                        @endif
                        <form method="POST" action="{{ route('reservation.status.reset') }}">
                            @csrf
                            <button type="submit">Cari tiket lain</button>
                        </form>
                    </div>
                    </div>
                </div>
            @endif
        </div>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const result = document.getElementById('lookup-error') || document.getElementById('reservation-result') || document.getElementById('submission-result');
            if (result) {
                result.focus({ preventScroll: true });
                result.scrollIntoView({ block: 'start' });
            }
            const copy = document.getElementById('copy-code');
            if (copy) {
                const code = document.getElementById('ticket-code');
                let timer;
                copy.classList.remove('hidden');
                copy.addEventListener('click', async () => {
                    try {
                        await navigator.clipboard.writeText(code.textContent);
                        copy.textContent = 'Kode tersalin';
                    } catch {
                        const range = document.createRange();
                        range.selectNodeContents(code);
                        window.getSelection().removeAllRanges();
                        window.getSelection().addRange(range);
                        copy.textContent = 'Salin teks yang dipilih';
                    }
                    clearTimeout(timer);
                    timer = setTimeout(() => copy.textContent = 'Salin kode', 2500);
                });
            }
            const rescheduleToggle = document.querySelector('[data-status-toggle="reschedule"]');
            const cancelToggle = document.querySelector('[data-status-toggle="cancel"]');
            const cancelClose = document.querySelector('[data-status-close="cancel"]');
            const reschedulePanel = document.getElementById('customer-reschedule-panel');
            const cancelPanel = document.getElementById('customer-cancel-panel');

            function setPanel(panel, toggle, open) {
                if (!panel || !toggle) return;
                panel.classList.toggle('hidden', !open);
                toggle.setAttribute('aria-expanded', String(open));
            }

            rescheduleToggle?.addEventListener('click', function () {
                const willOpen = reschedulePanel?.classList.contains('hidden') ?? true;
                setPanel(reschedulePanel, rescheduleToggle, willOpen);
                if (willOpen) setPanel(cancelPanel, cancelToggle, false);
            });

            cancelToggle?.addEventListener('click', function () {
                const willOpen = cancelPanel?.classList.contains('hidden') ?? true;
                setPanel(cancelPanel, cancelToggle, willOpen);
                if (willOpen) setPanel(reschedulePanel, rescheduleToggle, false);
            });

            cancelClose?.addEventListener('click', function () {
                setPanel(cancelPanel, cancelToggle, false);
                cancelToggle?.focus();
            });
        });
    </script>
@endsection
