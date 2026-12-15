@extends('layouts.app')

@section('title', 'Cek Status Reservasi — Nabe Coffee')

@section('content')
    {{-- Hero Header Halaman Cek Status --}}
    <section class="menu-hero status-hero">
        <img
            src="{{ asset('images/gallery/vy6_0547-1.jpg') }}"
            alt="Area duduk dalam ruangan Nabe Coffee"
            class="absolute inset-0 size-full object-cover"
        />
        <div class="menu-hero-overlay"></div>
        <div class="menu-hero-content relative z-10">
            <p class="eyebrow text-lime">NABE COFFEE · CEK STATUS</p>
            <h1 class="mt-4 max-w-4xl text-balance text-[clamp(42px,12vw,48px)] md:text-[clamp(48px,6vw,84px)] text-white">YOUR PLANS, AT A GLANCE.</h1>
            <p class="hidden md:block mt-4 max-w-2xl text-sm leading-7 text-white/90">
                Pantau status, ubah jadwal, atau batalkan reservasi di sini.
            </p>
        </div>
    </section>

    <section class="mx-auto max-w-[1600px] px-[22px] py-7 sm:px-[7.1%] sm:py-12">
        @php
            $hasRescheduleErrors = $errors->has('capacity_slot_id')
                || $errors->has('reservation_date')
                || $errors->has('reservation_time')
                || $errors->has('reschedule')
                || session()->has('slot_alternatives');

            $status = $reservation?->status;
            $stages = match ($status) {
                \App\Enums\ReservationStatus::Canceled => ['Menunggu', 'Dibatalkan'],
                \App\Enums\ReservationStatus::Rescheduled => ['Dijadwal Ulang', 'Dikonfirmasi', 'Selesai'],
                default => ['Menunggu', 'Dikonfirmasi', 'Selesai'],
            };
            $activeStep = array_search($status?->label(), $stages, true);
        @endphp

        <div class="{{ $reservation ? 'grid gap-8 lg:grid-cols-[420px_1fr] lg:items-start' : 'mx-auto max-w-xl' }}">
            {{-- Panel Pencarian Tiket --}}
            <div class="rounded-[5px] border border-line bg-white p-6 sm:p-8">
                <h2 class="text-ink text-[clamp(30px,3.2vw,42px)] mb-2">LET'S FIND YOUR TICKET.</h2>
                <p class="text-[13px] leading-relaxed text-muted mb-6">
                    Masukkan kode reservasi dan nomor WhatsApp yang kamu gunakan saat memesan.
                </p>

                @if (session('lookup_error'))
                    <div id="lookup-error" tabindex="-1" class="mb-5 rounded-[5px] border border-red/30 bg-blush/70 p-3.5 text-[13px] text-blush-ink" role="alert">
                        {{ session('lookup_error') }}
                    </div>
                @endif

                <form method="POST" action="{{ route('reservation.status.lookup') }}" class="space-y-4">
                    @csrf

                    <x-input
                        name="reservation_code"
                        label="Kode reservasi"
                        placeholder="NABE-20261201-0001"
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

                    <x-button type="submit" variant="primary" class="w-full">
                        Cek status <span aria-hidden="true">&rarr;</span>
                    </x-button>
                </form>

                <p class="mt-4 text-[12px] leading-relaxed text-muted">
                    Kode reservasi dikirimkan saat pemesanan selesai dan berformat <span class="font-mono font-bold text-ink">NABE-YYYYMMDD-XXXX</span>.
                </p>
            </div>

            {{-- Detail Tiket Terverifikasi --}}
            @if ($reservation !== null)
                <div id="reservation-result" tabindex="-1" role="region" aria-label="Hasil cek reservasi" class="scroll-mt-5 rounded-[5px] border border-line border-t-4 border-t-primary bg-white p-5 sm:p-8 space-y-6">
                    <div class="flex flex-wrap items-start justify-between gap-4 border-b border-dashed border-line pb-5">
                        <div>
                            <div class="flex flex-wrap items-center gap-x-3">
                                <strong id="ticket-code" class="font-mono text-base tracking-wide text-primary">{{ $reservation->reservation_code }}</strong>
                                <button type="button" id="copy-code" class="hidden min-h-11 text-[13px] font-bold text-primary underline underline-offset-4" aria-live="polite">Salin kode</button>
                            </div>
                            <h3 class="mt-1 font-sans text-2xl font-bold text-ink">
                                Hai, {{ $reservation->customer->name }}.
                            </h3>
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <x-badge :variant="$reservation->status->value">
                                {{ $reservation->status->label() }}
                            </x-badge>

                            <form method="POST" action="{{ route('reservation.status.reset') }}">
                                @csrf
                                <button type="submit" class="text-[12px] font-bold text-muted hover:text-primary underline cursor-pointer">
                                    Cari tiket lain
                                </button>
                            </form>
                        </div>
                    </div>

                    {{-- Pesan Status Aksi Pelanggan --}}
                    @if (session('status_success'))
                        <div class="rounded-[5px] border border-sage-ink/20 bg-sage p-3.5 text-[13px] font-medium text-sage-ink" role="status">
                            {{ session('status_success') }}
                        </div>
                    @endif

                    @if (session('status_error'))
                        <div class="rounded-[5px] border border-red/30 bg-blush/70 p-3.5 text-[13px] font-medium text-blush-ink" role="alert">
                            {{ session('status_error') }}
                        </div>
                    @endif

                    {{-- Timeline Progres Status --}}
                    <ol class="flex gap-2 text-[12px] font-bold" aria-label="Tahap status reservasi" data-timeline="{{ $status->value }}">
                        @foreach ($stages as $index => $label)
                            <li class="flex-1 text-center {{ $index <= $activeStep ? 'text-primary' : 'text-muted' }}"
                                @if ($index === $activeStep) aria-current="step" @endif>
                                <span class="mb-2 block h-1.5 rounded-full {{ $index <= $activeStep ? 'bg-current' : 'bg-line' }}"></span>
                                {{ $label }}
                            </li>
                        @endforeach
                    </ol>

                    @if ($reservation->status === \App\Enums\ReservationStatus::Rescheduled)
                        <div class="rounded-[5px] border border-line bg-sky/60 p-4 text-[13px] leading-relaxed text-primary-dark" role="status">
                            Jadwal reservasi telah diubah. Admin cabang akan meninjau dan mengonfirmasi jadwal baru Anda.
                        </div>
                    @elseif ($reservation->status === \App\Enums\ReservationStatus::Canceled)
                        <div class="rounded-[5px] border border-line bg-soft p-4 text-[13px] leading-relaxed text-ink" role="status">
                            Reservasi ini telah dibatalkan. Kuota tempat pada slot tersebut sudah dilepaskan.
                        </div>
                    @endif

                    {{-- Detail Aman Reservasi --}}
                    <dl class="grid gap-4 border-t border-line pt-5 sm:grid-cols-2">
                        <div>
                            <dt class="text-[12px] font-bold uppercase tracking-wider text-muted">Cabang</dt>
                            <dd class="mt-1 text-[15px] font-medium text-ink">{{ $reservation->branch->name }}</dd>
                        </div>
                        <div>
                            <dt class="text-[12px] font-bold uppercase tracking-wider text-muted">Tanggal Kunjungan</dt>
                            <dd class="mt-1 text-[15px] font-medium text-ink">
                                {{ $reservation->reservation_date->translatedFormat('d F Y') }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[12px] font-bold uppercase tracking-wider text-muted">Jam Slot</dt>
                            <dd class="mt-1 text-[15px] font-medium text-ink">
                                @if ($reservation->capacitySlot)
                                    {{ substr((string) $reservation->capacitySlot->start_time, 0, 5) }}–{{ substr((string) $reservation->capacitySlot->end_time, 0, 5) }} WIB
                                @else
                                    -
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[12px] font-bold uppercase tracking-wider text-muted">Jumlah Tamu</dt>
                            <dd class="mt-1 flex flex-wrap items-center gap-2 text-[15px] font-medium text-ink">
                                <span>{{ $reservation->guest_count }} orang</span>
                                @if ($reservation->is_large_group)
                                    <x-badge variant="primary">Prioritas tinggi</x-badge>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[12px] font-bold uppercase tracking-wider text-muted">Status Pembayaran</dt>
                            <dd class="mt-1 text-[14px] text-ink">{{ $paymentSummary }}</dd>
                        </div>
                        <div>
                            <dt class="text-[12px] font-bold uppercase tracking-wider text-muted">Catatan / Fasilitas</dt>
                            <dd class="mt-1 text-[14px] text-ink">{{ $reservation->notes ?: 'Tidak ada catatan khusus' }}</dd>
                        </div>
                    </dl>

                    @if ($reservation->items->isNotEmpty())
                        <div class="border-t border-line pt-5">
                            <h4 class="font-sans text-[13px] font-bold uppercase tracking-wider text-muted mb-3">
                                Rincian Menu Pre-Order
                            </h4>
                            <div class="overflow-x-auto rounded-[5px] border border-line bg-cream/60">
                                <table class="w-full text-left text-[13px]">
                                    <thead>
                                        <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                                            <th class="px-3.5 py-2.5">Menu</th>
                                            <th class="px-3.5 py-2.5 text-center">Jumlah</th>
                                            <th class="px-3.5 py-2.5 text-right">Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($reservation->items as $item)
                                            <tr class="border-b border-line/60 last:border-b-0">
                                                <td class="px-3.5 py-2 font-medium text-ink">{{ $item->menu?->name ?? 'Menu' }}</td>
                                                <td class="px-3.5 py-2 text-center text-muted">{{ $item->quantity }}×</td>
                                                <td class="px-3.5 py-2 text-right font-medium text-ink">Rp{{ number_format((int) $item->subtotal, 0, ',', '.') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr class="border-t border-line bg-white">
                                            <th colspan="2" class="px-3.5 py-2.5 text-right text-[12px] uppercase tracking-wider text-muted">Total Pre-Order</th>
                                            <td class="px-3.5 py-2.5 text-right font-bold text-primary">Rp{{ number_format($reservation->preorderTotal(), 0, ',', '.') }}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    @endif

                    {{-- Aksi Ubah Jadwal & Batalkan Reservasi (sesuai transisi ReservationStatus) --}}
                    @php
                        $canReschedule = $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Rescheduled);
                        $canCancel = $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Canceled);
                    @endphp

                    @if ($canReschedule || $canCancel)
                        <div class="border-t border-line pt-5 space-y-5">
                            <div class="flex flex-wrap gap-3">
                                @if ($canReschedule)
                                    <button
                                        type="button"
                                        data-status-toggle="reschedule"
                                        aria-expanded="{{ $hasRescheduleErrors ? 'true' : 'false' }}"
                                        aria-controls="customer-reschedule-panel"
                                        class="inline-flex items-center justify-center gap-2 rounded-[5px] bg-primary px-5 py-3 text-[13px] font-bold text-white hover:brightness-95 cursor-pointer"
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
                                        class="inline-flex items-center justify-center gap-2 rounded-[5px] border border-primary bg-transparent px-5 py-3 text-[13px] font-bold text-primary hover:bg-primary/5 cursor-pointer"
                                    >
                                        <span>Batalkan reservasi</span>
                                    </button>
                                @endif
                            </div>

                            @if ($canReschedule)
                                <div
                                    id="customer-reschedule-panel"
                                    class="{{ $hasRescheduleErrors ? '' : 'hidden' }} rounded-[5px] border border-line bg-cream p-5 space-y-4"
                                >
                                    <div>
                                        <h4 class="font-sans text-[15px] font-bold text-ink">Pilih Jadwal Baru ({{ $reservation->branch->name }})</h4>
                                        <p class="mt-1 text-[12px] text-muted">
                                            Jadwal baru harus memiliki sisa kuota yang mencukupi untuk {{ $reservation->guest_count }} tamu.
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
                                                class="w-full rounded-[5px] border border-line bg-white px-3.5 py-3 text-[13px] text-ink"
                                            >
                                                @if ($upcomingSlots->isEmpty())
                                                    <option value="">Belum ada slot kuota mendatang di cabang ini</option>
                                                @else
                                                    <option value="">Pilih slot jadwal baru...</option>
                                                    @foreach ($upcomingSlots as $slotOption)
                                                        <option
                                                            value="{{ $slotOption['id'] }}"
                                                            @selected((string) old('capacity_slot_id') === (string) $slotOption['id'])
                                                            @disabled($slotOption['is_current'])
                                                        >
                                                            {{ $slotOption['label'] }}
                                                        </option>
                                                    @endforeach
                                                @endif
                                            </select>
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
                                            <div class="rounded-[5px] border border-line bg-white p-4 space-y-2">
                                                <p class="text-[12px] font-bold text-ink uppercase tracking-wider">Alternatif Slot Tersedia</p>
                                                <ul class="space-y-1.5 text-[12px] text-muted">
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
                                    class="hidden rounded-[5px] border border-red/30 bg-blush/40 p-5 space-y-3"
                                >
                                    <p class="text-[13px] font-medium text-ink">
                                        Yakin ingin membatalkan reservasi <span class="font-mono font-bold">{{ $reservation->reservation_code }}</span>? Kuota slot akan langsung dilepaskan dan reservasi tidak dapat diaktifkan kembali.
                                    </p>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <form method="POST" action="{{ route('reservation.status.cancel') }}">
                                            @csrf
                                            <button
                                                type="submit"
                                                class="inline-flex items-center justify-center rounded-[5px] bg-red px-5 py-2.5 text-[13px] font-bold text-white hover:brightness-95 cursor-pointer"
                                            >
                                                Ya, batalkan reservasi
                                            </button>
                                        </form>
                                        <button
                                            type="button"
                                            data-status-close="cancel"
                                            class="text-[13px] font-bold text-ink hover:text-primary underline cursor-pointer"
                                        >
                                            Tetap reservasi
                                        </button>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Tautan Bantuan Admin Cabang --}}
                    <div class="flex flex-wrap items-center justify-between gap-4 border-t border-line pt-5 text-[13px]">
                        @if ($adminWhatsappUrl)
                            <a
                                href="{{ $adminWhatsappUrl }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 font-bold text-primary hover:underline"
                            >
                                <span>Hubungi Admin {{ $reservation->branch->name }} via WhatsApp</span>
                                <span aria-hidden="true">&nearr;</span>
                            </a>
                        @else
                            <a
                                href="https://www.instagram.com/nabecoffee.id/"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 font-bold text-primary hover:underline"
                            >
                                <span>Bantuan Admin (@nabecoffee.id)</span>
                                <span aria-hidden="true">&nearr;</span>
                            </a>
                        @endif

                        <a href="{{ url('/#outlet') }}" class="font-bold text-muted hover:text-primary">
                            Lihat info 4 cabang &rarr;
                        </a>
                    </div>
                </div>
            @endif
        </div>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const result = document.getElementById('lookup-error') || document.getElementById('reservation-result');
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
