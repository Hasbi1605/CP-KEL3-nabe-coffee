<?php

namespace App\Support;

/**
 * Helper normalisasi identitas jaringan & email untuk rate limiting dan anti-spam.
 */
final class ClientIp
{
    /**
     * Kunci pembatasan laju berbasis alamat IP:
     * - IPv4 dipertahankan utuh (termasuk IPv4-mapped IPv6 ::ffff:a.b.c.d).
     * - IPv6 dipotong ke prefiks /64 agar rotasi alamat dalam satu subnet
     *   pelanggan tidak dapat melewati throttle dengan mudah.
     */
    public static function subnetKey(?string $ip): string
    {
        $trimmed = trim((string) $ip);

        if ($trimmed === '') {
            return 'unknown';
        }

        if (filter_var($trimmed, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return $trimmed;
        }

        if (filter_var($trimmed, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $packed = @inet_pton($trimmed);

            if ($packed === false || strlen($packed) !== 16) {
                return $trimmed;
            }

            // IPv4-mapped IPv6 (::ffff:a.b.c.d): ekstrak alamat IPv4 aslinya
            // agar semua klien IPv4 tidak tergabung dalam satu /64.
            if (str_starts_with($packed, "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff")) {
                $mappedIpv4 = @inet_ntop(substr($packed, 12, 4));

                return $mappedIpv4 !== false ? $mappedIpv4 : $trimmed;
            }

            $prefix = substr($packed, 0, 8).str_repeat("\x00", 8);
            $normalized = @inet_ntop($prefix);

            return $normalized !== false ? $normalized.'/64' : $trimmed;
        }

        return $trimmed;
    }

    /**
     * Kanonisasi alamat email untuk batas identitas & batas email per penerima:
     * - Huruf kecil dan trim spasi.
     * - Untuk Gmail/Googlemail, hapus tanda titik di bagian lokal dan abaikan
     *   akhiran "+tag" sehingga variasi seperti a.b+1@gmail.com dihitung sama.
     */
    public static function canonicalEmail(?string $email): string
    {
        $normalized = strtolower(trim((string) $email));

        if ($normalized === '' || ! str_contains($normalized, '@')) {
            return $normalized;
        }

        $atPos = strrpos($normalized, '@');
        if ($atPos === false) {
            return $normalized;
        }

        $local = substr($normalized, 0, $atPos);
        $domain = substr($normalized, $atPos + 1);

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $plusPos = strpos($local, '+');
            if ($plusPos !== false) {
                $local = substr($local, 0, $plusPos);
            }

            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local.'@'.$domain;
    }
}
