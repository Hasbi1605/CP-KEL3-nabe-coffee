<?php

namespace App\Services\Seo;

use App\Models\Branch;
use App\Models\JobOpening;
use App\Services\Menu\HomepageContentService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Menyusun data terstruktur JSON-LD (Schema.org) bagi SEO lokal Yogyakarta
 * dan GEO (AI Overviews, ChatGPT Search, Perplexity, Gemini, Claude).
 */
class StructuredDataBuilder
{
    public function __construct(private HomepageContentService $homepageContent) {}

    /**
     * Encode aman untuk disisipkan ke dalam <script type="application/ld+json">.
     * JSON_HEX_TAG mencegah karakter `</script>` dari input admin memicu XSS.
     *
     * @param  array<string, mixed>  $schema
     */
    public function encode(array $schema): string
    {
        return (string) json_encode(
            $schema,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
        );
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @return array<string, mixed>
     */
    public function homeGraph(Collection $branches): array
    {
        $baseUrl = $this->baseUrl();
        $instagram = $this->homepageContent->instagram()['url'];

        $sameAs = array_values(array_unique(array_filter([
            $instagram,
            ...$branches->pluck('maps_url')->filter()->all(),
        ])));

        $graph = [
            [
                '@type' => 'Organization',
                '@id' => $baseUrl.'/#organization',
                'name' => 'Nabe Coffee',
                'alternateName' => ['Nabe Coffee Jogja', 'Nabe Coffee Yogyakarta'],
                'url' => $baseUrl.'/',
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => asset('images/brand/logo-nabe-480.png'),
                ],
                'image' => asset('images/brand/pratinjau-nabe.jpg'),
                'sameAs' => $sameAs,
            ],
            [
                '@type' => 'WebSite',
                '@id' => $baseUrl.'/#website',
                'url' => $baseUrl.'/',
                'name' => 'Nabe Coffee Yogyakarta',
                'inLanguage' => 'id-ID',
                'publisher' => ['@id' => $baseUrl.'/#organization'],
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => $baseUrl.'/menu?search={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ];

        foreach ($branches as $branch) {
            $graph[] = $this->branchSchema($branch, $baseUrl);
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $menus
     * @return array<string, mixed>
     */
    public function menuGraph(array $menus): array
    {
        $baseUrl = $this->baseUrl();
        $grouped = collect($menus)->groupBy('category');
        $sections = [];

        foreach ($grouped as $categoryName => $items) {
            $menuItems = [];
            foreach ($items->take(30) as $item) {
                $price = (int) ($item['price'] ?? 0);
                $entry = [
                    '@type' => 'MenuItem',
                    'name' => (string) ($item['name'] ?? ''),
                ];

                $desc = trim((string) ($item['description'] ?? ''));
                if ($desc !== '') {
                    $entry['description'] = $desc;
                }

                if ($price > 0) {
                    $entry['offers'] = [
                        '@type' => 'Offer',
                        'price' => $price,
                        'priceCurrency' => 'IDR',
                        'availability' => 'https://schema.org/InStock',
                    ];
                }

                $menuItems[] = $entry;
            }

            if ($menuItems !== []) {
                $sections[] = [
                    '@type' => 'MenuSection',
                    'name' => (string) $categoryName,
                    'hasMenuItem' => $menuItems,
                ];
            }
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Menu',
                    '@id' => $baseUrl.'/menu#menu',
                    'name' => 'Menu & Harga Nabe Coffee Yogyakarta',
                    'url' => $baseUrl.'/menu',
                    'inLanguage' => 'id-ID',
                    'mainEntityOfPage' => $baseUrl.'/menu',
                    'hasMenuSection' => $sections,
                ],
                $this->breadcrumbList('Menu & Harga', $baseUrl.'/menu'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jobPostingGraph(JobOpening $opening): array
    {
        $baseUrl = $this->baseUrl();
        $url = route('career.show', $opening);
        $branch = $opening->branch;

        $descriptionParts = array_filter([
            trim((string) $opening->summary),
            trim((string) $opening->description),
        ]);

        $job = [
            '@type' => 'JobPosting',
            'title' => (string) $opening->title,
            'description' => implode("\n\n", $descriptionParts) ?: 'Lowongan '.$opening->title.' di Nabe Coffee Yogyakarta.',
            'datePosted' => ($opening->created_at ?? now())->toDateString(),
            'employmentType' => $this->mapEmploymentType((string) $opening->type),
            'hiringOrganization' => [
                '@type' => 'Organization',
                '@id' => $baseUrl.'/#organization',
                'name' => 'Nabe Coffee',
                'sameAs' => $baseUrl.'/',
                'logo' => asset('images/brand/logo-nabe-480.png'),
            ],
            'jobLocation' => [
                '@type' => 'Place',
                'address' => $branch instanceof Branch
                    ? $this->parsePostalAddress($branch)
                    : [
                        '@type' => 'PostalAddress',
                        'addressLocality' => 'Yogyakarta',
                        'addressRegion' => 'DI Yogyakarta',
                        'addressCountry' => 'ID',
                    ],
            ],
            'directApply' => true,
        ];

        if ($opening->closes_at !== null) {
            $job['validThrough'] = $opening->closes_at->endOfDay()->toAtomString();
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                $job,
                [
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'name' => 'Beranda',
                            'item' => $baseUrl.'/',
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 2,
                            'name' => 'Lowongan Kerja',
                            'item' => $baseUrl.'/career',
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 3,
                            'name' => (string) $opening->title,
                            'item' => $url,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function breadcrumbGraph(string $pageName, string $pageUrl): array
    {
        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                $this->breadcrumbList($pageName, $pageUrl),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function branchSchema(Branch $branch, string $baseUrl): array
    {
        $shortName = trim(Str::after((string) $branch->name, 'Nabe Coffee '));
        $slug = Str::slug($shortName !== '' ? $shortName : (string) $branch->name);
        $lowerName = strtolower((string) $branch->name);

        $opens = substr((string) ($branch->opens_at ?? '07:00:00'), 0, 5);
        $closesRaw = substr((string) ($branch->closes_at ?? '23:59:59'), 0, 5);
        // Schema.org: gunakan 23:59 alih-alih 00:00 agar mesin pencari tidak membaca jam tutup sebagai tutup.
        $closes = ($closesRaw === '00:00' || $closesRaw === '24:00') ? '23:59' : $closesRaw;

        $data = [
            '@type' => 'CafeOrCoffeeShop',
            '@id' => $baseUrl.'/#branch-'.$slug,
            'name' => (string) $branch->name,
            'url' => $baseUrl.'/#outlet',
            'parentOrganization' => ['@id' => $baseUrl.'/#organization'],
            'address' => $this->parsePostalAddress($branch),
            'areaServed' => 'Yogyakarta',
            'priceRange' => 'Rp25.000 - Rp50.000',
            'servesCuisine' => ['Coffee', 'Indonesian', 'Light Bites'],
            'acceptsReservations' => true,
            'hasMenu' => $baseUrl.'/menu',
            'openingHoursSpecification' => [
                [
                    '@type' => 'OpeningHoursSpecification',
                    'dayOfWeek' => [
                        'Monday',
                        'Tuesday',
                        'Wednesday',
                        'Thursday',
                        'Friday',
                        'Saturday',
                        'Sunday',
                    ],
                    'opens' => $opens,
                    'closes' => $closes,
                ],
            ],
        ];

        $alternateNames = [];
        if (str_contains($lowerName, 'kusumanegara')) {
            $alternateNames[] = 'Nabe Coffee Kusuma';
            $alternateNames[] = 'Nabe Coffee Kusuma Yogyakarta';
        } elseif (str_contains($lowerName, 'batikan')) {
            $alternateNames[] = 'Nabe Coffee Batikan The Padel';
            $data['containedInPlace'] = [
                '@type' => 'SportsActivityLocation',
                'name' => 'The Padel Yogyakarta',
            ];
        }

        if ($alternateNames !== []) {
            $data['alternateName'] = $alternateNames;
        }

        $imageUrl = $branch->imageUrl();
        if (is_string($imageUrl) && $imageUrl !== '') {
            $data['image'] = str_starts_with($imageUrl, 'http') ? $imageUrl : asset(ltrim($imageUrl, '/'));
        }

        $phone = $this->formatTelephone($branch->admin_whatsapp);
        if ($phone !== null) {
            $data['telephone'] = $phone;
        }

        if (filled($branch->maps_url)) {
            $data['hasMap'] = (string) $branch->maps_url;
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    private function parsePostalAddress(Branch $branch): array
    {
        $address = trim((string) ($branch->address ?? ''));
        $postalCode = null;
        if (preg_match('/\b(\d{5})\b/', $address, $m) === 1) {
            $postalCode = $m[1];
        }

        $lower = strtolower($address);
        $locality = match (true) {
            str_contains($lower, 'sleman') => 'Depok, Sleman',
            str_contains($lower, 'bantul') => 'Kasihan, Bantul',
            default => 'Yogyakarta',
        };

        $result = [
            '@type' => 'PostalAddress',
            'streetAddress' => $address !== '' ? $address : 'Yogyakarta',
            'addressLocality' => $locality,
            'addressRegion' => 'DI Yogyakarta',
            'addressCountry' => 'ID',
        ];

        if ($postalCode !== null) {
            $result['postalCode'] = $postalCode;
        }

        return $result;
    }

    private function formatTelephone(?string $whatsapp): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $whatsapp);
        if (! is_string($digits) || strlen($digits) < 8) {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (! str_starts_with($digits, '62')) {
            $digits = '62'.$digits;
        }

        return '+'.$digits;
    }

    private function mapEmploymentType(string $type): string
    {
        $lower = strtolower(trim($type));

        return match (true) {
            str_contains($lower, 'part') || str_contains($lower, 'paruh') => 'PART_TIME',
            str_contains($lower, 'magang') || str_contains($lower, 'intern') => 'INTERN',
            str_contains($lower, 'kontrak') || str_contains($lower, 'contract') => 'CONTRACTOR',
            default => 'FULL_TIME',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function breadcrumbList(string $name, string $url): array
    {
        $baseUrl = $this->baseUrl();

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => 'Beranda',
                    'item' => $baseUrl.'/',
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => $name,
                    'item' => $url,
                ],
            ],
        ];
    }

    private function baseUrl(): string
    {
        $configured = rtrim(trim((string) config('app.url', '')), '/');

        return $configured !== '' ? $configured : rtrim(url('/'), '/');
    }
}
