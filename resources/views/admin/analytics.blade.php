@extends('layouts.admin')

@section('title', 'Dashboard Analitik & Heatmap')
@section('page_title', 'Analitik Pusat')

@section('content')
    <div class="space-y-6">
        {{-- Header + filter khusus Owner --}}
        <div class="rounded-[5px] border border-line bg-white p-5">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-muted">Pemantauan Performa Cabang</p>
                    <h2 class="mt-1 font-display text-3xl font-extrabold uppercase tracking-tight text-ink">
                        Dashboard Analitik — {{ $branchName }}
                    </h2>
                    <p class="mt-1 text-sm text-muted">
                        Ringkasan reservasi aktif, tingkat kepadatan jam sibuk, proyeksi menu teratas, dan prioritas konfirmasi H-1.
                    </p>
                </div>

                <form method="GET" action="{{ route('admin.analytics') }}" class="flex flex-wrap items-end gap-3">
                    <input type="hidden" name="period" value="{{ $periodDays }}">

                    <div>
                        <label for="branch_id" class="mb-1 block text-[12px] font-bold text-ink">Cabang</label>
                        <select id="branch_id" name="branch_id" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink focus:border-primary">
                            <option value="">Semua cabang (Pusat)</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected($branchId === $branch->id)>
                                    {{ $branch->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="date" class="mb-1 block text-[12px] font-bold text-ink">Tanggal Heatmap</label>
                        <input
                            type="date"
                            id="date"
                            name="date"
                            value="{{ $heatmapDate }}"
                            class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink focus:border-primary"
                        >
                    </div>

                    <button type="submit" class="inline-flex h-[38px] items-center rounded-[5px] bg-primary px-4 text-[13px] font-bold text-white transition hover:bg-primary-dark">
                        Terapkan Filter
                    </button>
                </form>
            </div>
        </div>

        {{-- 4 KPI Ringkasan --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card
                label="Reservasi Hari Ini"
                :value="$summary['daily']"
                :detail="$summary['total_guests_today'] . ' tamu terjadwal hari ini'"
            />
            <x-stat-card
                label="7 Hari Terakhir"
                :value="$summary['weekly']"
                detail="Status pending, terkonfirmasi, ubah jadwal, & selesai"
            />
            <x-stat-card
                label="30 Hari Terakhir"
                :value="$summary['monthly']"
                :detail="$branchName"
            />
            <x-stat-card
                label="Risiko Tinggi No-Show"
                :value="$noShow['available'] ? $summary['high_risk'] : '—'"
                :detail="$noShow['available'] ? 'Prioritas konfirmasi ulang H-1' : 'Layanan skor AI belum aktif'"
            />
        </div>

        {{-- Tren Reservasi + Ranking 5 Menu Teratas --}}
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            {{-- Grafik Tren Reservasi (Blade + Tailwind, tanpa library JS eksternal) --}}
            <section class="rounded-[5px] border border-line bg-white p-5 xl:col-span-2">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-display text-xl font-bold uppercase tracking-tight text-ink">
                            Tren Reservasi {{ $trend['days'] }} Hari Terakhir
                        </h2>
                        <p class="text-xs text-muted">
                            Total {{ $trend['total'] }} reservasi aktif dalam {{ $trend['days'] }} hari terakhir ({{ $branchName }}).
                        </p>
                    </div>

                    <div class="inline-flex rounded-[5px] border border-line bg-soft p-1" role="group" aria-label="Pilih rentang tren reservasi">
                        <a
                            href="{{ route('admin.analytics', array_filter(['branch_id' => $branchId, 'date' => $heatmapDate, 'period' => 7], fn ($v) => $v !== null)) }}"
                            @if ($periodDays === 7) aria-current="true" @endif
                            class="rounded-[4px] px-3 py-1 text-xs font-bold transition {{ $periodDays === 7 ? 'bg-primary text-white' : 'text-ink hover:bg-white' }}"
                        >
                            7 Hari
                        </a>
                        <a
                            href="{{ route('admin.analytics', array_filter(['branch_id' => $branchId, 'date' => $heatmapDate, 'period' => 30], fn ($v) => $v !== null)) }}"
                            @if ($periodDays === 30) aria-current="true" @endif
                            class="rounded-[4px] px-3 py-1 text-xs font-bold transition {{ $periodDays === 30 ? 'bg-primary text-white' : 'text-ink hover:bg-white' }}"
                        >
                            30 Hari
                        </a>
                    </div>
                </div>

                @if ($trend['total'] === 0)
                    <div class="flex h-44 flex-col items-center justify-center rounded-[5px] border border-dashed border-line bg-cream px-4 text-center">
                        <svg class="mb-2 h-6 w-6 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 17l6-6 4 4 8-8" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21H3" />
                        </svg>
                        <p class="text-sm font-bold text-ink">Data tidak ditemukan</p>
                        <p class="mt-0.5 text-xs text-muted">Belum ada reservasi pada rentang {{ $trend['days'] }} hari terakhir.</p>
                    </div>
                @else
                    <div class="overflow-x-auto pb-1">
                        <div class="flex h-48 min-w-[480px] items-end gap-1.5 rounded-[5px] border border-line bg-cream p-4">
                            @foreach ($trend['points'] as $point)
                                <div class="flex h-full flex-1 flex-col items-center justify-end gap-1" title="{{ $point['date'] }}: {{ $point['count'] }} reservasi">
                                    <span class="text-[10px] font-bold text-ink">
                                        {{ $point['count'] > 0 ? $point['count'] : '' }}
                                    </span>
                                    <div class="flex w-full flex-1 items-end">
                                        <div
                                            class="w-full rounded-t-[3px] {{ $point['count'] > 0 ? 'bg-primary' : 'bg-line/70' }}"
                                            style="height: {{ max(4, $point['height_pct']) }}%;"
                                        ></div>
                                    </div>
                                    <span class="whitespace-nowrap text-[10px] text-muted {{ $periodDays === 30 && $loop->index % 3 !== 0 && ! $loop->last ? 'hidden sm:inline' : '' }}">
                                        {{ $point['label'] }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </section>

            {{-- Ranking 5 Menu Teratas & Saran Stok (6.3 MenuForecastService) --}}
            <section class="rounded-[5px] border border-line bg-white p-5">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="font-display text-xl font-bold uppercase tracking-tight text-ink">
                            Top 5 Menu &amp; Saran Stok
                        </h2>
                        <p class="text-xs text-muted">
                            @if ($menuForecast['branch_name'])
                                Proyeksi {{ $menuForecast['horizon_days'] }} hari — {{ $menuForecast['branch_name'] }}
                            @else
                                Proyeksi kebutuhan stok menu
                            @endif
                        </p>
                    </div>
                    @if ($menuForecast['service_unavailable'] ?? false)
                        <x-badge variant="grey">Layanan AI Offline</x-badge>
                    @elseif ($menuForecast['cold_start'])
                        <x-badge variant="gold">Cold Start · Histori Terbatas</x-badge>
                    @else
                        <x-badge variant="sage">AI Forecast</x-badge>
                    @endif
                </div>

                @if (empty($menuForecast['items']))
                    <div class="flex h-44 flex-col items-center justify-center rounded-[5px] border border-dashed border-line bg-cream px-4 text-center">
                        <p class="text-sm font-bold text-ink">Data tidak ditemukan</p>
                        <p class="mt-0.5 text-xs text-muted">Belum ada menu tersedia untuk proyeksi cabang ini.</p>
                    </div>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($menuForecast['items'] as $item)
                            <li class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                                <div class="flex min-w-0 items-center gap-3">
                                    <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-[4px] bg-soft text-xs font-bold text-primary-dark">
                                        {{ $item['rank'] }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-bold text-ink">{{ $item['name'] }}</p>
                                        <p class="text-[11px] text-muted">
                                            {{ $item['category'] }}
                                            @if ($item['is_best_seller'])
                                                · Terlaris
                                            @endif
                                        </p>
                                    </div>
                                </div>
                                <div class="shrink-0 text-right">
                                    @if ($item['suggested_stock'] !== null)
                                        <p class="text-xs font-bold text-primary-dark">Stok {{ $item['suggested_stock'] }}</p>
                                    @else
                                        <p class="text-xs font-bold text-muted">—</p>
                                    @endif

                                    @if ($item['forecast_next_period'] !== null)
                                        <p class="text-[11px] text-muted">Est. {{ number_format($item['forecast_next_period'], 1) }} porsi</p>
                                    @else
                                        <p class="text-[11px] text-muted">Belum tersedia</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        {{-- Heatmap Jam Sibuk per Cabang (QuotaService 4.1) --}}
        <section class="rounded-[5px] border border-line bg-white p-5">
            <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="font-display text-xl font-bold uppercase tracking-tight text-ink">
                        Heatmap Jam Sibuk ({{ \Carbon\Carbon::parse($heatmap['date'])->translatedFormat('d M Y') }})
                    </h2>
                    <p class="text-xs text-muted">
                        Okupansi dihitung dari tamu aktif + estimasi walk-in terhadap kuota maksimal slot. Klik sel untuk membuka daftar reservasi cabang.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-[11px] font-bold">
                    <span class="inline-flex items-center gap-1.5 rounded-[4px] bg-sage px-2.5 py-1 text-sage-ink">
                        Sepi (&le;40%)
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-[4px] bg-gold px-2.5 py-1 text-gold-ink">
                        Sedang (41–70%)
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-[4px] bg-blush px-2.5 py-1 text-blush-ink">
                        Ramai (&gt;70%)
                    </span>
                </div>
            </div>

            @if (! $heatmap['has_data'])
                <div class="flex flex-col items-center justify-center rounded-[5px] border border-dashed border-line bg-cream px-4 py-10 text-center">
                    <p class="text-sm font-bold text-ink">Data tidak ditemukan</p>
                    <p class="mt-0.5 text-xs text-muted">Belum ada slot kapasitas pada tanggal yang dipilih.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr class="border-b border-line bg-cream">
                                <th class="min-w-[140px] px-3 py-2.5 text-xs font-bold uppercase tracking-wider text-muted">Cabang</th>
                                @foreach ($heatmap['slots'] as $slotTime)
                                    <th class="min-w-[115px] px-3 py-2.5 text-center text-xs font-bold uppercase tracking-wider text-muted">{{ $slotTime }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($heatmap['rows'] as $row)
                                <tr>
                                    <td class="px-3 py-3 font-bold text-ink">
                                        {{ $row['branch']->name }}
                                    </td>
                                    @foreach ($heatmap['slots'] as $slotTime)
                                        @php($cell = $row['cells'][$slotTime] ?? null)
                                        <td class="px-2 py-2 text-center">
                                            @if ($cell === null)
                                                <span class="inline-block rounded-[4px] bg-grey px-3 py-2 text-xs text-grey-ink">—</span>
                                            @else
                                                <a
                                                    href="{{ $cell['drilldown_url'] }}"
                                                    class="block rounded-[5px] border px-3 py-2 transition hover:brightness-95 {{ $cell['cell_class'] }}"
                                                    title="Tamu: {{ $cell['booked_guests'] }}, Walk-in: {{ $cell['estimated_walk_in'] }}, Sisa kuota: {{ $cell['remaining_quota'] }}"
                                                >
                                                    <span class="block text-sm font-extrabold leading-tight">{{ $cell['occupancy_pct'] }}%</span>
                                                    <span class="mt-0.5 block text-[10px] font-bold uppercase tracking-wider">
                                                        {{ $cell['label'] }} · Sisa {{ $cell['remaining_quota'] }}/{{ $cell['max_quota'] }}
                                                    </span>
                                                </a>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Daftar Risiko Tinggi No-Show + Ringkasan Per Cabang --}}
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
            {{-- Daftar Reservasi Risiko Tinggi No-Show --}}
            <section class="rounded-[5px] border border-line bg-white p-5">
                <div class="mb-4 flex items-center justify-between gap-2">
                    <div>
                        <h2 class="font-display text-xl font-bold uppercase tracking-tight text-ink">
                            Risiko Tinggi No-Show (Prioritas H-1)
                        </h2>
                        <p class="text-xs text-muted">
                            Reservasi mendatang yang perlu konfirmasi ulang agar kursi tidak terbuang.
                        </p>
                    </div>
                    <x-badge variant="blush" class="shrink-0 whitespace-nowrap">Konfirmasi H-1</x-badge>
                </div>

                @if ($noShow['scanned_count'] > 0)
                    <div class="mb-4 flex flex-wrap items-center gap-2 text-xs text-muted">
                        @if ($noShow['model'] === 'logistic_regression')
                            <x-badge variant="sky">Logistic Regression · {{ $noShow['trained_rows'] }} data latih</x-badge>
                        @elseif ($noShow['model'] === 'prior')
                            <x-badge variant="gold">Heuristik Prior</x-badge>
                        @endif
                        <span>Sampel {{ $noShow['scanned_count'] }} reservasi</span>
                        @if ($noShow['available'])
                            <span>· {{ $noShow['total_high_risk'] }} berisiko tinggi</span>
                        @endif
                    </div>
                @endif

                @if (empty($noShow['items']))
                    <div class="flex flex-col items-center justify-center rounded-[5px] border border-dashed border-line bg-cream px-4 py-10 text-center">
                        <p class="text-sm font-bold text-ink">Data tidak ditemukan</p>
                        <p class="mt-0.5 text-xs text-muted">
                            {{ $noShow['available'] ? 'Tidak ada reservasi berisiko tinggi no-show saat ini.' : 'Layanan skor risiko AI belum aktif saat ini.' }}
                        </p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-left text-[13px]">
                            <thead>
                                <tr class="border-b border-line bg-cream">
                                    <th class="px-2.5 py-2 text-[11px] font-bold uppercase text-muted">Pelanggan</th>
                                    <th class="px-2.5 py-2 text-[11px] font-bold uppercase text-muted">Cabang &amp; Jadwal</th>
                                    <th class="whitespace-nowrap px-2.5 py-2 text-[11px] font-bold uppercase text-muted">Skor</th>
                                    <th class="whitespace-nowrap px-2.5 py-2 text-right text-[11px] font-bold uppercase text-muted">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($noShow['items'] as $item)
                                    <tr>
                                        <td class="px-2.5 py-2.5">
                                            <p class="font-bold text-ink">{{ $item['customer_name'] }}</p>
                                            <p class="text-[11px] text-muted">{{ $item['reservation_code'] }}</p>
                                            <p class="text-[11px] text-muted">{{ $item['customer_phone'] }}</p>
                                        </td>
                                        <td class="px-2.5 py-2.5">
                                            <p class="font-semibold text-ink">{{ $item['branch_name'] }}</p>
                                            <p class="text-[11px] text-muted">{{ $item['reservation_date'] }} · {{ $item['slot_time'] }} ({{ $item['guest_count'] }} tamu)</p>
                                        </td>
                                        <td class="whitespace-nowrap px-2.5 py-2.5">
                                            <x-badge variant="blush" class="whitespace-nowrap">{{ $item['score_pct'] }}% · {{ $item['risk_label'] }}</x-badge>
                                        </td>
                                        <td class="whitespace-nowrap px-2.5 py-2.5 text-right">
                                            <a href="{{ $item['show_url'] }}" class="inline-flex h-8 items-center rounded-[5px] border border-line bg-white px-2.5 text-[12px] font-bold text-primary hover:border-primary hover:bg-sky/30">
                                                Lihat Detail
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- Ringkasan Statistik Per Cabang --}}
            <section class="rounded-[5px] border border-line bg-white p-5">
                <div class="mb-4">
                    <h2 class="font-display text-xl font-bold uppercase tracking-tight text-ink">
                        Ringkasan Reservasi Per Cabang
                    </h2>
                    <p class="text-xs text-muted">
                        Perbandingan volume reservasi aktif harian, mingguan, dan bulanan.
                    </p>
                </div>

                @if (empty($branchSummaries))
                    <div class="flex flex-col items-center justify-center rounded-[5px] border border-dashed border-line bg-cream px-4 py-10 text-center">
                        <p class="text-sm font-bold text-ink">Data tidak ditemukan</p>
                        <p class="mt-0.5 text-xs text-muted">Belum ada data cabang terdaftar.</p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-left text-sm">
                            <thead>
                                <tr class="border-b border-line bg-cream">
                                    <th class="whitespace-nowrap px-3 py-2 text-xs font-bold uppercase text-muted">Cabang</th>
                                    <th class="whitespace-nowrap px-3 py-2 text-right text-xs font-bold uppercase text-muted">Hari Ini</th>
                                    <th class="whitespace-nowrap px-3 py-2 text-right text-xs font-bold uppercase text-muted">7 Hari</th>
                                    <th class="whitespace-nowrap px-3 py-2 text-right text-xs font-bold uppercase text-muted">30 Hari</th>
                                    <th class="whitespace-nowrap px-3 py-2 text-right text-xs font-bold uppercase text-muted">Tamu</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($branchSummaries as $row)
                                    <tr>
                                        <td class="whitespace-nowrap px-3 py-2.5 font-bold text-ink">{{ $row['branch']->name }}</td>
                                        <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold tabular-nums text-ink">{{ $row['daily'] }}</td>
                                        <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-ink">{{ $row['weekly'] }}</td>
                                        <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-ink">{{ $row['monthly'] }}</td>
                                        <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-muted">{{ $row['guests_today'] }} org</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
@endsection
