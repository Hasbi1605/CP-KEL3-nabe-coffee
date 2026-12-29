<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\JobOpening;
use App\Models\Promotion;
use App\Services\Menu\FeaturedMenuService;
use App\Services\Menu\HomepageContentService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $builder = function (): string {
            $baseUrl = rtrim((string) config('app.url', url('/')), '/');
            $today = now('Asia/Jakarta')->toDateString();

            $latestBranchUpdate = Branch::query()->max('updated_at');
            $homeLastMod = is_string($latestBranchUpdate) && $latestBranchUpdate !== ''
                ? substr($latestBranchUpdate, 0, 10)
                : $today;

            $urls = [
                ['loc' => $baseUrl.'/', 'lastmod' => $homeLastMod, 'changefreq' => 'daily', 'priority' => '1.0'],
                ['loc' => $baseUrl.'/menu', 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '0.9'],
                ['loc' => $baseUrl.'/reservasi', 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '0.9'],
                ['loc' => $baseUrl.'/career', 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.7'],
                ['loc' => $baseUrl.'/partnership', 'lastmod' => $homeLastMod, 'changefreq' => 'monthly', 'priority' => '0.6'],
                ['loc' => $baseUrl.'/proposal', 'lastmod' => $homeLastMod, 'changefreq' => 'monthly', 'priority' => '0.6'],
                ['loc' => $baseUrl.'/privasi', 'lastmod' => $homeLastMod, 'changefreq' => 'yearly', 'priority' => '0.3'],
            ];

            $openings = JobOpening::query()
                ->accepting()
                ->orderBy('id')
                ->get(['slug', 'updated_at', 'created_at']);

            foreach ($openings as $opening) {
                $lastmod = ($opening->updated_at ?? $opening->created_at)?->timezone('Asia/Jakarta')->toDateString() ?? $today;
                $urls[] = [
                    'loc' => $baseUrl.'/career/'.$opening->slug,
                    'lastmod' => $lastmod,
                    'changefreq' => 'weekly',
                    'priority' => '0.7',
                ];
            }

            $lines = [
                '<?xml version="1.0" encoding="UTF-8"?>',
                '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
            ];

            foreach ($urls as $entry) {
                $lines[] = '  <url>';
                $lines[] = '    <loc>'.e($entry['loc']).'</loc>';
                $lines[] = '    <lastmod>'.e($entry['lastmod']).'</lastmod>';
                $lines[] = '    <changefreq>'.e($entry['changefreq']).'</changefreq>';
                $lines[] = '    <priority>'.e($entry['priority']).'</priority>';
                $lines[] = '  </url>';
            }

            $lines[] = '</urlset>';

            return implode("\n", $lines)."\n";
        };

        $xml = app()->runningUnitTests()
            ? $builder()
            : Cache::remember('seo:sitemap-xml', 1800, $builder);

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function llms(HomepageContentService $content, FeaturedMenuService $featured): Response
    {
        $builder = function () use ($content, $featured): string {
            $baseUrl = rtrim((string) config('app.url', url('/')), '/');
            $instagram = $content->instagram();
            $branches = Branch::query()->orderBy('id')->get();
            $drinks = $featured->drinks();
            $promotions = Promotion::activeNow()->with('branch')->orderByDesc('starts_at')->get();
            $openings = JobOpening::query()->accepting()->with('branch')->orderBy('id')->get();

            $lines = [
                '# Nabe Coffee Yogyakarta',
                '',
                '> Situs resmi Nabe Coffee Yogyakarta (Instagram '.$instagram['handle'].': '.$instagram['url'].'). Kafe dengan empat cabang di Yogyakarta yang melayani kunjungan langsung (walk-in), bekerja dari kafe (WFC), meeting, acara komunitas, serta reservasi meja dan pre-order menu secara online.',
                '',
                '## Fakta Utama',
                '- **Nama Resmi:** Nabe Coffee (juga dikenal sebagai Nabe Coffee Jogja / Nabe Coffee Yogyakarta)',
                '- **Situs Resmi:** '.$baseUrl.'/',
                '- **Instagram Resmi:** '.$instagram['url'].' ('.$instagram['handle'].')',
                '- **Kisaran Harga:** Rp25.000 – Rp50.000 per orang',
                '- **Layanan Online:** Cek katalog menu & harga real-time, cek sisa kuota kursi, reservasi meja multi-cabang, pre-order menu, pengajuan proposal acara, kerja sama (partnership), dan lowongan kerja.',
                '- **Aturan Reservasi & Pembayaran:** Website tidak memproses pembayaran online (tanpa payment gateway). Reservasi reguler (≤9 orang tanpa DP) dikonfirmasi otomatis; rombongan ≥10 orang, acara, meeting room, atau reservasi ber-DP dikonfirmasi tim cabang dan penyelesaian DP dilakukan melalui WhatsApp admin cabang terkait. E-Tiket dan kabar status dikirim ke email pelanggan.',
                '',
                '## 4 Cabang Resmi di Yogyakarta',
            ];

            foreach ($branches as $branch) {
                $opens = substr((string) ($branch->opens_at ?? '07:00'), 0, 5);
                $closes = substr((string) ($branch->closes_at ?? '23:59'), 0, 5);
                $closeText = ($closes === '23:59' || $closes === '00:00') ? '00.00' : str_replace(':', '.', $closes);
                $openText = str_replace(':', '.', $opens);
                $lower = strtolower((string) $branch->name);
                $note = match (true) {
                    str_contains($lower, 'kusumanegara') => ' (dikenal juga sebagai Nabe Coffee Kusuma)',
                    str_contains($lower, 'batikan') => ' (area The Padel Yogyakarta)',
                    default => '',
                };

                $line = '- **'.$branch->name.$note.'**: '.($branch->address ?: 'Yogyakarta').' · Jam buka setiap hari '.$openText.'–'.$closeText.' WIB';
                if (filled($branch->maps_url)) {
                    $line .= ' · Google Maps: '.$branch->maps_url;
                }
                $lines[] = $line;
            }

            if ($drinks->isNotEmpty()) {
                $lines[] = '';
                $lines[] = '## Menu Unggulan (Signature)';
                foreach ($drinks as $drink) {
                    $price = 'Rp'.number_format((int) ($drink['price'] ?? 0), 0, ',', '.');
                    $desc = trim((string) ($drink['description'] ?? ''));
                    $lines[] = '- **'.$drink['name'].'** (mulai '.$price.')'.($desc !== '' ? ': '.$desc : '');
                }
            }

            if ($promotions->isNotEmpty()) {
                $lines[] = '';
                $lines[] = '## Promo Aktif';
                foreach ($promotions as $promo) {
                    $scope = $promo->branch?->name ?? 'Seluruh Cabang';
                    $lines[] = '- **'.$promo->title.'** ('.$scope.'): '.Str::limit(trim((string) $promo->description), 160);
                }
            }

            if ($openings->isNotEmpty()) {
                $lines[] = '';
                $lines[] = '## Lowongan Kerja Aktif';
                foreach ($openings as $opening) {
                    $lines[] = '- **'.$opening->title.'** ('.$opening->type.', '.$opening->placeName().'): '.$baseUrl.'/career/'.$opening->slug;
                }
            }

            $lines[] = '';
            $lines[] = '## Halaman Utama';
            $lines[] = '- [Beranda & Profil 4 Cabang]('.$baseUrl.'/)';
            $lines[] = '- [Katalog Menu & Harga Lengkap]('.$baseUrl.'/menu)';
            $lines[] = '- [Reservasi Meja & Pre-Order Online]('.$baseUrl.'/reservasi)';
            $lines[] = '- [Lowongan Kerja (Career)]('.$baseUrl.'/career)';
            $lines[] = '- [Kerja Sama (Partnership)]('.$baseUrl.'/partnership)';
            $lines[] = '- [Proposal Acara & Komunitas]('.$baseUrl.'/proposal)';
            $lines[] = '- [Kebijakan Privasi]('.$baseUrl.'/privasi)';
            $lines[] = '- [Sitemap XML]('.$baseUrl.'/sitemap.xml)';

            return implode("\n", $lines)."\n";
        };

        $body = app()->runningUnitTests()
            ? $builder()
            : Cache::remember('seo:llms-txt', 1800, $builder);

        return response($body, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
