@extends('layouts.admin')

@section('title', 'Konfigurasi Pembayaran')
@section('page_title', 'Konfigurasi Pembayaran')

@section('content')
    <div class="max-w-3xl">
        <p class="mb-2 text-[11px] font-bold uppercase tracking-wider text-muted">Pengaturan Owner</p>
        <h2 class="mb-3 font-display text-3xl font-bold uppercase text-ink">Acuan DP WhatsApp.</h2>
        <p class="mb-6 text-sm leading-relaxed text-muted">
            Website tidak memproses pembayaran dan tidak menerima unggahan bukti transfer. Pengaturan ini hanya menjadi acuan admin
            saat pelanggan menyelesaikan DP atau pelunasan melalui WhatsApp cabang, lalu admin menandai hasilnya pada detail reservasi.
        </p>

        <form method="POST" action="{{ route('admin.payment-settings.update') }}" class="space-y-5 rounded-[5px] border border-line bg-white p-5">
            @csrf
            @method('PUT')

            <label class="flex items-start gap-3 rounded-[5px] border border-line bg-cream p-4">
                <input type="checkbox" name="dp_required" value="1" class="mt-1" @checked(old('dp_required', $settings['dp_required']))>
                <span>
                    <span class="block text-sm font-bold text-ink">DP wajib sebagai acuan admin</span>
                    <span class="mt-1 block text-[13px] text-muted">Bila aktif, nominal DP dihitung pada catatan pembayaran baru. Bila tidak aktif, pelanggan tetap dapat memilih DP/pelunasan bersama admin di WhatsApp.</span>
                </span>
            </label>

            <div>
                <label for="dp_type" class="mb-1 block text-[13px] font-bold text-ink">Jenis acuan DP</label>
                <select id="dp_type" name="dp_type" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="percent" @selected(old('dp_type', $settings['dp_type']) === 'percent')>Persentase dari total</option>
                    <option value="fixed" @selected(old('dp_type', $settings['dp_type']) === 'fixed')>Nominal tetap</option>
                </select>
                @error('dp_type')<p class="mt-1 text-[13px] text-red">{{ $message }}</p>@enderror
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="dp_percent" class="mb-1 block text-[13px] font-bold text-ink">Persentase DP (%)</label>
                    <input id="dp_percent" type="number" name="dp_percent" value="{{ old('dp_percent', $settings['dp_percent']) }}" min="0" max="100" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    @error('dp_percent')<p class="mt-1 text-[13px] text-red">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="dp_fixed_amount" class="mb-1 block text-[13px] font-bold text-ink">Nominal tetap DP (Rp)</label>
                    <input id="dp_fixed_amount" type="number" name="dp_fixed_amount" value="{{ old('dp_fixed_amount', $settings['dp_fixed_amount']) }}" min="0" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    @error('dp_fixed_amount')<p class="mt-1 text-[13px] text-red">{{ $message }}</p>@enderror
                </div>
            </div>

            <button type="submit" class="rounded-[5px] bg-primary px-5 py-2.5 text-sm font-bold text-white hover:brightness-95">Simpan Konfigurasi</button>
        </form>
    </div>
@endsection
