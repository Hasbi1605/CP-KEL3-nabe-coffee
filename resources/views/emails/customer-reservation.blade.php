{{-- Email reservasi untuk pelanggan. Bloknya mengikuti tiket di /reservasi?step=6. --}}
@extends('emails.layouts.nabe')

@php
    $title = $title ?? $headline ?? null;
    $font = 'font-family:DM Sans,-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;';
    $mono = 'font-family:SFMono-Regular,Menlo,Consolas,Liberation Mono,monospace;';
    $calloutTones = [
        'info' => 'background-color:#daecf0;color:#064b58;',
        'success' => 'background-color:#dcecc6;color:#355324;',
        'warn' => 'background-color:#efcb79;color:#4c3a10;',
        'danger' => 'background-color:#f8dad2;color:#942d25;',
    ];

    // Warna cap mengikuti .ticket-stamp di flow.css.
    $tone = $badge['tone'] ?? 'info';
    $stampColor = ['pending' => '#efcb79', 'rescheduled' => '#efcb79', 'canceled' => '#f8dad2'][$tone] ?? '#d7ed8d';
    $timeColor = in_array($tone, ['confirmed', 'info'], true) ? '#d7ed8d' : '#ffffff';
    $paymentRows = array_filter([
        'Total' => $payment['total_formatted'] ?? null,
        'DP' => $payment['dp_formatted'] ?? null,
        'Sudah dibayar' => $payment['paid_formatted'] ?? null,
    ]);
@endphp

@section('content')
            <tr>
                <td class="px" style="padding:30px 32px 26px;">
                    <h1 style="margin:0;{{ $font }}font-size:24px;line-height:1.25;font-weight:700;letter-spacing:-0.01em;color:#153e43;">{{ $headline ?? '' }}</h1>
                    @if (! empty($intro))
                        <p style="margin:10px 0 0;{{ $font }}font-size:16px;line-height:1.6;color:#153e43;">{{ $intro }}</p>
                    @endif
                </td>
            </tr>

            {{-- Garis putus-putus putih di atas biru menjadi tepi sobekan tiket. --}}
            <tr>
                <td class="px" bgcolor="#006d8b" style="padding:26px 32px 24px;border-bottom:7px dotted #ffffff;background-color:#006d8b;color:#ffffff;">
                    @if (! empty($badge['label']))
                        <p style="margin:0 0 18px;{{ $font }}font-size:14px;line-height:18px;">
                            <span style="display:inline-block;padding:5px 12px;border:2px solid {{ $stampColor }};border-radius:6px;font-weight:700;letter-spacing:0.02em;text-transform:uppercase;color:{{ $stampColor }};">{{ $badge['label'] }}</span>
                        </p>
                    @endif
                    <p style="margin:0;{{ $mono }}font-size:15px;line-height:1.4;font-weight:700;letter-spacing:0.02em;color:#ffffff;">{{ $ticket['code'] ?? '' }}</p>
                    <p style="margin:8px 0 0;{{ $font }}font-size:30px;line-height:1.15;font-weight:700;letter-spacing:-0.015em;color:#ffffff;">{{ $ticket['date'] ?? '' }}</p>
                    @if (! empty($ticket['time']))
                        <p style="margin:2px 0 0;{{ $font }}font-size:30px;line-height:1.15;font-weight:700;letter-spacing:-0.015em;color:{{ $timeColor }};">{{ $ticket['time'] }}</p>
                    @endif
                    <p style="margin:14px 0 0;{{ $font }}font-size:16px;line-height:1.5;font-weight:500;color:#ffffff;">{{ $ticket['branch_name'] ?? 'Nabe Coffee' }}@if (! empty($ticket['guests'])), {{ $ticket['guests'] }} orang @endif</p>
                    @if (($ticket['is_high_priority'] ?? false) && $tone !== 'canceled')
                        <p style="margin:2px 0 0;{{ $font }}font-size:14px;line-height:1.5;color:#ffffff;">Reservasi prioritas</p>
                    @endif
                </td>
            </tr>

        @if (! empty($details))
            <tr>
                <td class="px" style="padding:18px 32px 0;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
                        @foreach ($details as $detail)
                            <tr>
                                <td width="36%" valign="top" style="width:36%;padding:11px 12px 11px 0;@unless ($loop->last) border-bottom:1px solid #e9eee5;@endunless {{ $font }}font-size:14px;line-height:1.5;color:#5c6f6f;">{{ $detail['label'] ?? '' }}</td>
                                <td valign="top" style="padding:11px 0;@unless ($loop->last) border-bottom:1px solid #e9eee5;@endunless {{ $font }}font-size:15px;line-height:1.5;font-weight:500;color:#153e43;word-break:break-word;">{{ $detail['value'] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </table>
                </td>
            </tr>
        @endif

        @if (! empty($preorder['items']))
            <tr>
                <td class="px" style="padding:28px 32px 0;">
                    <h2 style="margin:0;{{ $font }}font-size:16px;line-height:1.4;font-weight:700;color:#153e43;">Pre-order menu</h2>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin-top:6px;border-collapse:collapse;{{ $font }}font-size:15px;line-height:1.45;color:#153e43;">
                        @foreach ($preorder['items'] as $item)
                            <tr>
                                <td width="34" valign="top" style="width:34px;padding:9px 0;border-bottom:1px solid #e9eee5;font-weight:700;white-space:nowrap;">{{ $item['quantity'] ?? 1 }}&times;</td>
                                <td valign="top" style="padding:9px 12px 9px 0;border-bottom:1px solid #e9eee5;word-break:break-word;">{{ $item['name'] ?? '' }}</td>
                                <td align="right" valign="top" style="padding:9px 0;border-bottom:1px solid #e9eee5;white-space:nowrap;">{{ $item['subtotal_formatted'] ?? '' }}</td>
                            </tr>
                        @endforeach
                        @if (! empty($preorder['total_formatted']))
                            <tr>
                                <td colspan="2" style="padding:12px 12px 0 0;font-weight:700;">Total pre-order</td>
                                <td align="right" style="padding:12px 0 0;font-size:17px;font-weight:700;white-space:nowrap;color:#006d8b;">{{ $preorder['total_formatted'] }}</td>
                            </tr>
                        @endif
                    </table>
                </td>
            </tr>
        @endif

        @if (! empty($payment))
            <tr>
                <td class="px" style="padding:28px 32px 0;">
                    <h2 style="margin:0;{{ $font }}font-size:16px;line-height:1.4;font-weight:700;color:#153e43;">Pembayaran</h2>
                    @if (! empty($payment['status_label']))
                        <p style="margin:2px 0 0;{{ $font }}font-size:15px;line-height:1.5;color:#153e43;">{{ $payment['status_label'] }}</p>
                    @endif
                    @if ($paymentRows)
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin-top:6px;border-collapse:collapse;{{ $font }}font-size:15px;line-height:1.45;color:#153e43;">
                            @foreach ($paymentRows as $label => $amount)
                                <tr>
                                    <td style="padding:9px 12px 9px 0;border-bottom:1px solid #e9eee5;color:#5c6f6f;">{{ $label }}</td>
                                    <td align="right" style="padding:9px 0;border-bottom:1px solid #e9eee5;font-weight:700;white-space:nowrap;">{{ $amount }}</td>
                                </tr>
                            @endforeach
                        </table>
                    @endif
                    @if (! empty($payment['note']))
                        <p style="margin:10px 0 0;{{ $font }}font-size:14px;line-height:1.55;color:#5c6f6f;">{{ $payment['note'] }}</p>
                    @endif
                </td>
            </tr>
        @endif

        @if (! empty($callout['text']))
            <tr>
                <td class="px" style="padding:24px 32px 0;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:separate;">
                        <tr>
                            <td style="padding:14px 16px;border-radius:5px;{{ $calloutTones[$callout['tone'] ?? 'info'] ?? $calloutTones['info'] }}{{ $font }}font-size:15px;line-height:1.55;">{{ $callout['text'] }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        @endif

        @if (! empty($primaryAction['url']) || ! empty($secondaryActions))
            <tr>
                <td class="px" style="padding:28px 32px 0;">
                    @if (! empty($primaryAction['url']))
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;">
                            <tr>
                                <td bgcolor="#006d8b" style="border-radius:5px;background-color:#006d8b;mso-padding-alt:14px 24px;">
                                    <a href="{{ $primaryAction['url'] }}" target="_blank" style="display:inline-block;padding:14px 24px;border-radius:5px;background-color:#006d8b;{{ $font }}font-size:15px;line-height:20px;font-weight:700;color:#ffffff;text-decoration:none;">{{ $primaryAction['label'] ?? 'Buka' }}</a>
                                </td>
                            </tr>
                        </table>
                    @endif
                    @if (! empty($secondaryActions))
                        <div style="margin:0;padding-top:{{ empty($primaryAction['url']) ? 0 : 12 }}px;font-size:0;line-height:0;">
                            @foreach ($secondaryActions as $action)
                                @continue (empty($action['url']))
                                <a href="{{ $action['url'] }}" target="_blank" style="display:inline-block;margin:0 8px 8px 0;padding:11px 16px;border:1px solid #006d8b;border-radius:5px;background-color:#ffffff;{{ $font }}font-size:14px;line-height:20px;font-weight:700;color:#006d8b;text-decoration:none;">{{ $action['label'] ?? 'Buka' }}</a>
                            @endforeach
                        </div>
                    @endif
                </td>
            </tr>
        @endif
@endsection
