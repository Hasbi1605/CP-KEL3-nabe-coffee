{{--
    Kerangka semua email Nabe Coffee.
    Isi `content` berupa baris tabel (<tr>), supaya blok berwarna bisa selebar kartu.
    Gmail membuang SVG dan sebagian isi <style>, jadi gaya penting ditulis langsung di elemennya.
--}}
@php
    $font = 'font-family:DM Sans,-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;';
    $logo = $logoUrl ?? rtrim((string) config('app.url', 'https://nabecoffe.app'), '/').'/images/brand/logo-nabe-160.png';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $title ?? 'Nabe Coffee' }}</title>
    <style>
        :root { color-scheme: light; supported-color-schemes: light; }
        body { margin: 0; padding: 0; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table { mso-table-lspace: 0; mso-table-rspace: 0; }
        @media (max-width: 480px) {
            .outer { padding-left: 10px !important; padding-right: 10px !important; }
            .px { padding-left: 20px !important; padding-right: 20px !important; }
        }
        /* Tautan alamat, tanggal, dan email yang dibuat sendiri oleh Gmail dan iPhone ikut warna teksnya. */
        u + .body .on-dark a, .on-dark a[x-apple-data-detectors] { color: #ffffff !important; text-decoration: none !important; }
        u + .body .ink a, .ink a[x-apple-data-detectors] { color: #153e43 !important; text-decoration: none !important; }
        u + .body .quiet a, .quiet a[x-apple-data-detectors] { color: #5c6f6f !important; text-decoration: none !important; }
    </style>
</head>
<body class="body" bgcolor="#f8f7f2" style="margin:0;padding:0;background-color:#f8f7f2;color:#153e43;">
    @if (! empty($preheader))
        <span style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:#f8f7f2;mso-hide:all;">{{ $preheader }}@for ($i = 0; $i < 60; $i++)&#847;&zwnj;&nbsp;@endfor</span>
    @endif
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f8f7f2" style="width:100%;border-collapse:collapse;background-color:#f8f7f2;">
        <tr>
            <td class="outer" align="center" style="padding:28px 16px 40px;">
                <!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;border-collapse:separate;border-spacing:0;text-align:left;">
                    <tr>
                        <td class="px" style="padding:0 32px 18px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
                                <tr>
                                    {{-- Berkas logonya 160x144. height:auto menjaga bentuknya tidak tertarik. --}}
                                    <td valign="middle" style="padding:0 14px 0 0;"><img src="{{ $logo }}" width="36" height="36" alt="Nabe" style="display:block;width:36px;height:auto;border:0;outline:none;text-decoration:none;{{ $font }}font-size:13px;font-weight:700;color:#006d8b;"></td>
                                    <td valign="middle" style="{{ $font }}font-size:12px;line-height:1.5;font-weight:700;letter-spacing:0.04em;color:#153e43;">{{ $eyebrow ?? 'NABE COFFEE · YOGYAKARTA' }}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td bgcolor="#ffffff" style="padding:0;border:1px solid #d9dfd8;border-radius:6px;background-color:#ffffff;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
                                @yield('content')
                                <tr>
                                    <td height="32" style="height:32px;font-size:0;line-height:0;">&nbsp;</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td class="px quiet" style="padding:24px 32px 0;{{ $font }}font-size:13px;line-height:1.6;color:#5c6f6f;">
                            @if (! empty($footerBranch['name']))
                                <p style="margin:0 0 14px;">
                                    <a href="{{ $footerBranch['url'] ?? 'https://www.google.com/maps' }}" target="_blank" style="color:#5c6f6f;text-decoration:none;"><strong style="font-weight:700;color:#153e43;">{{ $footerBranch['name'] }}</strong>
                                    @if (! empty($footerBranch['address']))
                                        <br>{{ $footerBranch['address'] }}
                                    @endif</a>
                                    @if (! empty($footerBranch['hours']))
                                        <br>{{ $footerBranch['hours'] }}
                                    @endif
                                </p>
                            @endif
                            <p style="margin:0;">{{ $footerNote ?? 'Email ini dikirim otomatis dari noreply@nabecoffe.app. Mohon tidak membalas langsung ke alamat ini.' }}</p>
                        </td>
                    </tr>
                </table>
                <!--[if mso]></td></tr></table><![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
