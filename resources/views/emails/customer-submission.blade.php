{{-- Tanda terima dan kabar status untuk pelamar kerja serta pengaju kerja sama atau proposal. --}}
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
        'canceled' => 'background-color:#e0e0e0;color:#454545;',
        'danger' => 'background-color:#f8dad2;color:#942d25;',
        'completed' => 'background-color:#272e2d;color:#ffffff;',
    ];
    $calloutTones = [
        'info' => 'background-color:#daecf0;color:#064b58;',
        'success' => 'background-color:#dcecc6;color:#355324;',
        'warn' => 'background-color:#efcb79;color:#4c3a10;',
        'danger' => 'background-color:#f8dad2;color:#942d25;',
    ];
@endphp

@section('content')
            <tr>
                <td class="px" style="padding:30px 32px 26px;">
                    @if (! empty($badge['label']))
                        <p style="margin:0 0 14px;{{ $font }}font-size:12px;line-height:26px;">
                            @if (! empty($badge['label']))
                                <span style="display:inline-block;margin-right:4px;padding:0 10px;border-radius:4px;{{ $badgeTones[$badge['tone'] ?? 'info'] ?? $badgeTones['info'] }}font-weight:700;">{{ $badge['label'] }}</span>
                            @endif
                        </p>
                    @endif
                    <h1 style="margin:0;{{ $font }}font-size:24px;line-height:1.25;font-weight:700;letter-spacing:-0.01em;color:#153e43;">{{ $headline ?? '' }}</h1>
                    @if (! empty($intro))
                        <p style="margin:10px 0 0;{{ $font }}font-size:16px;line-height:1.6;color:#153e43;">{{ $intro }}</p>
                    @endif
                </td>
            </tr>

        @if (! empty($code) || ! empty($subjectTitle))
            <tr>
                <td class="px" bgcolor="#e9eee5" style="padding:20px 32px;background-color:#e9eee5;">
                    @if (! empty($code))
                        <p style="margin:0;{{ $mono }}font-size:15px;line-height:1.4;font-weight:700;letter-spacing:0.02em;color:#064b58;">{{ $code }}</p>
                    @endif
                    @if (! empty($subjectTitle))
                        <p style="margin:4px 0 0;{{ $font }}font-size:20px;line-height:1.3;font-weight:700;letter-spacing:-0.01em;color:#153e43;word-break:break-word;">{{ $subjectTitle }}</p>
                    @endif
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

        @if (! empty($bookedSessions))
            <tr>
                <td class="px" style="padding:28px 32px 0;">
                    <h2 style="margin:0;{{ $font }}font-size:16px;line-height:1.4;font-weight:700;color:#153e43;">Jadwal acara{{ count($bookedSessions) > 1 ? ', '.count($bookedSessions).' sesi' : '' }}</h2>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin-top:10px;border-collapse:collapse;">
                        @foreach ($bookedSessions as $session)
                            <tr>
                                <td style="padding:12px 0;border-top:1px solid #d9dfd8;{{ $font }}font-size:15px;line-height:1.5;color:#153e43;">
                                    <strong style="font-size:16px;font-weight:700;">{{ $session['date'] ?? '' }}@if (! empty($session['time'])), <span style="white-space:nowrap;">{{ $session['time'] }}</span>@endif</strong><br>
                                    {{ $session['branch_name'] ?? 'Nabe Coffee' }}
                                    @if (! empty($session['code']))
                                        <br><span style="{{ $mono }}font-size:13px;color:#5c6f6f;">{{ $session['code'] }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </table>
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
