@extends('layouts.admin')

@section('title', 'Log Notifikasi')
@section('page_title', 'Log Notifikasi')

@section('content')
    <div class="w-full">
        <div class="mb-6">
            <p class="max-w-prose text-[13px] leading-relaxed text-muted">
                Riwayat pengiriman WhatsApp (e-tiket &amp; pengingat H-1), Telegram, dan email untuk reservasi, lamaran, dan pengajuan. Untuk pengiriman gagal, gunakan tautan fallback WhatsApp manual atau tombol coba kirim ulang.
            </p>
        </div>

        <form method="GET" action="{{ route('admin.notifications.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-[5px] border border-line bg-white p-4">
            @if ($isOwner)
                <div>
                    <label for="branch_id" class="mb-1 block text-[13px] font-bold text-ink">Cabang</label>
                    <select id="branch_id" name="branch_id" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                        <option value="">Semua cabang</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label for="channel" class="mb-1 block text-[13px] font-bold text-ink">Kanal</label>
                <select id="channel" name="channel" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="">Semua kanal</option>
                    <option value="whatsapp" @selected($channel === 'whatsapp')>WhatsApp</option>
                    <option value="telegram" @selected($channel === 'telegram')>Telegram</option>
                    <option value="email" @selected($channel === 'email')>Email</option>
                </select>
            </div>
            <div>
                <label for="status" class="mb-1 block text-[13px] font-bold text-ink">Status</label>
                <select id="status" name="status" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    <option value="">Semua status</option>
                    @foreach (\App\Enums\NotificationStatus::cases() as $statusCase)
                        <option value="{{ $statusCase->value }}" @selected($status === $statusCase->value)>{{ $statusCase->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-48 flex-1">
                <label for="search" class="mb-1 block text-[13px] font-bold text-ink">Cari kode / tujuan</label>
                <input type="search" id="search" name="search" value="{{ $search }}" placeholder="NABE-, JOB-, PRO-, atau nomor/email" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
            </div>
            <button type="submit" class="inline-flex h-[38px] items-center rounded-[5px] bg-primary px-4 text-[13px] font-bold text-white hover:brightness-95">Tampilkan</button>
            @if ($hasFilter)
                <a href="{{ route('admin.notifications.index') }}" class="inline-flex h-[38px] items-center px-2 text-[13px] font-bold text-primary underline hover:text-primary-dark">Reset</a>
            @endif
        </form>

        @if ($logs->isEmpty())
            <div class="rounded-[5px] border border-dashed border-line bg-white px-6 py-10 text-center">
                <p class="text-[15px] font-bold text-ink">Belum ada log notifikasi yang cocok.</p>
                <p class="mx-auto mt-1 max-w-md text-[13px] leading-relaxed text-muted">
                    Log pengiriman akan tercatat otomatis saat reservasi, lamaran, atau pengajuan baru masuk, serta saat reservasi dikonfirmasi, dijadwal ulang, atau saat pengingat H-1 berjalan.
                </p>
            </div>
        @else
            <div class="relative overflow-x-auto rounded-[5px] border border-line bg-white">
                <table class="admin-records w-full text-left text-[13px]">
                    <caption class="sr-only">Daftar log notifikasi Nabe Coffee</caption>
                    <thead>
                        <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                            <th scope="col" class="hidden px-4 py-3 lg:table-cell">Waktu</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Kode</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Kanal / Jenis</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Tujuan</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Status</th>
                            <th scope="col" class="px-3 py-2.5 lg:px-4 lg:py-3">Aksi &amp; Fallback</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($logs as $log)
                            @php
                                $badgeVariant = match ($log->status) {
                                    \App\Enums\NotificationStatus::Sent => 'sage',
                                    \App\Enums\NotificationStatus::Failed => 'gagal',
                                    default => 'gold',
                                };
                            @endphp
                            <tr class="border-b border-line/60 last:border-b-0 hover:bg-cream">
                                <td class="hidden whitespace-nowrap px-4 py-3 text-muted lg:table-cell">
                                    {{ $log->created_at?->translatedFormat('d M Y H:i') ?? '-' }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 lg:px-4 lg:py-3">
                                    @if ($log->reservation)
                                        <a href="{{ route('admin.reservations.show', $log->reservation) }}" class="font-bold text-primary underline hover:text-primary-dark">
                                            {{ $log->reservation->reservation_code }}
                                        </a>
                                        <span class="block text-[11px] text-muted">{{ $log->reservation->branch?->name ?? '-' }}</span>
                                    @elseif ($log->subject)
                                        <a href="{{ $log->subject->adminUrl() }}" class="font-bold text-primary underline hover:text-primary-dark">
                                            {{ $log->subject->code }}
                                        </a>
                                        <span class="block text-[11px] text-muted">{{ $log->subject instanceof \App\Models\JobApplication ? $log->subject->opening?->placeName() : ($log->subject->branch?->name ?? 'Semua cabang') }}</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                    <span class="mt-0.5 block text-[11px] text-muted lg:hidden">{{ $log->created_at?->translatedFormat('d M Y H:i') ?? '-' }}</span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 lg:px-4 lg:py-3">
                                    <span class="font-bold uppercase text-ink">{{ $log->channel }}</span>
                                    <span class="block text-[11px] text-muted">{{ $log->kind }} · percobaan {{ $log->attempts }}×</span>
                                </td>
                                <td class="px-3 py-2.5 text-muted lg:px-4 lg:py-3">{{ $log->recipient !== '' ? $log->recipient : '—' }}</td>
                                <td class="px-3 py-2.5 lg:px-4 lg:py-3">
                                    <x-badge :variant="$badgeVariant">{{ $log->status->label() }}</x-badge>
                                    @if ($log->last_error)
                                        <p class="mt-1 max-w-xs text-[11px] text-red">{{ $log->last_error }}</p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 lg:px-4">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        @if ($log->fallback_url)
                                            <a href="{{ $log->fallback_url }}" target="_blank" rel="noopener noreferrer"
                                               class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center rounded-[5px] border border-primary bg-white px-2.5 text-[12px] font-bold text-primary hover:bg-primary hover:text-white">
                                                Kirim manual WA &nearr;
                                            </a>
                                        @endif
                                        @if ($log->isFailed() && ($log->subject || ($log->reservation && $log->reservation->status !== \App\Enums\ReservationStatus::Canceled)))
                                            <form method="POST" action="{{ route('admin.notifications.retry', $log) }}" class="inline" data-submit-guard>
                                                @csrf
                                                <button type="submit" data-loading-text="Menjadwalkan..." class="inline-flex min-h-10 md:min-h-0 md:h-8 items-center rounded-[5px] bg-primary px-2.5 text-[12px] font-bold text-white hover:brightness-95">
                                                    Coba kirim ulang
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $logs->links() }}</div>
        @endif
    </div>
@endsection
