{{-- Satu tombol utama selebar kartu; aksi lain cukup tautan supaya tidak saling berebut perhatian. --}}
@php
    $links = array_values(array_filter($secondaryActions ?? [], fn (array $action): bool => ! empty($action['url'])));
@endphp
@if (! empty($primaryAction['url']) || $links)
            <tr>
                <td class="px" style="padding:28px 32px 0;">
                    @if (! empty($primaryAction['url']))
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:separate;">
                            <tr>
                                <td align="center" bgcolor="#006d8b" style="border-radius:5px;background-color:#006d8b;mso-padding-alt:16px 24px;">
                                    <a href="{{ $primaryAction['url'] }}" target="_blank" style="display:block;padding:16px 24px;border-radius:5px;background-color:#006d8b;{{ $font }}font-size:16px;line-height:20px;font-weight:700;color:#ffffff;text-align:center;text-decoration:none;">{{ $primaryAction['label'] ?? 'Buka' }}</a>
                                </td>
                            </tr>
                        </table>
                    @endif
                    @if ($links)
                        <p style="margin:0;padding-top:{{ empty($primaryAction['url']) ? 0 : 8 }}px;text-align:center;{{ $font }}font-size:14px;line-height:20px;">
                            @foreach ($links as $action)
                                <a href="{{ $action['url'] }}" target="_blank" style="display:inline-block;padding:10px 12px;font-weight:700;color:#006d8b;text-decoration:underline;">{{ $action['label'] ?? 'Buka' }}</a>
                            @endforeach
                        </p>
                    @endif
                </td>
            </tr>
@endif
