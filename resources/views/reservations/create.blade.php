@extends('layouts.app')

@section('title', 'Reservasi Nabe Coffee Jogja — Pilih Cabang & Pre-Order')
@section('description', 'Reservasi meja dan pre-order menu online di 4 cabang Nabe Coffee Yogyakarta (Kusumanegara, Demangan, Soragan, Batikan). Cek sisa kuota kursi real-time.')
@section('canonical', route('reservation.create'))

@if (! empty($structuredData))
    @push('structured_data')
        <script type="application/ld+json">{!! $structuredData !!}</script>
    @endpush
@endif

@section('content')
    @php
        $steps = [
            1 => 'Cabang',
            2 => 'Waktu',
            3 => 'Pre-order',
            4 => 'Fasilitas',
            5 => 'Data diri',
            6 => 'Tiket',
        ];

        $stepHeadings = [
            1 => 'Pilih cabangmu.',
            2 => 'Kapan kita ketemu?',
            3 => 'Your favorites, ready.',
            4 => 'Make yourself at home.',
            5 => 'Sedikit tentang kamu.',
            6 => 'Ini tiket reservasimu.',
        ];

        $facilityOptions = [
            'Terminal charger',
            'Sound',
            'Microphone',
            'Meeting room',
            'Lainnya',
        ];

        $oldTime = old('reservation_time', $initialTime);
        $selectedTime = is_string($oldTime) && collect($initialSlots)->contains('time', $oldTime) ? $oldTime : '';
        $oldPathway = old('preorder_pathway', $promotion ? 'preorder' : null);
        $selectedPathway = in_array($oldPathway, ['preorder', 'outlet'], true) ? $oldPathway : '';
        $selectedFacilities = old('facilities', []);
        $isOutlet = $selectedPathway === 'outlet';
        $selectedPayment = $isOutlet ? 'outlet' : old('payment_scheme', 'dp');
        if (! $isOutlet && $dpRequired && $selectedPayment === 'outlet') {
            $selectedPayment = 'dp';
        }
        $selectedBranch = $branches->firstWhere('id', $selectedBranchId);
        $selectedBranchMenus = $selectedBranchId ? ($menusByBranch[$selectedBranchId] ?? []) : [];
        // Kuncinya ID menu, atau "ID:pilihan" untuk menu dengan beberapa ukuran.
        $oldPreorderItems = collect(old('preorder_items', $promotion ? [$promotion['key'] => 1] : []))
            ->reject(fn ($qty) => is_array($qty))
            ->map(fn ($qty) => max(0, (int) $qty))
            ->all();
        // Setiap pilihan yang bisa dipesan dari satu menu. Bentuknya sama dengan orderUnits() di script.blade.php.
        $orderUnits = fn (array $menu): array => count($menu['price_options']) > 1
            ? array_map(fn (array $option): array => ['key' => $menu['id'].':'.$option['label'], ...$option], $menu['price_options'])
            : [['key' => (string) $menu['id'], 'label' => '', 'price' => $menu['price'], 'sale' => $menu['sale']]];
        $initialUnits = collect($selectedBranchMenus)->flatMap($orderUnits);
        $initialPreorderTotal = $initialUnits->sum(fn (array $unit): int => $unit['sale'] * ($oldPreorderItems[$unit['key']] ?? 0));
        $initialPreorderCount = $initialUnits->sum(fn (array $unit): int => $oldPreorderItems[$unit['key']] ?? 0);
    @endphp

    <section class="flow-page {{ $ticket ? 'is-issued' : '' }}">
        <p class="eyebrow mb-2 text-primary">Reservasi Meja &amp; Pre-Order Nabe Coffee Jogja</p>
        <h1 id="reservation-page-title" class="flow-title {{ $ticket ? 'is-small' : '' }}">{{ $ticket ? "YOU'RE ON THE LIST!" : 'A PLACE FOR YOUR PLANS.' }}</h1>

        {{-- 6-Step Progress Bar --}}
        <nav aria-label="Tahapan reservasi" class="reservation-progress grid grid-cols-6">
            @foreach ($steps as $stepNumber => $stepLabel)
                @php
                    $isDoneOrActive = $initialStep >= $stepNumber;
                    // Progressive stepper locking (issue #104): langkah yang belum
                    // dicapai (di atas maxReachedStep awal = initialStep) dan Step 6
                    // sebelum tiket terbentuk tidak bisa diklik untuk melompat.
                    $isLocked = $ticket ? $stepNumber < 6 : $stepNumber > $initialStep;
                @endphp
                <button
                    type="button"
                    aria-label="Langkah {{ $stepNumber }} dari 6, {{ $stepLabel }}"
                    @if ($initialStep === $stepNumber) aria-current="step" @endif
                    data-progress-step="{{ $stepNumber }}"
                    @if ($isLocked) disabled aria-disabled="true" @endif
                    class="progress-step-btn flex items-center gap-2 px-3 py-2.5 rounded-[5px] border text-left transition-colors {{ $isDoneOrActive ? 'border-primary bg-primary text-white' : 'border-line bg-white text-muted' }} {{ $isLocked ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer' }}"
                >
                    <span class="w-6 h-6 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0 {{ $isDoneOrActive ? 'bg-lime text-primary-dark' : 'bg-soft text-ink' }}" data-progress-badge>
                        {{ $stepNumber }}
                    </span>
                    <small class="text-[11px] font-bold uppercase tracking-wider leading-tight">{{ $stepLabel }}</small>
                </button>
            @endforeach
        </nav>

        @if ($errors->any())
            <div id="reservation-errors" tabindex="-1" class="mb-6 rounded-[5px] border border-red bg-blush/40 p-4 text-blush-ink text-[13px]" role="alert">
                <p class="font-bold mb-1">Periksa kembali data reservasimu:</p>
                <ul class="list-disc pl-5 space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($promotion && ! $ticket)
            @php $promoPlaces = count($promotion['branches']) === count($branches) ? 'semua cabang' : collect($promotion['branches'])->map(fn ($branch) => \Illuminate\Support\Str::after($branch->name, 'Nabe Coffee '))->join(', ', ' dan '); @endphp
            <p class="resv-promo"><strong>{{ $promotion['title'] }}</strong> bisa dipesan di {{ $promoPlaces }}. {{ $promotion['is_bundle'] ? 'Pilih jadwalnya, paketnya sudah masuk ke pre-ordermu.' : 'Harganya langsung terpotong saat kamu memilih menu.' }}</p>
        @endif

        <div class="{{ $ticket ? '' : 'resv-grid' }}">
            {{-- Kolom Kiri: Form Multi-Step atau Tiket --}}
            <div class="{{ $ticket ? '' : 'resv-card' }}">
                <span id="step-eyebrow" class="sr-only">Langkah {{ $initialStep }} dari 6</span>
                <h2 id="step-heading" tabindex="-1" class="resv-heading {{ $ticket ? 'sr-only' : '' }}">
                    {{ $stepHeadings[$initialStep] ?? $stepHeadings[1] }}
                </h2>

                @if ($ticket)
                    {{-- Step 6: Tiket Reservasi Pending --}}
                    @php $visit = \Illuminate\Support\Carbon::parse($ticket['reservation_date'])->locale('id'); @endphp
                    <div id="step-6-ticket" class="ticket is-wide is-printed">
                        <div class="ticket-top">
                            <p class="ticket-code">{{ $ticket['code'] }}</p>
                            <p class="ticket-when">{{ $visit->translatedFormat('l, j F') }} <span>{{ str_replace(':', '.', substr((string) $ticket['reservation_time_label'], 0, 5)) }}</span></p>
                            <p class="ticket-where">{{ $ticket['branch_name'] }}, {{ $ticket['guests'] }} orang</p>
                            <span class="ticket-stamp">{{ $ticket['status_label'] }}</span>
                        </div>
                        <div class="ticket-tear" aria-hidden="true"></div>
                        <div class="ticket-body">
                        <p class="text-[16px] text-ink">
                            @if (($ticket['status'] ?? 'pending') === 'confirmed')
                                Hai <strong>{{ $ticket['customer_name'] }}</strong>, reservasimu langsung terkonfirmasi. E-tiket dan setiap perubahannya dikirim ke <strong class="[overflow-wrap:anywhere]">{{ $ticket['customer_email'] }}</strong>.
                            @else
                                Hai <strong>{{ $ticket['customer_name'] }}</strong>, simpan kode ini. Konfirmasi admin dan setiap perubahannya dikirim ke <strong class="[overflow-wrap:anywhere]">{{ $ticket['customer_email'] }}</strong>.
                            @endif
                            Belum ada di kotak masuk? Cek folder spam.
                        </p>

                        <div class="ticket-columns">
                        <dl class="ticket-facts">
                            <div>
                                <dt>Kontak</dt>
                                <dd class="text-ink">
                                    {{ $ticket['customer_phone'] }}<br>
                                    <span class="text-muted">{{ $ticket['customer_email'] }}</span>
                                </dd>
                            </div>
                            @if (empty($ticket['preorder_items']))
                                <div>
                                    <dt>Menu</dt>
                                    <dd class="text-ink">{{ $ticket['preorder_pathway_label'] }}</dd>
                                </div>
                            @endif
                            <div>
                                <dt>Acara &amp; Fasilitas</dt>
                                <dd class="text-ink">
                                    {{ $ticket['event_purpose'] ?: 'Kunjungan biasa' }} &middot;
                                    {{ !empty($ticket['facilities']) ? implode(', ', $ticket['facilities']) : 'Tidak ada permintaan' }}
                                </dd>
                            </div>
                            @if ($ticket['notes'])
                                <div>
                                    <dt>Catatan</dt>
                                    <dd class="text-ink">{{ $ticket['notes'] }}</dd>
                                </div>
                            @endif
                            <div class="is-full">
                                <dt>Skema Pembayaran</dt>
                                <dd class="text-ink">
                                    {{ $ticket['payment_scheme_label'] }} &middot;
                                    @if ($ticket['payment_scheme'] === 'outlet')
                                        <span class="text-muted">Silakan bayar di kasir saat tiba di outlet.</span>
                                    @else
                                        <span class="text-muted">Status: {{ $ticket['payment_status_label'] ?? 'Menunggu konfirmasi' }}. Kirim bukti transfer melalui WhatsApp admin cabang.</span>
                                    @endif
                                    @if (($ticket['down_payment_amount'] ?? 0) > 0)
                                        <span class="block text-muted">Acuan DP: Rp{{ number_format((int) $ticket['down_payment_amount'], 0, ',', '.') }}</span>
                                    @endif
                                </dd>
                            </div>
                        </dl>

                        @if (! empty($ticket['preorder_items']))
                            <div id="ticket-preorder-summary" class="ticket-order">
                                <h3>Ringkasan Pre-Order Menu</h3>
                                <ul>
                                    @foreach ($ticket['preorder_items'] as $preorderItem)
                                        <li>
                                            <b>{{ $preorderItem['quantity'] }}&times;</b>
                                            <span>{{ $preorderItem['label'] }}@if ($preorderItem['detail'])<small>{{ $preorderItem['detail'] }}</small>@endif</span>
                                            <strong>Rp{{ number_format($preorderItem['subtotal'], 0, ',', '.') }}</strong>
                                        </li>
                                    @endforeach
                                </ul>
                                <p><span>Total Pre-Order, {{ $ticket['preorder_item_count'] ?? 0 }} item</span> <strong>Rp{{ number_format($ticket['preorder_total'] ?? 0, 0, ',', '.') }}</strong></p>
                            </div>
                        @elseif (($ticket['preorder_pathway'] ?? 'outlet') === 'preorder')
                            <p class="rounded-[5px] border border-line bg-soft/60 p-3.5 text-[13px] text-muted">
                                Jalur Pre-Order dipilih tanpa item menu (Total Pre-Order: Rp0).
                            </p>
                        @endif
                        </div>

                        @if ($ticket['is_large_group'])
                            <p class="rounded-2xl bg-soft p-4 text-[14px] text-ink">
                                Reservasi ini diprioritaskan supaya tim cabang sempat menyiapkan tempat dan fasilitasnya.
                            </p>
                        @endif

                        <div class="ticket-actions">
                            @php $waUrl = $ticket['whatsapp_url'] ?? null; @endphp

                            @if ($waUrl)
                                <x-button variant="primary" href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer">
                                    Hubungi Admin via WhatsApp <span>&nearr;</span>
                                </x-button>
                            @else
                                <span class="inline-flex items-center px-4 py-3 rounded-[5px] border border-line bg-soft text-muted text-[12px] font-semibold">
                                    Kontak WhatsApp cabang belum dikonfigurasi admin
                                </span>
                            @endif

                            <x-button variant="outline" href="{{ url('/status') }}">
                                Cek Status <span>&nearr;</span>
                            </x-button>

                            <x-button variant="outline" href="{{ route('reservation.create') }}">
                                Buat Reservasi Baru <span>&rarr;</span>
                            </x-button>
                        </div>
                        </div>
                    </div>
                @else
                    {{-- Form Multi-Step (Step 1 - 5) --}}
                    <form id="reservation-form" method="POST" action="{{ route('reservation.store') }}" novalidate>
                        @csrf
                        <input type="hidden" name="branch_id" id="input-branch-id" value="{{ $selectedBranchId }}">
                        <input type="hidden" name="reservation_time" id="input-reservation-time" value="{{ $selectedTime }}">
                        <input type="hidden" name="guests" id="input-guests" value="{{ $initialGuests }}">

                        {{-- STEP 1: Pilih Cabang --}}
                        <div data-step-panel="1" class="step-panel space-y-4 {{ $initialStep === 1 ? '' : 'hidden' }}">
                            @if ($branches->isEmpty())
                                <div class="rounded-[5px] border border-line bg-soft p-5 text-[13px] text-muted">
                                    Belum ada data cabang tersedia saat ini.
                                </div>
                            @else
                                <div class="branch-choices" id="branch-choices-list">
                                    @foreach ($branches as $branch)
                                        @php
                                            $isSelected = (int) $selectedBranchId === (int) $branch->id;
                                            $openLabel = str_replace(':', '.', substr((string) $branch->opens_at, 0, 5));
                                            $closeLabel = str_replace(':', '.', substr((string) $branch->closes_at, 0, 5));
                                            if ($closeLabel === '23.59') {
                                                $closeLabel = '00.00';
                                            }
                                            $hours = "{$openLabel}–{$closeLabel}";
                                        @endphp
                                        <button
                                            type="button"
                                            data-branch-choice="{{ $branch->id }}"
                                            data-branch-name="{{ $branch->name }}"
                                            data-branch-address="{{ $branch->address }}"
                                            data-branch-photo="{{ \App\Services\Media\ImageVariants::url($branch->imageUrl(), 1000) }}"
                                            aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                                            class="branch-choice-btn w-full text-left flex items-center justify-between gap-4 p-4 rounded-[5px] border transition-colors cursor-pointer {{ $isSelected ? 'border-primary bg-sky/30' : 'border-line bg-white hover:border-primary/50' }}"
                                        >
                                            @if ($branch->imageUrl())
                                                <x-photo :src="$branch->imageUrl()" sizes="(min-width: 64rem) 300px, 45vw" alt="" loading="lazy" />
                                            @endif
                                            <div class="space-y-1 min-w-0">
                                                <strong>@if (str_starts_with($branch->name, 'Nabe Coffee '))<span class="sr-only">Nabe Coffee </span>@endif{{ Str::after($branch->name, 'Nabe Coffee ') }}</strong>
                                                <small class="block text-[12px] text-muted">{{ $branch->address }}</small>
                                                <span class="inline-block text-[11px] font-mono text-primary font-semibold">{{ $hours }} WIB</span>
                                            </div>
                                            <span data-branch-radio class="inline-flex h-5 w-5 shrink-0 items-center justify-center text-primary" aria-hidden="true">
                                                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                    <circle cx="10" cy="10" r="8" />
                                                    <circle data-branch-radio-dot cx="10" cy="10" r="4" fill="currentColor" stroke="none" class="{{ $isSelected ? '' : 'hidden' }}" />
                                                </svg>
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                            @endif

                            @error('branch_id')
                                <p class="text-red text-[12px] font-medium" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- STEP 2: Tanggal, Jumlah Tamu & Slot Jam --}}
                        <div data-step-panel="2" class="step-panel space-y-5 {{ $initialStep === 2 ? '' : 'hidden' }}">
                            <div class="space-y-7">
                                <div class="date-field">
                                    <label for="input-reservation-date" class="resv-label">
                                        Tanggal<span class="max-md:hidden"> kunjungan</span> <span class="text-red">*</span>
                                    </label>
                                    <input
                                        type="date"
                                        id="input-reservation-date"
                                        name="reservation_date"
                                        min="{{ now()->toDateString() }}"
                                        value="{{ $initialDate }}"
                                        class="date-input"
                                        required
                                    />
                                    <div id="date-strip" class="date-strip" role="group" aria-label="Pilih tanggal kunjungan" hidden></div>
                                    @error('reservation_date')
                                        <p class="text-red text-[12px] font-medium mt-1.5" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="guest-field">
                                    <span class="resv-label">
                                        Jumlah tamu <span class="text-red">*</span>
                                    </span>
                                    <div id="guest-crowd" class="guest-crowd" aria-hidden="true"></div>
                                    <div class="guest-stepper">
                                        <button
                                            type="button"
                                            id="btn-guests-minus"
                                            aria-label="Kurangi tamu"
                                            class="size-11 round-btn"
                                        >
                                            &minus;
                                        </button>
                                        <strong id="guests-display" aria-live="polite">{{ $initialGuests }} orang</strong>
                                        <button
                                            type="button"
                                            id="btn-guests-plus"
                                            aria-label="Tambah tamu"
                                            class="size-11 round-btn"
                                        >
                                            +
                                        </button>
                                    </div>
                                    <div id="guest-chips" class="guest-chips" hidden></div>
                                    @error('guests')
                                        <p class="text-red text-[12px] font-medium mt-1.5" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            <p id="large-group-notice" class="rounded-2xl bg-lime p-4 text-[14px] font-medium text-ink {{ $initialGuests >= 10 ? '' : 'hidden' }}">
                                Rombongan besar — kami siapkan tempat &amp; fasilitas khusus.
                            </p>

                            <div>
                                <div class="flex items-center justify-between mb-2">
                                    <span class="resv-label">Pilih jam kunjungan</span>
                                    <span id="slots-loading-indicator" role="status" class="text-[11px] text-muted hidden">Memeriksa kuota...</span>
                                </div>

                                <div id="slot-grid" class="slot-grid {{ empty($initialSlots) ? 'hidden' : '' }}">
                                    @foreach ($initialSlots as $timeSlot)
                                        @php
                                            $isSlotSelected = $selectedTime === $timeSlot['time'];
                                        @endphp
                                        <button
                                            type="button"
                                            data-slot-time="{{ $timeSlot['time'] }}"
                                            data-slot-available="{{ $timeSlot['is_available'] ? '1' : '0' }}"
                                            data-slot-closed="{{ ($timeSlot['is_closed'] ?? false) ? '1' : '0' }}"
                                            class="slot-choice-btn p-3.5 rounded-[5px] border text-left transition-colors cursor-pointer {{ $isSlotSelected ? 'border-primary bg-sky/30' : 'border-line bg-white hover:border-primary/50' }}"
                                        >
                                            <strong class="block text-[15px] font-bold text-ink">{{ $timeSlot['label'] }}</strong>
                                            <small class="block text-[11px] text-muted mt-0.5">
                                                {{ ($timeSlot['is_closed'] ?? false) ? 'Tutup' : $timeSlot['density'].' · tersisa '.$timeSlot['remaining'].' kursi' }}
                                            </small>
                                            <span class="block size-2 rounded-full mt-2 {{ $timeSlot['is_available'] ? 'bg-primary' : 'bg-red' }}"></span>
                                        </button>
                                    @endforeach
                                </div>

                                <p
                                    id="slots-empty-message"
                                    class="rounded-[5px] border border-line bg-soft p-4 text-[13px] text-muted {{ empty($initialSlots) ? '' : 'hidden' }}"
                                >
                                    {{ $selectedBranchId ? 'Belum ada slot tersedia untuk tanggal ini. Silakan pilih tanggal atau cabang lain.' : 'Pilih cabang terlebih dahulu untuk melihat jam yang tersedia.' }}
                                </p>

                                @error('reservation_time')
                                    <p class="text-red text-[12px] font-medium mt-2" role="alert">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Dedicated 3-Alternative Container (Boundary untuk Modul 4.3) --}}
                            @php
                                // Alternatif hanya ditampilkan untuk jam yang benar-benar
                                // dipilih pembeli dan ternyata penuh (issue #104); daftar
                                // alternatif malam hari dirender script saat halaman dimuat.
                                $currentSlot = $selectedTime !== ''
                                    ? collect($initialSlots)->firstWhere('time', $selectedTime)
                                    : null;
                                $isCurrentSlotFull = $currentSlot ? ! $currentSlot['is_available'] : false;
                            @endphp
                            <div
                                id="slot-alternatives-container"
                                class="rounded-2xl bg-blush/60 p-4 space-y-3 {{ $isCurrentSlotFull ? '' : 'hidden' }}"
                                aria-live="polite"
                            >
                                <h4 id="slot-alternatives-heading" class="text-[15px] font-bold text-blush-ink">
                                    {{ ($currentSlot['is_closed'] ?? false) ? 'Cabang tutup, ini pilihan lain' : 'Slot penuh — alternatif untukmu' }}
                                </h4>
                                <div id="slot-alternatives-list" class="space-y-2">
                                    <p class="text-[12px] text-ink">
                                        {{ ($currentSlot['is_closed'] ?? false) ? 'Silakan pilih jadwal atau cabang lain.' : 'Slot yang dipilih tidak mencukupi untuk jumlah tamu saat ini. Silakan pilih jam lain yang tersedia atau hubungi admin cabang untuk penyesuaian rombongan.' }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        {{-- STEP 3: Pre-Order Pathway (Boundary untuk Modul 5.1) --}}
                        <div data-step-panel="3" class="step-panel space-y-4 {{ $initialStep === 3 ? '' : 'hidden' }}">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <label class="flex items-start gap-3 p-4 rounded-[5px] border cursor-pointer transition-colors {{ $selectedPathway === 'preorder' ? 'border-primary bg-sky/30' : 'border-line bg-white hover:border-primary/50' }}" data-pathway-card="preorder">
                                    <input
                                        type="radio"
                                        name="preorder_pathway"
                                        value="preorder"
                                        class="mt-1 accent-primary"
                                        {{ $selectedPathway === 'preorder' ? 'checked' : '' }}
                                    />
                                    <span>
                                        <strong class="block text-[14px] text-ink">Pre-Order Menu</strong>
                                        <small class="block text-[12px] text-muted mt-1">
                                            Siapkan menu favoritmu lebih awal sebelum tiba di cabang.
                                        </small>
                                    </span>
                                </label>

                                <label class="flex items-start gap-3 p-4 rounded-[5px] border cursor-pointer transition-colors {{ $selectedPathway === 'outlet' ? 'border-primary bg-sky/30' : 'border-line bg-white hover:border-primary/50' }}" data-pathway-card="outlet">
                                    <input
                                        type="radio"
                                        name="preorder_pathway"
                                        value="outlet"
                                        class="mt-1 accent-primary"
                                        {{ $selectedPathway === 'outlet' ? 'checked' : '' }}
                                    />
                                    <span>
                                        <strong class="block text-[14px] text-ink">Order Langsung di Outlet</strong>
                                        <small class="block text-[12px] text-muted mt-1">
                                            Pesan menu langsung di kasir saat kamu tiba di cabang.
                                        </small>
                                    </span>
                                </label>
                            </div>

                            <div id="preorder-catalog-panel" class="space-y-4 {{ $selectedPathway === 'preorder' ? '' : 'hidden' }}">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <strong class="block text-[13px] text-ink">Pilih Menu Cabang (<span id="preorder-branch-label">{{ $selectedBranch?->name ?? 'Cabang terpilih' }}</span>)</strong>
                                    </div>
                                    <a
                                        id="preorder-catalog-link"
                                        data-base-url="{{ route('menu.index') }}"
                                        href="{{ route('menu.index', ['branch_id' => $selectedBranchId]) }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-[12px] font-bold text-primary hover:underline"
                                    >
                                        Lihat Katalog Lengkap &nearr;
                                    </a>
                                </div>

                                <label class="block">
                                    <span class="sr-only">Cari menu pre-order</span>
                                    <input
                                        type="search"
                                        id="preorder-menu-search"
                                        placeholder="Cari nama menu di cabang ini..."
                                        class="w-full rounded-[5px] border border-line bg-white px-3.5 py-2.5 text-ink placeholder:text-muted"
                                    />
                                </label>
                                <p id="preorder-expired-note" class="text-[14px] text-blush-ink" role="status" hidden></p>
                                <p id="preorder-promo-note" class="text-[14px] text-blush-ink {{ collect($selectedBranchMenus)->contains('promo', true) ? '' : 'hidden' }}">
                                    Cabang ini sedang ada promo. <a href="{{ url('/#promo') }}" target="_blank" rel="noopener" class="font-bold underline underline-offset-2">Lihat promonya</a>
                                </p>
                                <div class="preorder-bar">
                                    <div id="preorder-category-filter" class="preorder-tabs" role="group" aria-label="Kategori menu pre-order">
                                        @foreach (['' => 'Semua', 'Promo' => 'Promo'] + array_combine(\App\Enums\MenuCategory::options(), \App\Enums\MenuCategory::options()) as $catValue => $catLabel)
                                            <button type="button" class="chip" data-preorder-category="{{ $catValue }}" aria-pressed="false" @if ($catValue === 'Promo') hidden @endif>{{ $catLabel }}</button>
                                        @endforeach
                                    </div>
                                </div>

                                <div id="preorder-no-results" class="hidden rounded-[5px] border border-dashed border-line bg-cream p-4 text-center text-[13px]">
                                    <p role="status">Tidak ada menu yang cocok dengan pencarian ini.</p>
                                    <button type="button" id="preorder-reset-search" class="min-h-11 cursor-pointer px-3 font-bold text-primary underline">Reset pencarian</button>
                                </div>
                                <div id="preorder-menu-list" class="preorder-list">
                                    @foreach ($selectedBranchMenus as $menu)
                                        @php
                                            $units = $orderUnits($menu);
                                            $qty = array_sum(array_map(fn (array $unit): int => $oldPreorderItems[$unit['key']] ?? 0, $units));
                                        @endphp
                                        @if ($loop->first || $selectedBranchMenus[$loop->index - 1]['category'] !== $menu['category'])
                                            <h3 class="preorder-group" data-preorder-group="{{ $menu['category'] }}">{{ $menu['category'] }}</h3>
                                        @endif
                                        <div
                                            data-preorder-item-row="{{ $menu['id'] }}"
                                            data-menu-price="{{ $menu['price'] }}"
                                            data-menu-name="{{ $menu['name'] }}"
                                            data-menu-category="{{ $menu['category'] }}"
                                            class="preorder-row {{ $qty > 0 ? 'is-picked is-open' : '' }}"
                                        >
                                            <div class="flex items-center gap-3 min-w-0">
                                                @php
                                                    $preorderImageUrl = $menu['image_url'] ?? \App\Models\Menu::resolvePhotoUrl($menu['image'] ?? null);
                                                @endphp
                                                @if ($preorderImageUrl)
                                                    <img
                                                        src="{{ $menu['thumb_url'] ?? $preorderImageUrl }}"
                                                        alt="{{ $menu['name'] }}"
                                                        class="preorder-thumb w-14 h-14 rounded-[5px] bg-white object-contain p-1 shrink-0"
                                                        loading="lazy"
                                                    />
                                                @else
                                                    <div class="grid h-14 w-14 shrink-0 place-items-center rounded-[5px] bg-soft" aria-hidden="true">
                                                        <img
                                                            src="{{ asset('images/brand/logo-nabe-160.png') }}"
                                                            alt=""
                                                            class="h-6 w-auto opacity-70"
                                                            loading="lazy"
                                                        >
                                                    </div>
                                                @endif
                                                <div class="min-w-0">
                                                    <strong class="block text-[15px] text-ink leading-tight">
                                                        {{ $menu['name'] }}
                                                        @if ($menu['best_seller'])
                                                            <span class="ml-1 inline-block rounded-[4px] bg-gold px-2 py-0.5 text-[11px] font-bold text-gold-ink">Terlaris</span>
                                                        @endif
                                                    </strong>
                                                    <x-price-options :menu="$menu" class="mt-1" />
                                                </div>
                                            </div>

                                            @if (count($units) > 1)
                                                <button type="button" data-options-toggle class="size-11 round-btn" aria-expanded="{{ $qty > 0 ? 'true' : 'false' }}" aria-label="Pilihan {{ $menu['name'] }}">+</button>
                                                <ul class="preorder-options">
                                                    @foreach ($units as $unit)
                                                        <li>
                                                            <span>{{ $unit['label'] }}</span>
                                                            <b><x-price :price="$unit['price']" :sale="$unit['sale']" /></b>
                                                            <x-qty-stepper :key="$unit['key']" :name="$menu['name'].' '.$unit['label']" :qty="$oldPreorderItems[$unit['key']] ?? 0" />
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            @else
                                                <div class="preorder-qty">
                                                    <span data-item-subtotal class="text-[12px] font-semibold text-ink {{ $qty > 0 ? '' : 'hidden' }}">
                                                        Rp{{ number_format($menu['sale'] * $qty, 0, ',', '.') }}
                                                    </span>
                                                    <x-qty-stepper :key="$menu['id']" :name="$menu['name']" :qty="$qty" />
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>

                                <p id="preorder-empty-message" class="rounded-[5px] border border-line bg-soft p-4 text-[13px] text-muted {{ empty($selectedBranchMenus) ? '' : 'hidden' }}">
                                    Belum ada menu tersedia untuk pre-order di cabang ini.
                                </p>

                                <div id="preorder-subtotal-bar" aria-live="polite" class="flex items-center justify-between gap-4 rounded-2xl bg-soft px-5 py-4 text-[14px]">
                                    <span class="text-ink">
                                        Total dipilih: <strong id="preorder-item-count">{{ $initialPreorderCount }} item</strong>
                                    </span>
                                    <span class="text-ink">
                                        Total pre-order: <strong id="preorder-total-display" class="text-primary">Rp{{ number_format($initialPreorderTotal, 0, ',', '.') }}</strong>
                                    </span>
                                </div>
                            </div>

                            @error('preorder_pathway')
                                <p class="text-red text-[12px] font-medium" role="alert">{{ $message }}</p>
                            @enderror
                            @error('preorder_items')
                                <p class="text-red text-[12px] font-medium" role="alert">{{ $message }}</p>
                            @enderror
                            @error('preorder_items.*')
                                <p class="text-red text-[12px] font-medium" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- STEP 4: Acara & Fasilitas --}}
                        <div data-step-panel="4" class="step-panel space-y-5 {{ $initialStep === 4 ? '' : 'hidden' }}">
                            <div>
                            <x-input
                                name="event_purpose"
                                label="Acara / tujuan kunjungan"
                                placeholder="Nongkrong, meeting, atau acara komunitas?"
                            />
                            <div id="purpose-chips" class="guest-chips" hidden></div>
                            </div>

                            <div>
                                <span class="resv-label">
                                    Fasilitas yang kamu butuhkan
                                </span>
                                <p class="text-[12px] text-muted mb-3">
                                    Permintaan fasilitas akan dikonfirmasi oleh admin cabang sesuai ketersediaan.
                                </p>
                                <div class="flex flex-wrap gap-2.5">
                                    @foreach ($facilityOptions as $facility)
                                        <label class="chip">
                                            <input
                                                type="checkbox"
                                                name="facilities[]"
                                                value="{{ $facility }}"
                                                class="accent-primary"
                                                {{ in_array($facility, $selectedFacilities, true) ? 'checked' : '' }}
                                            />
                                            <span>{{ $facility }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('facilities')
                                    <p class="text-red text-[12px] font-medium mt-1.5" role="alert">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="input-notes" class="resv-label">
                                    Catatan khusus
                                </label>
                                <textarea
                                    id="input-notes"
                                    name="notes"
                                    rows="3"
                                    placeholder="Ceritakan kebutuhanmu di sini…"
                                    class="w-full bg-white text-ink text-[14px] rounded-[5px] px-4 py-3 border border-line focus:border-primary placeholder:text-muted/60"
                                >{{ old('notes') }}</textarea>
                                @error('notes')
                                    <p class="text-red text-[12px] font-medium mt-1.5" role="alert">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        {{-- STEP 5: Data Diri & Skema Pembayaran --}}
                        <div data-step-panel="5" class="step-panel space-y-4 {{ $initialStep === 5 ? '' : 'hidden' }}">
                            <x-input
                                name="customer_name"
                                label="Nama lengkap"
                                :required="true"
                                autocomplete="name"
                                placeholder="Nama lengkap pemesan"
                            />

                            <x-input
                                name="customer_phone"
                                type="tel"
                                label="Nomor WhatsApp"
                                :required="true"
                                autocomplete="tel"
                                placeholder="08xxxxxxxxxx"
                            />

                            <x-input
                                name="customer_email"
                                type="email"
                                label="Email"
                                :required="true"
                                autocomplete="email"
                                placeholder="nama@email.com"
                            />

                            <div>
                                <label for="input-payment-scheme" class="resv-label">
                                    Skema pembayaran <span class="text-red">*</span>
                                </label>
                                <select
                                    id="input-payment-scheme"
                                    name="payment_scheme"
                                    data-dp-required="{{ $dpRequired ? '1' : '0' }}"
                                    aria-describedby="payment-guidance"
                                    class="w-full bg-white text-ink text-[14px] rounded-[5px] px-4 py-3 border border-line focus:border-primary"
                                >
                                    <option value="dp" @selected($selectedPayment === 'dp') @disabled($isOutlet)>DP / Uang Muka</option>
                                    <option value="full" @selected($selectedPayment === 'full') @disabled($isOutlet)>Pelunasan Penuh</option>
                                    <option value="outlet" @selected($selectedPayment === 'outlet') @disabled($dpRequired && ! $isOutlet)>Bayar di Outlet</option>
                                </select>
                                @error('payment_scheme')
                                    <p class="text-red text-[12px] font-medium mt-1.5" role="alert">{{ $message }}</p>
                                @enderror
                            </div>

                            <p id="payment-guidance" class="rounded-[5px] border border-line bg-soft p-3.5 text-[12px] text-muted leading-relaxed">
                                <span id="outlet-guidance" {{ $isOutlet ? '' : 'hidden' }}>Pesan dan bayar di kasir saat tiba. DP dan pelunasan melalui WhatsApp hanya berlaku untuk pre-order.</span>
                                <span id="preorder-guidance" {{ $isOutlet ? 'hidden' : '' }}>{{ $dpRequired ? 'Untuk pre-order, pilih DP atau pelunasan penuh.' : 'Kamu juga bisa membayar di outlet.' }} DP atau pelunasan dilakukan melalui WhatsApp admin cabang setelah tiket terbit.</span>
                            </p>

                            <div class="sr-only" aria-hidden="true">
                                <label for="reservation-website">Kosongkan kolom ini</label>
                                <input type="text" name="website" id="reservation-website" tabindex="-1" autocomplete="off">
                            </div>

                            <x-turnstile action="reservation" />

                            <p class="text-[12px] leading-relaxed text-muted">Datamu dipakai untuk mengurus reservasi ini. <a href="{{ route('privacy') }}" target="_blank" rel="noopener" class="font-bold text-primary underline underline-offset-4">Lihat cara datamu dipakai.</a></p>
                        </div>

                        {{-- Client-side Step Error --}}
                        <p id="client-step-error" tabindex="-1" class="hidden text-red text-[12px] font-medium mt-4" role="alert"></p>

                        {{-- Navigasi Antar Langkah --}}
                        <div class="step-nav">
                            <button
                                type="button"
                                id="btn-step-prev"
                                class="min-h-11 text-[13px] font-bold text-primary hover:underline cursor-pointer {{ $initialStep === 1 ? 'invisible' : '' }}"
                            >
                                &larr; Kembali
                            </button>

                            <p id="step-nav-summary" class="step-nav-summary" aria-hidden="true"></p>
                            <div class="flex items-center gap-3 ml-auto">
                                <div id="btn-step-next-wrap" class="{{ $initialStep === 5 ? 'hidden' : '' }}">
                                    <x-button
                                        type="button"
                                        variant="primary"
                                        id="btn-step-next"
                                    >
                                        <span id="btn-step-next-label">Lanjut</span>
                                        <span>&rarr;</span>
                                    </x-button>
                                </div>

                                <div id="btn-submit-reservation-wrap" class="{{ $initialStep === 5 ? '' : 'hidden' }}">
                                    <x-button
                                        type="submit"
                                        variant="primary"
                                        id="btn-submit-reservation"
                                    >
                                        <span>Konfirmasi Reservasi</span>
                                        <span>&rarr;</span>
                                    </x-button>
                                </div>
                            </div>
                        </div>
                    </form>
                @endif
            </div>

            {{-- Kolom kanan: tiket yang terisi mengikuti pilihan --}}
            @unless ($ticket)
                <aside class="resv-side">
                    <div id="trip-ticket" class="ticket" data-guest-word="tamu">
                        <div class="ticket-top trip-top">
                            <h3 class="trip-label">Ringkasan reservasi</h3>
                            <p id="summary-branch-name" class="trip-branch">{{ $selectedBranch?->name ?? 'Cabang belum dipilih' }}</p>
                            <p id="summary-branch-address" class="trip-address">{{ $selectedBranch?->address }}</p>
                            <div class="trip-window" aria-hidden="true">
                                <img id="trip-photo" alt="" @if ($selectedBranch?->imageUrl()) src="{{ \App\Services\Media\ImageVariants::url($selectedBranch->imageUrl(), 1000) }}" @else hidden @endif>
                            </div>
                        </div>
                        <div class="ticket-tear" aria-hidden="true"></div>
                        <div class="ticket-body trip-rows">
                            <p><span>Waktu</span> <strong id="summary-datetime">{{ $selectedTime !== '' ? $initialDate.' · '.str_replace(':', '.', $selectedTime) : 'Belum dipilih' }}</strong></p>
                            <p><span>Jumlah tamu</span> <strong id="summary-guests">{{ $initialGuests }} tamu</strong></p>
                            <p><span>Menu</span> <strong id="summary-pathway">{{ $selectedPathway === 'preorder' ? 'Pre-Order Menu' : ($selectedPathway === 'outlet' ? 'Order Langsung di Outlet' : 'Belum dipilih') }}</strong></p>
                            <div id="summary-preorder-box" class="{{ $selectedPathway === 'preorder' && $initialPreorderCount > 0 ? '' : 'hidden' }}">
                                <div id="summary-picks" class="trip-picks" aria-hidden="true"></div>
                                <p><span id="summary-preorder-count">{{ $initialPreorderCount }} item</span> <strong id="summary-preorder-total">Rp{{ number_format($initialPreorderTotal, 0, ',', '.') }}</strong></p>
                            </div>
                        </div>
                    </div>
                    <p class="trip-help">Bingung pilih tempat? <button type="button" data-open-chat>Tanya chatbot</button> atau <a href="{{ url('/#outlet') }}">lihat info cabang</a>.</p>
                </aside>
            @endunless
        </div>
    </section>

    @if ($ticket)
        <script>
            const ticketHeading = document.getElementById('step-heading');
            ticketHeading.focus({ preventScroll: true });
            ticketHeading.scrollIntoView({ block: 'start' });
        </script>
    @else
        @include('reservations.partials.script', [
            'initialStep' => $initialStep,
            'slotsEndpoint' => route('reservation.slots'),
            'stepHeadings' => $stepHeadings,
            'menusByBranch' => $scriptMenusByBranch ?? $menusByBranch,
            'initialBranchId' => $selectedBranchId,
            'initialPreorderItems' => $oldPreorderItems,
            'initialAlternatives' => $initialAlternatives ?? [],
            'requestedPromo' => $promotion['key'] ?? null,
        ])
    @endif
@endsection
