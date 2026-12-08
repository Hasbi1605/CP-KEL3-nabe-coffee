@extends('layouts.admin')

@section('title', 'Konfigurasi Pembayaran')
@section('page_title', 'Konfigurasi Pembayaran')

@section('content')
    @php
        $dpRequired = (bool) old('dp_required', $settings['dp_required']);
        $dpType = (string) old('dp_type', $settings['dp_type']);
        $dpPercent = (int) old('dp_percent', $settings['dp_percent']);
        $dpFixedAmount = (int) old('dp_fixed_amount', $settings['dp_fixed_amount']);
        $sampleTotal = 100000;
        $sampleDp = $dpRequired
            ? min($sampleTotal, $dpType === 'percent' ? (int) round($sampleTotal * $dpPercent / 100) : $dpFixedAmount)
            : 0;
    @endphp

    <div class="max-w-3xl">
        <p class="mb-2 text-[11px] font-bold uppercase tracking-wider text-muted">Pengaturan Owner</p>
        <h2 class="mb-3 font-display text-3xl font-bold uppercase text-ink">Acuan DP WhatsApp.</h2>
        <p class="mb-6 text-sm leading-relaxed text-muted">
            Website tidak memproses pembayaran dan tidak menerima unggahan bukti transfer. Pengaturan ini hanya menjadi acuan admin
            saat pelanggan menyelesaikan DP atau pelunasan melalui WhatsApp cabang, lalu admin menandai hasilnya pada detail reservasi.
        </p>

        <form method="POST" action="{{ route('admin.payment-settings.update') }}" class="space-y-5 rounded-[5px] border border-line bg-white p-5" data-payment-settings-form data-submit-guard>
            @csrf
            @method('PUT')

            <label class="flex cursor-pointer items-start gap-3 rounded-[5px] border border-line bg-cream p-4">
                <input type="checkbox" name="dp_required" value="1" class="mt-1" data-dp-required @checked($dpRequired)>
                <span>
                    <span class="block text-sm font-bold text-ink">DP wajib sebagai acuan admin</span>
                    <span class="mt-1 block text-[13px] text-muted">Bila aktif, nominal DP dihitung pada catatan pembayaran baru. Bila tidak aktif, pelanggan tetap dapat memilih DP/pelunasan bersama admin di WhatsApp.</span>
                </span>
            </label>

            <div>
                <label for="dp_type" class="mb-1 block text-[13px] font-bold text-ink">Jenis acuan DP</label>
                <select id="dp_type" name="dp_type" data-dp-type class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="percent" @selected($dpType === 'percent')>Persentase dari total</option>
                    <option value="fixed" @selected($dpType === 'fixed')>Nominal tetap</option>
                </select>
                <p class="mt-1 text-[12px] text-muted">Hanya satu jenis acuan yang aktif berlaku sesuai pilihan di atas.</p>
                @error('dp_type')<p class="mt-1 text-[13px] text-red">{{ $message }}</p>@enderror
            </div>

            <div data-dp-field="percent" @class(['hidden' => $dpType !== 'percent'])>
                <label for="dp_percent" class="mb-1 block text-[13px] font-bold text-ink">Persentase DP (%)</label>
                <input
                    id="dp_percent"
                    type="number"
                    name="dp_percent"
                    data-dp-percent
                    value="{{ $dpPercent }}"
                    min="0"
                    max="100"
                    @disabled($dpType !== 'percent')
                    class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink"
                >
                <p class="mt-1 text-[12px] text-muted">Nilai antara 0 hingga 100% dari total pre-order reservasi.</p>
                @error('dp_percent')<p class="mt-1 text-[13px] text-red">{{ $message }}</p>@enderror
            </div>

            <div data-dp-field="fixed" @class(['hidden' => $dpType !== 'fixed'])>
                <label for="dp_fixed_amount" class="mb-1 block text-[13px] font-bold text-ink">Nominal tetap DP (Rp)</label>
                <input
                    id="dp_fixed_amount"
                    type="number"
                    name="dp_fixed_amount"
                    data-dp-fixed
                    value="{{ $dpFixedAmount }}"
                    min="0"
                    @disabled($dpType !== 'fixed')
                    class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink"
                >
                <p class="mt-1 text-[12px] text-muted">Bila total reservasi lebih kecil dari nominal ini, acuan DP otomatis dibatasi maksimal sebesar total reservasi.</p>
                @error('dp_fixed_amount')<p class="mt-1 text-[13px] text-red">{{ $message }}</p>@enderror
            </div>

            <div class="rounded-[5px] border border-line bg-cream p-4" data-dp-preview-box>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-primary">Simulasi Acuan DP Berlaku</p>
                        <p class="mt-1 text-lg font-extrabold text-ink" data-dp-preview-output>
                            Rp{{ number_format($sampleDp, 0, ',', '.') }}
                        </p>
                        <p class="mt-0.5 text-[12px] text-muted" data-dp-preview-detail>
                            @if (! $dpRequired)
                                DP tidak diwajibkan (acuan awal Rp0 untuk total contoh Rp100.000).
                            @elseif ($dpType === 'percent')
                                Berlaku: {{ $dpPercent }}% dari total contoh Rp100.000.
                            @else
                                Berlaku: Nominal tetap Rp{{ number_format($dpFixedAmount, 0, ',', '.') }} untuk total contoh Rp100.000.
                            @endif
                        </p>
                    </div>

                    <div class="sm:w-48">
                        <label for="dp_sample_total" class="mb-1 block text-[12px] font-bold text-ink">Contoh total reservasi (Rp)</label>
                        <input
                            id="dp_sample_total"
                            type="number"
                            value="{{ $sampleTotal }}"
                            min="0"
                            step="5000"
                            data-dp-preview-total
                            class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink"
                        >
                    </div>
                </div>
            </div>

            <button type="submit" data-loading-text="Menyimpan..." class="rounded-[5px] bg-primary px-5 py-2.5 text-sm font-bold text-white hover:brightness-95">Simpan Konfigurasi</button>
        </form>
    </div>
@endsection
