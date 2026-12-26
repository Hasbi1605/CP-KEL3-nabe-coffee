{{-- Pemberitahuan kerja untuk admin: reservasi, eskalasi, lamaran, dan pengajuan. --}}
@extends('emails.layouts.nabe')

@php
    $title = $title ?? $headline ?? null;
    $font = 'font-family:DM Sans,-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;';
    $mono = 'font-family:SFMono-Regular,Menlo,Consolas,Liberation Mono,monospace;';
    $badgeTones = [
        'confirmed' => 'background-color:#dcecc6;color:#355324;',
        'pending' => 'background-color:#efcb79;color:#4c3a10;',
        'rescheduled' => 'background-color:#daecf0;color:#064b58;',
        'info' => 'background-color:#daecf0;color:#064b58;',
        'canceled' => 'background-color:#f8dad2;color:#942d25;',
        'danger' => 'background-color:#f8dad2;color:#942d25;',
        'completed' => 'background-color:#006d8b;color:#ffffff;',
    ];
    $calloutTones = [
        'info' => 'background-color:#daecf0;color:#064b58;',
        'success' => 'background-color:#dcecc6;color:#355324;',
        'warn' => 'background-color:#efcb79;color:#4c3a10;',
        'danger' => 'background-color:#f8dad2;color:#942d25;',
    ];
    $when = array_filter([$summaryStrip['date'] ?? null, $summaryStrip['time'] ?? null]);
    $where = implode(', ', array_filter([
        $summaryStrip['branch_name'] ?? null,
        empty($summaryStrip['guests']) ? null : $summaryStrip['guests'].' orang',
    ]));
@endphp

@section('content')
            <tr>
                <td class="px ink" style="padding:30px 32px 26px;">
                    @if (! empty($badge['label']) || ($isHighPriority ?? false))
                        <p style="margin:0 0 14px;{{ $font }}font-size:12px;line-height:26px;">
                            @if (! empty($badge['label']))
                                <span style="display:inline-block;margin-right:4px;padding:0 10px;border-radius:4px;{{ $badgeTones[$badge['tone'] ?? 'info'] ?? $badgeTones['info'] }}font-weight:700;">{{ $badge['label'] }}</span>
                            @endif
                            @if ($isHighPriority ?? false)
                                <span style="display:inline-block;padding:0 9px;border:1px solid #cc4639;border-radius:4px;background-color:#ffffff;color:#942d25;line-height:24px;font-weight:700;">PRIORITAS TINGGI</span>
                            @endif
                        </p>
                    @endif
                    <h1 style="margin:0;{{ $font }}font-size:24px;line-height:1.25;font-weight:700;letter-spacing:-0.01em;color:#153e43;">{{ $headline ?? '' }}</h1>
                    @if (! empty($intro))
                        <p style="margin:10px 0 0;{{ $font }}font-size:16px;line-height:1.6;color:#153e43;">{{ $intro }}</p>
                    @endif
                </td>
            </tr>

        @if (! empty($code) || $when || $where)
            <tr>
                <td class="px ink" bgcolor="#e9eee5" style="padding:20px 32px;background-color:#e9eee5;">
                    @if (! empty($code))
                        <p style="margin:0;{{ $mono }}font-size:15px;line-height:1.4;font-weight:700;letter-spacing:0.02em;color:#064b58;">{{ $code }}</p>
                    @endif
                    @if ($when)
                        <p style="margin:4px 0 0;{{ $font }}font-size:20px;line-height:1.3;font-weight:700;letter-spacing:-0.01em;color:#153e43;">@foreach ($when as $part)<span style="white-space:nowrap;">{{ $part }}</span>@unless ($loop->last), @endunless @endforeach</p>
                    @endif
                    @if ($where)
                        <p style="margin:4px 0 0;{{ $font }}font-size:15px;line-height:1.5;color:#153e43;">{{ $where }}</p>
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

        @include('emails.partials.actions')
@endsection
