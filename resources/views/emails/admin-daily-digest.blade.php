{{-- Ringkasan jadwal harian untuk admin. Barisnya sengaja ringkas karena Gmail memotong email di atas 102 KB. --}}
@extends('emails.layouts.nabe')

@php
    $title = $title ?? 'Jadwal reservasi hari ini';
    $font = 'font-family:DM Sans,-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;';
    $badgeTones = [
        'confirmed' => 'background-color:#dcecc6;color:#355324;',
        'pending' => 'background-color:#efcb79;color:#4c3a10;',
        'rescheduled' => 'background-color:#daecf0;color:#064b58;',
        'info' => 'background-color:#daecf0;color:#064b58;',
        'canceled' => 'background-color:#f8dad2;color:#942d25;',
        'danger' => 'background-color:#f8dad2;color:#942d25;',
        'completed' => 'background-color:#006d8b;color:#ffffff;',
    ];
    $metrics = [
        'Reservasi' => $totals['reservations'] ?? 0,
        'Tamu' => $totals['guests'] ?? 0,
        'Perlu konfirmasi' => $totals['pending'] ?? 0,
        'Prioritas tinggi' => $totals['high_priority'] ?? 0,
    ];
@endphp

@section('content')
            <tr>
                <td class="px" style="padding:30px 32px 24px;">
                    <h1 style="margin:0;{{ $font }}font-size:24px;line-height:1.25;font-weight:700;letter-spacing:-0.01em;color:#153e43;">Jadwal reservasi hari ini</h1>
                    @if (! empty($dateLabel))
                        <p style="margin:6px 0 0;{{ $font }}font-size:16px;line-height:1.5;color:#5c6f6f;">{{ $dateLabel }}</p>
                    @endif
                </td>
            </tr>
            <tr>
                <td class="px" bgcolor="#e9eee5" style="padding:18px 32px;background-color:#e9eee5;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;table-layout:fixed;border-collapse:collapse;">
                        <tr>
                            @foreach ($metrics as $label => $value)
                                <td width="25%" valign="top" style="width:25%;padding:0 6px 0 0;{{ $font }}font-size:13px;line-height:1.35;color:#5c6f6f;"><strong style="display:block;font-size:28px;line-height:1.2;font-weight:700;letter-spacing:-0.015em;color:#153e43;">{{ $value }}</strong>{{ $label }}</td>
                            @endforeach
                        </tr>
                    </table>
                </td>
            </tr>

        @if (! empty($upcomingPending))
            <tr>
                <td class="px" style="padding:28px 32px 0;">
                    <h2 style="margin:0;{{ $font }}font-size:16px;line-height:1.4;font-weight:700;color:#153e43;">Perlu konfirmasi</h2>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin-top:10px;border-collapse:collapse;{{ $font }}font-size:14px;line-height:1.5;color:#5c6f6f;">
                        @foreach ($upcomingPending as $item)
                            <tr>
                                <td valign="top" style="padding:11px 12px 11px 0;border-top:1px solid #d9dfd8;word-break:break-word;">
                                    <strong style="font-size:15px;font-weight:700;color:#153e43;">{{ $item['date'] ?? '' }}@if (! empty($item['time'])), <span style="white-space:nowrap;">{{ $item['time'] }}</span>@endif</strong><br>
                                    <span style="color:#153e43;">{{ $item['customer_name'] ?? '' }}, {{ $item['guests'] ?? 0 }} orang</span><br>
                                    {{ $item['branch_name'] ?? '' }}<br>
                                    <span style="margin-right:8px;white-space:nowrap;">{{ $item['code'] ?? '' }}</span>
                                    @if ($item['is_high_priority'] ?? false)
                                        <strong style="white-space:nowrap;color:#cc4639;">Prioritas tinggi</strong>
                                    @endif
                                </td>
                                <td align="right" valign="top" style="padding:11px 0;border-top:1px solid #d9dfd8;white-space:nowrap;">
                                    @if (! empty($item['admin_url']))
                                        <a href="{{ $item['admin_url'] }}" target="_blank" style="font-size:15px;font-weight:700;color:#006d8b;text-decoration:underline;">Tinjau</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </td>
            </tr>
        @endif

        @foreach ($branches ?? [] as $branch)
            <tr>
                <td class="px" style="padding:28px 32px 0;">
                    <h2 style="margin:0;{{ $font }}font-size:16px;line-height:1.4;font-weight:700;color:#153e43;">{{ $branch['name'] ?? 'Nabe Coffee' }}</h2>
                    @if (empty($branch['reservations']))
                        <p style="margin:2px 0 0;{{ $font }}font-size:14px;line-height:1.5;color:#5c6f6f;">Belum ada reservasi hari ini.</p>
                    @else
                        <p style="margin:2px 0 0;{{ $font }}font-size:14px;line-height:1.5;color:#5c6f6f;">{{ $branch['today_count'] ?? count($branch['reservations']) }} reservasi, {{ $branch['today_guests'] ?? 0 }} tamu{{ empty($branch['pending_count']) ? '' : ', '.$branch['pending_count'].' menunggu' }}{{ empty($branch['high_priority_count']) ? '' : ', '.$branch['high_priority_count'].' prioritas tinggi' }}</p>
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin-top:10px;border-collapse:collapse;{{ $font }}font-size:14px;line-height:1.5;color:#5c6f6f;">
                            @foreach ($branch['reservations'] as $row)
                                <tr>
                                    <td valign="top" style="padding:12px 10px 0 0;border-top:1px solid #d9dfd8;font-size:15px;font-weight:700;color:#153e43;">{{ $row['time'] ?? '' }}</td>
                                    <td align="right" valign="top" style="padding:12px 0 0;border-top:1px solid #d9dfd8;">@if (! empty($row['status_label']))<span style="display:inline-block;padding:0 8px;border-radius:4px;{{ $badgeTones[$row['status_tone'] ?? 'info'] ?? $badgeTones['info'] }}font-size:12px;line-height:22px;font-weight:700;white-space:nowrap;">{{ $row['status_label'] }}</span>@endif</td>
                                </tr>
                                <tr>
                                    <td colspan="2" style="padding:2px 0 12px;word-break:break-word;">
                                        @if (! empty($row['admin_url']))
                                            <a href="{{ $row['admin_url'] }}" target="_blank" style="font-size:15px;font-weight:700;color:#006d8b;text-decoration:underline;">{{ $row['customer_name'] ?? '' }}</a>,
                                        @else
                                            <strong style="font-size:15px;color:#153e43;">{{ $row['customer_name'] ?? '' }}</strong>,
                                        @endif
                                        {{ $row['guests'] ?? 0 }} orang{{ empty($row['event_purpose']) ? '' : ', '.$row['event_purpose'] }}<br>
                                        <span style="margin-right:8px;white-space:nowrap;">{{ $row['code'] ?? '' }}</span>
                                        @if ($row['is_high_priority'] ?? false)
                                            <strong style="white-space:nowrap;color:#cc4639;">Prioritas tinggi</strong>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </table>
                    @endif
                </td>
            </tr>
        @endforeach

        @if (! empty($dashboardUrl))
            <tr>
                <td class="px" style="padding:32px 32px 0;">
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;">
                            <tr>
                                <td bgcolor="#006d8b" style="border-radius:5px;background-color:#006d8b;mso-padding-alt:14px 24px;">
                                    <a href="{{ $dashboardUrl }}" target="_blank" style="display:inline-block;padding:14px 24px;border-radius:5px;background-color:#006d8b;{{ $font }}font-size:15px;line-height:20px;font-weight:700;color:#ffffff;text-decoration:none;">{{ 'Buka Dashboard Admin' }}</a>
                                </td>
                            </tr>
                        </table>
                </td>
            </tr>
        @endif
@endsection
