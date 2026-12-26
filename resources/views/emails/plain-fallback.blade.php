{{-- Cadangan saat email hanya punya judul dan teks biasa. --}}
@extends('emails.layouts.nabe')

@php
    $title = $title ?? $mailSubject ?? null;
    $font = 'font-family:DM Sans,-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;';

    // Baris "Label: isi" yang berurutan dikumpulkan menjadi tabel; baris lain tetap paragraf.
    $blocks = [];
    foreach (preg_split('/\R/u', trim((string) ($messageBody ?? ''))) as $line) {
        $line = trim($line);
        if ($line === '') {
            $blocks[] = ['type' => 'gap'];

            continue;
        }

        $isPair = preg_match('/^([^:.,!?]{2,32}):\s+(\S.*)$/u', $line, $match) === 1;
        $type = $isPair ? 'pairs' : 'text';
        $content = $isPair ? [$match[1], $match[2]] : $line;
        $last = array_key_last($blocks);

        if ($last !== null && $blocks[$last]['type'] === $type) {
            $blocks[$last]['lines'][] = $content;
        } else {
            $blocks[] = ['type' => $type, 'lines' => [$content]];
        }
    }
    $blocks = array_filter($blocks, fn (array $block): bool => $block['type'] !== 'gap');
@endphp

@section('content')
            <tr>
                <td class="px" style="padding:30px 32px 0;">
                    <h1 style="margin:0;{{ $font }}font-size:24px;line-height:1.25;font-weight:700;letter-spacing:-0.01em;color:#153e43;word-break:break-word;">{{ $mailSubject ?? 'Kabar dari Nabe Coffee' }}</h1>
                    @foreach ($blocks as $block)
                        @if ($block['type'] === 'pairs')
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin-top:14px;border-collapse:collapse;">
                                @foreach ($block['lines'] as [$label, $value])
                                    <tr>
                                        <td width="36%" valign="top" style="width:36%;padding:11px 12px 11px 0;border-bottom:1px solid #e9eee5;{{ $font }}font-size:14px;line-height:1.5;color:#5c6f6f;">{{ $label }}</td>
                                        <td valign="top" style="padding:11px 0;border-bottom:1px solid #e9eee5;{{ $font }}font-size:15px;line-height:1.5;font-weight:500;color:#153e43;word-break:break-word;">{{ $value }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @else
                            <p style="margin:16px 0 0;{{ $font }}font-size:16px;line-height:1.6;color:#153e43;word-break:break-word;">@foreach ($block['lines'] as $line){{ $line }}@unless ($loop->last)<br>@endunless @endforeach</p>
                        @endif
                    @endforeach
                </td>
            </tr>
@endsection
