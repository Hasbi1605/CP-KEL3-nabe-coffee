@extends('layouts.admin')

@section('title', 'Bot WhatsApp')
@section('page_title', 'Bot WhatsApp')

@section('content')
    @php
        $state = $status['state'];
        $waiting = in_array($state, ['connecting', 'disconnected', 'awaiting_qr'], true);
        $showQr = $autoShowQr && $waiting;
        $groupJids = array_column($groups, 'jid');
        $groupName = $saved['admin_group_name'] ?? $webGroupJid;
        // Grup yang baru dikenal bot ikut terpilih, supaya menyimpan tidak melepasnya.
        $selectedJid = $webGroupJid !== '' ? $webGroupJid : $nodeGroupJid;
        $notMember = $groupsLoaded && $selectedJid !== '' && ! in_array($selectedJid, $groupJids, true);
    @endphp

    <div class="w-full max-w-3xl space-y-5">
        @include('admin.partials.step-up-notice')
        <section
            class="rounded-[5px] border border-line bg-white p-5"
            aria-labelledby="wa-connection"
            data-wa-bot-panel
            data-poll-url="{{ route('admin.whatsapp-bot.poll') }}"
            data-state="{{ $state }}"
            data-show-qr="{{ $showQr ? '1' : '0' }}"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="wa-connection" class="text-lg font-bold text-ink">{{ $status['phone'] ?: 'Koneksi' }}</h2>
                <span data-wa-badge class="rounded-[4px] px-2.5 py-1 text-[12px] font-bold {{ $stateMeta['badge'] }}">{{ $stateMeta['label'] }}</span>
            </div>

            <p data-wa-message role="status" @class(['mt-2 text-sm text-muted', 'hidden' => blank($message)])>{{ $message }}</p>

            @if ($status['connected'] && ! $sendingEnabled)
                <p class="mt-2 text-sm text-blush-ink">Pengiriman pesan masih dimatikan di server.</p>
            @endif

            @if ($waiting)
                <div data-wa-qr @class(['mt-4', 'hidden' => ! $showQr])>
                    <div data-wa-qr-image role="img" aria-label="Kode QR WhatsApp" class="grid h-[264px] w-[264px] place-items-center rounded-[5px] border border-line bg-white text-sm text-muted">Memuat QR…</div>
                    <p class="mt-3 text-sm text-ink">Di HP bot: Perangkat tertaut, lalu Tautkan perangkat.</p>
                    <button type="button" data-wa-qr-close class="act mt-3">Tutup QR</button>
                </div>
            @endif

            <div data-wa-actions @class(['mt-4 flex flex-wrap gap-2', 'hidden' => $showQr])>
                @if ($waiting)
                    <button type="button" data-wa-qr-open data-wa-when="awaiting_qr" @class(['act act-main', 'hidden' => $state !== 'awaiting_qr'])>Tampilkan QR</button>
                @endif

                @if ($status['connected'])
                    <form method="POST" action="{{ route('admin.whatsapp-bot.test-send') }}" data-submit-guard>
                        @csrf
                        <button type="submit" class="act" data-loading-text="Mengirim…" @disabled($webGroupJid === '' || ! $sendingEnabled)>Kirim pesan tes</button>
                    </form>
                @endif

                @if ($waiting || $state === 'conflict')
                    <form method="POST" action="{{ route('admin.whatsapp-bot.reconnect') }}" data-submit-guard data-wa-when="connecting disconnected" @class(['hidden' => $state === 'awaiting_qr'])>
                        @csrf
                        <button type="submit" class="act act-main" data-loading-text="Menyambungkan…">Sambungkan ulang</button>
                    </form>
                @endif

                @if ($state === 'logged_out')
                    <form method="POST" action="{{ route('admin.whatsapp-bot.reset-session') }}" data-submit-guard>
                        @csrf
                        <button type="submit" class="act act-main" data-loading-text="Menyiapkan QR…">Hubungkan nomor</button>
                    </form>
                @elseif ($status['connected'] || $waiting || $state === 'conflict')
                    <form
                        method="POST"
                        action="{{ route('admin.whatsapp-bot.reset-session') }}"
                        data-submit-guard
                        data-confirm="Putuskan {{ $status['phone'] ?: 'nomor bot yang sekarang' }}? Bot berhenti sampai nomor baru memindai QR."
                        data-confirm-label="Putuskan"
                        data-danger
                        data-wa-when="connecting disconnected"
                        @class(['hidden' => $state === 'awaiting_qr'])
                    >
                        @csrf
                        <button type="submit" class="act act-danger" data-loading-text="Memutuskan…">Ganti nomor</button>
                    </form>
                @endif

                @if (in_array($state, ['unreachable', 'disabled'], true))
                    <a href="{{ route('admin.whatsapp-bot.index') }}" class="act">Cek lagi</a>
                @endif
            </div>
        </section>

        <section class="rounded-[5px] border border-line bg-white p-5" aria-labelledby="wa-group">
            <h2 id="wa-group" class="text-lg font-bold text-ink">Grup admin</h2>

            @if ($groupMismatch && ! $groupsLoaded)
                <form method="POST" action="{{ route('admin.whatsapp-bot.group.update') }}" class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-[5px] border border-gold bg-cream px-4 py-3" data-submit-guard>
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="admin_group_jid" value="{{ $webGroupJid !== '' ? $webGroupJid : $nodeGroupJid }}">
                    @if ($webGroupJid !== '')
                        <p class="min-w-0 break-words text-sm text-ink">Bot belum memakai {{ $groupName }}.</p>
                        <button type="submit" class="act" data-loading-text="Memperbarui…">Perbarui bot</button>
                    @else
                        <p class="min-w-0 break-words text-sm text-ink">Bot memakai {{ $nodeGroupJid }}, tetapi belum tersimpan di sini.</p>
                        <button type="submit" class="act" data-loading-text="Menyimpan…">Pakai grup ini</button>
                    @endif
                </form>
            @endif

            @if ($groupsLoaded && ($groups !== [] || $selectedJid !== ''))
                <form method="POST" action="{{ route('admin.whatsapp-bot.group.update') }}" class="mt-3 flex flex-wrap items-center gap-3" data-submit-guard data-wa-group-form data-confirm="Simpan grup admin?" data-confirm-label="Simpan">
                    @csrf
                    @method('PUT')
                    <select name="admin_group_jid" aria-labelledby="wa-group" @required($selectedJid === '') @error('admin_group_jid') aria-invalid="true" aria-describedby="wa-group-error" @enderror class="w-full min-w-0 rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink sm:w-auto sm:flex-1">
                        <option value="">{{ $selectedJid === '' ? 'Pilih grup' : 'Tanpa grup' }}</option>
                        @if ($notMember)
                            <option value="{{ $selectedJid }}" selected>{{ $webGroupJid !== '' ? $groupName : $selectedJid }}</option>
                        @endif
                        @foreach ($groups as $group)
                            <option value="{{ $group['jid'] }}" @selected($selectedJid === $group['jid'])>{{ $group['subject'] }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="act act-main" data-loading-text="Menyimpan…">Simpan</button>
                </form>
                @include('admin.partials.field-error', ['errorKey' => 'admin_group_jid', 'errorId' => 'wa-group-error'])
                @if ($notMember)
                    <p class="mt-2 text-sm text-blush-ink">Nomor bot belum ada di grup ini.</p>
                @elseif ($groupMismatch)
                    <p class="mt-2 text-sm text-blush-ink">{{ $webGroupJid !== '' ? 'Bot belum memakai grup ini. Simpan lagi.' : 'Grup ini belum disimpan.' }}</p>
                @endif
            @elseif ($groupsLoaded)
                <p class="mt-2 text-sm text-muted">Masukkan nomor bot ke grup admin, lalu <a href="{{ route('admin.whatsapp-bot.index') }}" class="font-bold text-primary underline">muat ulang</a>.</p>
            @else
                <p class="mt-2 break-words text-sm text-ink">{{ $webGroupJid !== '' ? $groupName : 'Belum dipilih' }}</p>
                @if ($status['connected'])
                    <p class="mt-1 text-sm text-blush-ink">Daftar grup gagal dimuat. <a href="{{ route('admin.whatsapp-bot.index') }}" class="font-bold underline">Coba lagi</a></p>
                @endif
            @endif
        </section>

        @if ($saved['audit_logs'] !== [])
            <details class="rounded-[5px] border border-line bg-white px-5">
                <summary class="cursor-pointer py-3.5 text-sm font-bold text-ink">Riwayat</summary>
                <ul class="divide-y divide-line border-t border-line text-sm">
                    @foreach (array_slice($saved['audit_logs'], 0, 8) as $entry)
                        <li class="py-3">
                            <p class="break-words text-ink">{{ $entry['detail'] }}</p>
                            <p class="text-[13px] text-muted">{{ $entry['actor_name'] }}, {{ $entry['at'] }}</p>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
@endsection
