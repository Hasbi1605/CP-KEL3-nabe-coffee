@extends('layouts.admin')

@section('title', 'Detail Reservasi')
@section('page_title', 'Detail Reservasi')

@section('content')
    <a href="{{ route('admin.reservations.index', ['date' => $reservation->reservation_date->format('Y-m-d')]) }}" class="mb-4 inline-block font-bold text-primary hover:underline">&larr; Kembali ke daftar</a>

    <div class="resv-detail">
    <div class="rounded-[5px] border border-line bg-white p-5">
        <div class="mb-5 flex flex-wrap items-start justify-between gap-3 border-b border-line pb-5">
            <div>
                <h2 class="text-4xl leading-none">{{ $reservation->contactName() }}</h2>
                <p class="mt-2 flex flex-wrap items-center gap-2 text-[15px] text-muted">
                    {{ $reservation->reservation_code }}
                    <x-badge :variant="$reservation->status->value">{{ $reservation->statusLabel() }}</x-badge>
                </p>
            </div>
            @if ($customerWhatsappUrl !== '')
                <a href="{{ $customerWhatsappUrl }}" target="_blank" rel="noopener noreferrer" class="act">Chat WhatsApp &nearr;</a>
            @endif
        </div>
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <dt class="text-[13px] font-bold text-muted">Nomor HP</dt>
                <dd>{{ $reservation->customer->phone }}</dd>
            </div>
            @if ($reservation->contactEmail())
                <div>
                    <dt class="text-[13px] font-bold text-muted">Email</dt>
                    <dd>{{ $reservation->contactEmail() }}</dd>
                </div>
            @endif
            <div>
                <dt class="text-[13px] font-bold text-muted">Cabang</dt>
                <dd>
                    {{ $reservation->branch->name }}
                    @if ($slotFlag)
                        <x-badge variant="gagal">{{ $slotFlag }}</x-badge>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-[13px] font-bold text-muted">Tanggal</dt>
                <dd>{{ $reservation->reservation_date->translatedFormat('l, d F Y') }}</dd>
            </div>
            <div>
                <dt class="text-[13px] font-bold text-muted">Jam</dt>
                <dd>{{ $reservation->capacitySlot ? substr($reservation->capacitySlot->start_time, 0, 5).'–'.substr($reservation->capacitySlot->end_time, 0, 5) : '-' }}</dd>
            </div>
            <div>
                <dt class="text-[13px] font-bold text-muted">Jumlah tamu</dt>
                <dd>
                    {{ $reservation->guest_count }} orang
                    @if ($reservation->is_large_group)
                        <x-badge variant="priority">Prioritas tinggi</x-badge>
                    @endif
                </dd>
            </div>
            @if (! empty($reservation->event_purpose))
                <div>
                    <dt class="text-[13px] font-bold text-muted">Keperluan / Acara</dt>
                    <dd>{{ $reservation->event_purpose }}</dd>
                </div>
            @endif
            @if (! empty($reservation->facilities))
                <div>
                    <dt class="text-[13px] font-bold text-muted">Kebutuhan Fasilitas</dt>
                    <dd>{{ is_array($reservation->facilities) ? implode(', ', $reservation->facilities) : $reservation->facilities }}</dd>
                </div>
            @endif
            @if ($reservation->notes)
                <div>
                    <dt class="text-[13px] font-bold text-muted">Catatan</dt>
                    <dd>{{ $reservation->notes }}</dd>
                </div>
            @endif
            @if ($reservation->inquiry)
                <div>
                    <dt class="text-[13px] font-bold text-muted">Dari proposal</dt>
                    <dd>@can('view', $reservation->inquiry)<a href="{{ $reservation->inquiry->adminUrl() }}" class="font-bold text-primary underline">{{ $reservation->inquiry->code }}</a>@else{{ $reservation->inquiry->code }}@endcan</dd>
                </div>
            @endif
            @if ($reservation->cancel_reason)
                <div>
                    <dt class="text-[13px] font-bold text-muted">Alasan pembatalan</dt>
                    <dd class="wrap-anywhere">{{ $reservation->cancel_reason }}</dd>
                </div>
            @endif
        </dl>
    </div>

    <div class="resv-manage rounded-[5px] border border-line bg-white p-5">
        <h2 class="mb-3 text-xl font-bold">Kelola status</h2>

        <div class="big-actions">@include('admin.reservations._actions')</div>

        @if ($reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Rescheduled))
            <details class="mt-4 border-t border-line pt-4" @if ($errors->hasAny(['reservation_date', 'reservation_time'])) open @endif>
            <summary>Ubah jadwal</summary>
            <form method="POST" action="{{ route('admin.reservations.reschedule', $reservation) }}" class="mt-3 space-y-3" data-submit-guard>
                @csrf
                @if (($upcomingSlots ?? collect())->isNotEmpty())
                    <div>
                        <label for="reschedule-slot-preset" class="mb-1 block text-[13px] font-bold text-ink">Slot yang masih muat {{ $reservation->guest_count }} orang</label>
                        <select id="reschedule-slot-preset" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                            <option value="">Pilih slot</option>
                            @foreach ($upcomingSlots as $slotOption)
                                @php
                                    $slotDate = $slotOption->date->format('Y-m-d');
                                    $slotTime = substr((string) $slotOption->start_time, 0, 5);
                                    $remaining = (int) ($slotAvailability[$slotOption->id]['remaining_quota'] ?? 0);
                                @endphp
                                <option value="{{ $slotDate }}|{{ $slotTime }}">
                                    {{ $slotOption->date->translatedFormat('d M Y') }} · {{ $slotTime }}–{{ substr((string) $slotOption->end_time, 0, 5) }} WIB (sisa {{ $remaining }} tamu)
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <label for="reservation_date" class="mb-1 block text-[13px] font-bold text-ink">Tanggal baru</label>
                        <input type="date" id="reservation_date" name="reservation_date" value="{{ old('reservation_date', $reservation->reservation_date->format('Y-m-d')) }}" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    </div>
                    <div>
                        <label for="reservation_time" class="mb-1 block text-[13px] font-bold text-ink">Jam baru</label>
                        <input type="time" id="reservation_time" name="reservation_time" value="{{ old('reservation_time', $reservation->capacitySlot ? substr($reservation->capacitySlot->start_time, 0, 5) : '') }}" class="rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    </div>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded-[5px] border border-primary bg-transparent px-4 py-2 text-[13px] font-bold text-primary hover:bg-primary/5">Jadwal Ulang</button>
                </div>
            </form>
            <script>
                document.getElementById('reschedule-slot-preset')?.addEventListener('change', function (e) {
                    const val = e.target.value;
                    if (!val) return;
                    const [dateVal, timeVal] = val.split('|');
                    const d = document.getElementById('reservation_date');
                    const t = document.getElementById('reservation_time');
                    if (d && dateVal) d.value = dateVal;
                    if (t && timeVal) t.value = timeVal;
                });
            </script>
            </details>
        @endif

        @if (! $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Confirmed) && ! $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Completed) && ! $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Canceled) && ! $reservation->status->canTransitionTo(\App\Enums\ReservationStatus::Rescheduled))
            <p class="text-muted">{{ $reservation->no_show_at ? 'Tamu ini tidak datang.' : 'Reservasi ini sudah '.Str::lower($reservation->status->label()).'.' }} Statusnya tidak bisa diubah lagi.</p>
        @endif
    </div>

    <div class="rounded-[5px] border border-line bg-white p-5">
        <h2 class="mb-3 text-xl font-bold">Pembayaran via WhatsApp</h2>
        <p class="mb-4 text-[14px] text-muted">
            Bukti transfer dicek di WhatsApp cabang, lalu hasilnya ditandai di sini. Status reservasi tidak ikut berubah.
        </p>

        @if ($reservation->items->isNotEmpty())
            <div class="mb-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-[12px] uppercase tracking-wider text-muted">
                            <th class="py-2 pr-3">Menu pre-order</th>
                            <th class="py-2 pr-3">Jumlah</th>
                            <th class="py-2 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reservation->orderLines() as $line)
                            <tr class="border-b border-line/70">
                                <td class="py-2 pr-3">{{ $line['label'] }}@if ($line['detail'])<small class="block text-muted">{{ $line['detail'] }}</small>@endif</td>
                                <td class="py-2 pr-3">{{ $line['quantity'] }}</td>
                                <td class="py-2 text-right">Rp{{ number_format($line['subtotal'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($expiredPromotions !== [])
            <p class="mb-4 rounded-[5px] bg-blush px-4 py-3 text-[13px] text-blush-ink">Jadwal kunjungan di luar periode promo {{ implode(', ', $expiredPromotions) }}. Pastikan harga promonya tetap boleh dipakai sebelum mengonfirmasi.</p>
        @endif

        @if ($soldOutMenus !== [])
            <p class="mb-4 rounded-[5px] bg-blush px-4 py-3 text-[13px] text-blush-ink">{{ implode(', ', $soldOutMenus) }} sedang habis. Hubungi pelanggan untuk mengganti pesanannya.</p>
        @endif

        @if ($reservation->status === \App\Enums\ReservationStatus::Canceled && (int) ($reservation->payment?->paid_amount ?? 0) > 0)
            @php
                $refund = $reservation->payment->refund_status;
            @endphp
            <div class="mb-4 rounded-[5px] px-4 py-3 text-[14px] {{ $refund ? 'bg-soft text-ink' : 'bg-blush text-blush-ink' }}">
                <p class="font-bold">{{ $refund ? $refund->label() : 'Belum diurus' }}: Rp{{ number_format($reservation->payment->paid_amount, 0, ',', '.') }}</p>
                @unless ($refund)
                    <p class="mt-1">Uang ini sudah diterima, tetapi reservasinya batal.</p>
                @endunless
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach (\App\Enums\RefundStatus::cases() as $outcome)
                        @continue($refund === $outcome)
                        <form method="POST" action="{{ route('admin.reservations.refund', $reservation) }}" data-submit-guard>
                            @csrf
                            <input type="hidden" name="refund_status" value="{{ $outcome->value }}">
                            <button type="submit" data-loading-text="Menyimpan..." class="act">{{ $refund ? 'Ubah ke '.Str::lower($outcome->label()) : $outcome->label() }}</button>
                        </form>
                    @endforeach
                </div>
            </div>
        @endif

        @php
            $paymentTotal = (int) ($reservation->payment?->total_amount ?? $reservation->preorderTotal());
        @endphp
        <dl class="mb-4 grid gap-3 sm:grid-cols-2">
            <div>
                <dt class="text-[13px] font-bold text-muted">Total reservasi</dt>
                <dd class="font-bold">Rp{{ number_format($paymentTotal, 0, ',', '.') }}</dd>
            </div>
            <div>
                <dt class="text-[13px] font-bold text-muted">Status pembayaran terakhir</dt>
                <dd class="font-bold">{{ $reservation->payment?->status->label() ?? 'Belum ada catatan pembayaran' }}</dd>
            </div>
            <div>
                <dt class="text-[13px] font-bold text-muted">Acuan DP</dt>
                <dd>Rp{{ number_format((int) ($reservation->payment?->down_payment_amount ?? 0), 0, ',', '.') }}</dd>
            </div>
            <div>
                <dt class="text-[13px] font-bold text-muted">Nominal diterima</dt>
                <dd>{{ $reservation->payment?->paid_amount !== null ? 'Rp'.number_format((int) $reservation->payment->paid_amount, 0, ',', '.') : '—' }}</dd>
            </div>
            @if ($reservation->payment?->marked_at)
                <div>
                    <dt class="text-[13px] font-bold text-muted">Ditandai oleh</dt>
                    <dd>{{ $reservation->payment->markedBy?->name ?? 'Admin' }} · {{ $reservation->payment->marked_at->translatedFormat('d F Y H:i') }}</dd>
                </div>
            @endif
            @if ($reservation->payment?->notes)
                <div>
                    <dt class="text-[13px] font-bold text-muted">Catatan pembayaran</dt>
                    <dd>{{ $reservation->payment->notes }}</dd>
                </div>
            @endif
        </dl>

        <form method="POST" action="{{ route('admin.reservations.payment', $reservation) }}" class="grid gap-3 border-t border-line pt-4 sm:grid-cols-[1fr_1fr_auto] sm:items-start" data-submit-guard>
            @csrf
            <div>
                <label for="payment_status" class="mb-1 block text-[13px] font-bold text-ink">Tandai status pembayaran</label>
                <select id="payment_status" name="payment_status" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                    @foreach ($allowedPaymentStatuses ?? \App\Enums\PaymentStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected(old('payment_status', $reservation->payment?->status->value) === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
                @error('payment_status')<p class="mt-1 text-[13px] text-red">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="paid_amount" class="mb-1 block text-[13px] font-bold text-ink">Nominal diterima (Rp)</label>
                <input id="paid_amount" data-total="{{ $paymentTotal }}" type="number" name="paid_amount" value="{{ old('paid_amount', $reservation->payment?->paid_amount) }}" min="0" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink">
                @if ($reservation->payment?->status === \App\Enums\PaymentStatus::DownPaymentReceived)
                    <p class="mt-1 text-[13px] text-muted">Sisa tagihan Rp{{ number_format(max(0, $paymentTotal - (int) $reservation->payment->paid_amount), 0, ',', '.') }}</p>
                @endif
                @error('paid_amount')<p class="mt-1 text-[13px] text-red">{{ $message }}</p>@enderror
            </div>
            <button type="submit" data-loading-text="Menyimpan..." class="rounded-[5px] bg-primary px-4 py-2 text-[13px] font-bold text-white hover:brightness-95 sm:mt-6">Simpan Penandaan</button>
            <div class="sm:col-span-3">
                <label for="payment_notes" class="mb-1 block text-[13px] font-bold text-ink">Catatan verifikasi WhatsApp</label>
                <textarea id="payment_notes" name="payment_notes" rows="2" maxlength="1000" class="w-full rounded-[5px] border border-line bg-white px-3 py-2 text-sm text-ink" placeholder="Contoh: bukti transfer diterima di WhatsApp cabang">{{ old('payment_notes', $reservation->payment?->notes) }}</textarea>
                @error('payment_notes')<p class="mt-1 text-[13px] text-red">{{ $message }}</p>@enderror
            </div>
        </form>
        <script>
            (() => {
                const amount = document.getElementById('paid_amount');
                let previousAmount;
                document.getElementById('payment_status').addEventListener('change', (event) => {
                    if (event.target.value === 'paid_in_full') {
                        previousAmount = amount.value;
                        amount.value = amount.dataset.total;
                    } else if (previousAmount !== undefined) {
                        amount.value = previousAmount;
                        previousAmount = undefined;
                    }
                });
            })();
        </script>
    </div>

    <div class="rounded-[5px] border border-line bg-white p-5">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-xl font-bold">Riwayat Notifikasi &amp; Fallback WhatsApp</h2>
            <a href="{{ route('admin.notifications.index', ['search' => $reservation->reservation_code]) }}" class="text-[13px] font-bold text-primary underline hover:text-primary-dark">Lihat semua log &nearr;</a>
        </div>

        @if ($reservation->notificationLogs->isEmpty())
            <p class="text-[13px] text-muted">Belum ada catatan pengiriman notifikasi untuk reservasi ini.</p>
        @else
            <div class="overflow-x-auto">
                <table class="admin-records w-full text-left text-[13px]">
                    <thead>
                        <tr class="border-b border-line text-[11px] uppercase tracking-wider text-muted">
                            <th class="py-2 pr-3">Waktu</th>
                            <th class="py-2 pr-3">Kanal / Jenis</th>
                            <th class="py-2 pr-3">Tujuan</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reservation->notificationLogs as $log)
                            @php
                                $logVariant = match ($log->status) {
                                    \App\Enums\NotificationStatus::Sent => 'sage',
                                    \App\Enums\NotificationStatus::Failed => 'gagal',
                                    default => 'gold',
                                };
                            @endphp
                            <tr class="border-b border-line/60 last:border-b-0">
                                <td class="whitespace-nowrap py-2.5 pr-3 text-muted">{{ $log->created_at?->translatedFormat('d M Y H:i') ?? '-' }}</td>
                                <td class="whitespace-nowrap py-2.5 pr-3">
                                    <span class="font-bold uppercase">{{ $log->channel }}</span> · {{ $log->kind }}
                                </td>
                                <td class="py-2.5 pr-3 text-muted">{{ $log->recipient !== '' ? $log->recipient : '—' }}</td>
                                <td class="py-2.5 pr-3">
                                    <x-badge :variant="$logVariant">{{ $log->status->label() }}</x-badge>
                                    @if ($log->last_error)
                                        <p class="mt-1 text-[11px] text-red">{{ $log->last_error }}</p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap py-2.5">
                                    <div class="flex flex-wrap gap-2">
                                        @if ($log->fallback_url)
                                            <a href="{{ $log->fallback_url }}" target="_blank" rel="noopener noreferrer"
                                               class="rounded-[5px] border border-primary bg-white px-2.5 py-1 text-[12px] font-bold text-primary hover:bg-primary hover:text-white">
                                                Kirim manual WA &nearr;
                                            </a>
                                        @endif
                                        @if ($log->isRetryable())
                                            <form method="POST" action="{{ route('admin.notifications.retry', $log) }}" class="inline" data-submit-guard>
                                                @csrf
                                                <button type="submit" data-loading-text="Menjadwalkan..." class="rounded-[5px] bg-primary px-2.5 py-1 text-[12px] font-bold text-white hover:brightness-95">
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
        @endif
    </div>
    </div>
@endsection
