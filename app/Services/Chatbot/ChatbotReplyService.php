<?php

namespace App\Services\Chatbot;

use App\Enums\MenuCategory;
use App\Models\Branch;
use App\Models\Menu;
use App\Models\Promotion;
use App\Services\Ai\MenuForecastService;
use App\Services\Menu\HomepageContentService;
use App\Services\Promotion\PromotionService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class ChatbotReplyService
{
    public function __construct(private readonly ?MenuForecastService $menuForecast = null) {}

    private const KNOWN_INTENTS = [
        'rekomendasi_menu',
        'tanya_promo',
        'reservasi_baru',
        'cek_reservasi',
        'ubah_reservasi',
        'batal_reservasi',
        'tanya_jam',
        'tanya_lokasi',
        'tanya_menu',
        'fallback',
    ];

    /**
     * Susun jawaban terstruktur berbahasa Indonesia dari service NLP FastAPI (6.1)
     * dan data langsung Nabe Coffee di database Laravel.
     *
     * @return array{
     *     intent: string,
     *     source: string,
     *     ai_ready: bool,
     *     reply: string,
     *     items: array<int, array{title: string, meta: string, badges: array<int, string>, url: string|null}>,
     *     actions: array<int, array{label: string, url: string}>,
     *     empty: bool
     * }
     */
    public function reply(string $message, ?int $branchId = null): array
    {
        $selectedBranch = $branchId !== null ? Branch::query()->find($branchId) : null;
        $resolution = $this->resolveIntent($message);

        $intent = $resolution['intent'];
        $entities = $resolution['entities'];
        $aiReady = $resolution['ai_ready'];
        $source = $resolution['source'];
        $branch = $selectedBranch ?? $this->resolveBranchFromEntities($entities);

        return match ($intent) {
            'rekomendasi_menu' => $this->menuRecommendations($branch, $aiReady, $source),
            'tanya_promo' => $this->activePromotions($branch, $aiReady, $source),
            'tanya_jam', 'tanya_lokasi' => $this->branchLocationsAndHours($branch, $aiReady, $source),
            'tanya_menu' => $this->menuCatalogOverview($branch, $aiReady, $source),
            'reservasi_baru' => $this->reservationGuide($branch, $entities, $aiReady, $source),
            'cek_reservasi', 'ubah_reservasi', 'batal_reservasi' => $this->reservationStatusGuide($aiReady, $source),
            default => $this->politeFallback($aiReady, $source),
        };
    }

    /**
     * Panggil endpoint POST /infer dari service NLP FastAPI (tugas 6.1) bila tersedia.
     * Jika tidak dikonfigurasi, timeout, atau gagal, fallback ke pencocokan kata kunci Laravel.
     *
     * @return array{intent: string, entities: array<string, mixed>, ai_ready: bool, source: string}
     */
    private function resolveIntent(string $message): array
    {
        $baseUrl = trim((string) config('services.ai.url', ''));

        if ($baseUrl !== '') {
            $connectTimeout = max(0.5, (float) config('services.ai.connect_timeout', 2.0));
            $timeout = max($connectTimeout, (float) config('services.ai.timeout', 4.0));
            $secret = trim((string) config('services.ai.secret', ''));

            try {
                $request = Http::connectTimeout($connectTimeout)
                    ->timeout($timeout)
                    ->acceptJson();

                if ($secret !== '') {
                    $request = $request->withHeaders(['X-AI-Secret' => $secret]);
                }

                $response = $request->post(rtrim($baseUrl, '/').'/infer', [
                    'text' => $message,
                ]);

                if ($response->successful()) {
                    $payload = $response->json();

                    if (is_array($payload)) {
                        $rawIntent = $payload['intent'] ?? null;
                        $isFallback = (bool) ($payload['is_fallback'] ?? false);
                        $entities = is_array($payload['entities'] ?? null) ? $payload['entities'] : [];

                        if ($isFallback || ! is_string($rawIntent) || ! in_array($rawIntent, self::KNOWN_INTENTS, true)) {
                            return [
                                'intent' => 'fallback',
                                'entities' => $entities,
                                'ai_ready' => true,
                                'source' => 'ai_service',
                            ];
                        }

                        return [
                            'intent' => $rawIntent,
                            'entities' => $entities,
                            'ai_ready' => true,
                            'source' => 'ai_service',
                        ];
                    }
                }
            } catch (\Throwable) {
                // Service AI tidak terjangkau / timeout: lanjut ke fallback kata kunci Laravel.
            }
        }

        $fallbackIntent = $this->detectFallbackIntent($message);

        return [
            'intent' => $fallbackIntent,
            'entities' => [],
            'ai_ready' => false,
            'source' => $fallbackIntent === 'fallback' ? 'fallback' : 'laravel_fallback',
        ];
    }

    /**
     * Pencocokan kata kunci di sisi Laravel saat service NLP 6.1 tidak tersedia (PRD §10 D7).
     */
    private function detectFallbackIntent(string $message): string
    {
        $query = Str::lower(trim($message));

        return match (true) {
            Str::contains($query, ['rekomendasi', 'terlaris', 'favorit', 'best seller', 'enak', 'saran']) => 'rekomendasi_menu',
            Str::contains($query, ['promo', 'diskon', 'penawaran', 'voucher', 'hemat']) => 'tanya_promo',
            Str::contains($query, ['batal', 'cancel', 'batalkan']) => 'batal_reservasi',
            Str::contains($query, ['ubah jadwal', 'ubah reservasi', 'ubah tanggal', 'ubah jam', 'ganti jadwal', 'ganti tanggal', 'ganti jam', 'pindah jadwal', 'pindah jam', 'geser jadwal', 'edit reservasi', 'revisi reservasi', 'reschedule']) => 'ubah_reservasi',
            Str::contains($query, ['status', 'tiket', 'nabe-', 'cek reservasi']) => 'cek_reservasi',
            Str::contains($query, ['reservasi', 'booking', 'pesan tempat', 'meja', 'slot', 'amankan']) => 'reservasi_baru',
            Str::contains($query, ['jam', 'buka', 'tutup', 'operasional']) => 'tanya_jam',
            Str::contains($query, ['lokasi', 'alamat', 'cabang', 'outlet', 'peta', 'maps', 'di mana', 'dimana']) => 'tanya_lokasi',
            Str::contains($query, ['menu', 'kopi', 'eskopsu', 'ngopi', 'minum', 'makan', 'haus', 'lapar', 'laper', 'camilan', 'cemilan', 'snack', 'harga', 'katalog']) => 'tanya_menu',
            default => 'fallback',
        };
    }

    /**
     * Cocokkan entity `cabang` dari kontrak 6.1 (mis. kusumanegara, demangan, soragan, batikan).
     *
     * @param  array<string, mixed>  $entities
     */
    private function resolveBranchFromEntities(array $entities): ?Branch
    {
        $branchEntity = $entities['cabang'] ?? null;
        if (! is_string($branchEntity) || trim($branchEntity) === '') {
            return null;
        }

        return Branch::query()
            ->whereRaw('LOWER(name) like ?', ['%'.Str::lower(trim($branchEntity)).'%'])
            ->first();
    }

    /**
     * Maksimal 3 menu terbaik dari data best-seller & promo aktif (cold-start PRD §6).
     */
    private function menuRecommendations(?Branch $branch, bool $aiReady, string $source): array
    {
        $promotionBranchIds = Promotion::query()
            ->activeNow()
            ->pluck('branch_id')
            ->map(fn ($id) => $id === null ? 0 : (int) $id)
            ->unique()
            ->all();
        $hasGlobalPromotion = in_array(0, $promotionBranchIds, true);

        $menus = collect();

        // Jika cabang spesifik dipilih, prioritaskan urutan dari MenuForecastService (6.3).
        if ($branch !== null) {
            $forecastService = $this->menuForecast ?? app(MenuForecastService::class);
            $forecast = $forecastService->rankingForBranch($branch);
            $rankedIds = collect($forecast['ranking'] ?? [])
                ->pluck('menu_id')
                ->filter()
                ->take(3)
                ->values()
                ->all();

            if ($rankedIds !== []) {
                $byId = Menu::query()
                    ->whereIn('id', $rankedIds)
                    ->where('is_available', true)
                    ->with('branch')
                    ->get()
                    ->keyBy('id');

                $menus = collect($rankedIds)
                    ->map(fn (int $id) => $byId->get($id))
                    ->filter()
                    ->values();
            }
        }

        if ($menus->count() < 3) {
            $existingNames = $menus->map(fn (Menu $m) => mb_strtolower(trim($m->name)))->all();

            $candidates = Menu::query()
                ->where('is_available', true)
                ->when($branch !== null, fn ($q) => $q->where('branch_id', $branch->id))
                ->with('branch')
                ->orderByDesc('is_best_seller')
                ->orderBy('name')
                ->get();

            // Deduplikasi nama menu agar tidak menampilkan 3 kartu menu yang sama dari cabang berbeda.
            foreach ($candidates as $candidate) {
                $key = mb_strtolower(trim($candidate->name));
                if (in_array($key, $existingNames, true)) {
                    continue;
                }

                $existingNames[] = $key;
                $menus->push($candidate);

                if ($menus->count() >= 3) {
                    break;
                }
            }
        }

        $catalogUrl = route('menu.index', $branch !== null ? ['branch_id' => $branch->id] : []);
        $branchLabel = $branch?->name ?? 'seluruh cabang Nabe Coffee';

        if ($menus->isEmpty()) {
            return [
                'intent' => 'rekomendasi_menu',
                'source' => $source,
                'ai_ready' => $aiReady,
                'reply' => "Belum ada menu yang tersedia di database saat ini untuk {$branchLabel}.",
                'items' => [],
                'actions' => [
                    ['label' => 'Lihat Katalog Menu', 'url' => route('menu.index')],
                ],
                'empty' => true,
            ];
        }

        $items = $menus->map(function (Menu $menu) use ($hasGlobalPromotion, $promotionBranchIds): array {
            $badges = [];
            if ($menu->is_best_seller) {
                $badges[] = 'Terlaris';
            }
            if ($hasGlobalPromotion || in_array((int) $menu->branch_id, $promotionBranchIds, true)) {
                $badges[] = 'Promo';
            }

            $categoryLabel = MenuCategory::tryFrom((string) $menu->category)?->label() ?? 'Menu';
            $branchSuffix = $menu->branch ? " · {$menu->branch->name}" : '';

            return [
                'title' => $menu->name,
                'meta' => $categoryLabel.' · '.$this->formatRupiah((int) $menu->price).$branchSuffix,
                'badges' => $badges,
                'url' => route('menu.index', ['branch_id' => $menu->branch_id]),
            ];
        })->values()->all();

        $menuCount = count($items);

        return [
            'intent' => 'rekomendasi_menu',
            'source' => $source,
            'ai_ready' => $aiReady,
            'reply' => "Berikut {$menuCount} pilihan menu terbaik untuk {$branchLabel}:",
            'items' => $items,
            'actions' => [
                ['label' => 'Buka Katalog Lengkap', 'url' => $catalogUrl],
            ],
            'empty' => false,
        ];
    }

    private function activePromotions(?Branch $branch, bool $aiReady, string $source): array
    {
        $promotions = Promotion::query()
            ->activeNow()
            // "Semua cabang" berarti semua promo, termasuk yang hanya berlaku di satu cabang.
            ->when($branch !== null, fn ($query) => $query->forBranch($branch->id))
            ->with('branch')
            ->orderByDesc('starts_at')
            ->limit(3)
            ->get();

        if ($promotions->isEmpty()) {
            $branchScope = $branch !== null ? " di {$branch->name}" : '';

            return [
                'intent' => 'tanya_promo',
                'source' => $source,
                'ai_ready' => $aiReady,
                'reply' => "Belum ada promo yang aktif saat ini{$branchScope}. Pantau bagian promo di beranda atau Instagram {$this->instagram()['handle']} untuk info terbaru.",
                'items' => [],
                'actions' => [
                    ['label' => 'Cek Bagian Promo', 'url' => url('/#promo')],
                ],
                'empty' => true,
            ];
        }

        $sellers = app(PromotionService::class)->branchesFor($promotions);
        $items = $promotions->map(function (Promotion $promotion) use ($sellers): array {
            $targetBranch = $promotion->branch?->name ?? 'Semua Cabang';
            $period = $promotion->starts_at && $promotion->ends_at
                ? $promotion->starts_at->format('d M').' – '.$promotion->ends_at->format('d M Y')
                : 'Periode berjalan';
            $terms = $promotion->terms ? " · {$promotion->terms}" : '';

            return [
                'title' => $promotion->title,
                'meta' => "{$targetBranch} · {$period}{$terms}",
                'badges' => ['Promo'],
                'url' => ($sellers[$promotion->id] ?? []) !== []
                    ? route('reservation.create', ['promo' => $promotion->id])
                    : url('/#promo'),
            ];
        })->values()->all();

        return [
            'intent' => 'tanya_promo',
            'source' => $source,
            'ai_ready' => $aiReady,
            'reply' => 'Promo Nabe Coffee yang sedang aktif saat ini:',
            'items' => $items,
            'actions' => [
                ['label' => 'Lihat Detail Promo', 'url' => url('/#promo')],
            ],
            'empty' => false,
        ];
    }

    private function branchLocationsAndHours(?Branch $branch, bool $aiReady, string $source): array
    {
        /** @var Collection<int, Branch> $branches */
        $branches = $branch !== null
            ? collect([$branch])
            : Branch::query()->orderBy('name')->get();

        if ($branches->isEmpty()) {
            return [
                'intent' => 'tanya_lokasi',
                'source' => $source,
                'ai_ready' => $aiReady,
                'reply' => 'Data cabang belum tersedia di sistem saat ini.',
                'items' => [],
                'actions' => [
                    ['label' => 'Lihat Bagian Outlet', 'url' => url('/#outlet')],
                ],
                'empty' => true,
            ];
        }

        $items = $branches->map(function (Branch $item): array {
            $hours = $this->formatBranchHours($item->opens_at, $item->closes_at);
            $mapsUrl = $item->maps_url ?: 'https://www.google.com/maps/search/?api=1&query='.urlencode($item->name.' '.$item->address);

            return [
                'title' => $item->name,
                'meta' => "{$item->address} · Jam buka: {$hours}",
                'badges' => [],
                'url' => $mapsUrl,
            ];
        })->values()->all();

        $reply = $branch !== null
            ? "Informasi alamat dan jam operasional {$branch->name}:"
            : 'Berikut daftar cabang dan jam operasional Nabe Coffee:';

        return [
            'intent' => 'tanya_lokasi',
            'source' => $source,
            'ai_ready' => $aiReady,
            'reply' => $reply,
            'items' => $items,
            'actions' => [
                ['label' => 'Lihat Peta & Info Cabang', 'url' => url('/#outlet')],
            ],
            'empty' => false,
        ];
    }

    private function menuCatalogOverview(?Branch $branch, bool $aiReady, string $source): array
    {
        $query = Menu::query()
            ->where('is_available', true)
            ->when($branch !== null, fn ($q) => $q->where('branch_id', $branch->id));

        $count = $branch !== null
            ? (clone $query)->count()
            : (clone $query)->distinct('name')->count('name');
        $catalogUrl = route('menu.index', $branch !== null ? ['branch_id' => $branch->id] : []);

        if ($count === 0) {
            return [
                'intent' => 'tanya_menu',
                'source' => $source,
                'ai_ready' => $aiReady,
                'reply' => 'Belum ada data menu yang tersedia di katalog saat ini.',
                'items' => [],
                'actions' => [
                    ['label' => 'Buka Halaman Menu', 'url' => $catalogUrl],
                ],
                'empty' => true,
            ];
        }

        $categories = $query->distinct()->pluck('category')
            ->map(fn (string $category) => MenuCategory::tryFrom($category)?->label())
            ->filter()
            ->values()
            ->join(', ');

        $branchText = $branch !== null ? " di {$branch->name}" : ' unik di seluruh cabang';

        return [
            'intent' => 'tanya_menu',
            'source' => $source,
            'ai_ready' => $aiReady,
            'reply' => "Tersedia {$count} menu aktif{$branchText} ({$categories}). Kamu bisa memfilter kategori, rentang harga, dan memilih cabang di halaman katalog.",
            'items' => [],
            'actions' => [
                ['label' => 'Jelajahi Katalog Menu', 'url' => $catalogUrl],
            ],
            'empty' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $entities
     */
    private function reservationGuide(?Branch $branch, array $entities, bool $aiReady, string $source): array
    {
        $details = [];
        if ($branch !== null) {
            $details[] = $branch->name;
        }
        if (is_string($entities['tanggal'] ?? null) && $entities['tanggal'] !== '') {
            $details[] = 'tanggal '.$entities['tanggal'];
        }
        if (is_string($entities['jam'] ?? null) && $entities['jam'] !== '') {
            $details[] = 'pukul '.$entities['jam'];
        }
        if (is_int($entities['jumlah_orang'] ?? null) && $entities['jumlah_orang'] > 0) {
            $details[] = $entities['jumlah_orang'].' orang';
        }

        $detailSuffix = $details !== [] ? ' ('.implode(', ', $details).')' : '';
        $hasBookingRoute = Route::has('reservation.create');

        $reply = "Untuk melakukan reservasi{$detailSuffix}, kamu akan memilih cabang, tanggal & jam, mengecek sisa kuota slot, mengisi jumlah tamu & kebutuhan fasilitas, lalu memilih Pre-Order atau Order di Outlet.";

        if (! $hasBookingRoute) {
            $reply .= ' Form reservasi online sedang dalam proses penggabungan; sementara ini silakan cek info cabang di bagian Outlet atau hubungi '.$this->instagram()['handle'].'.';
        }

        $bookingQuery = array_filter([
            'branch' => $branch?->id,
            'date' => is_string($entities['tanggal'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $entities['tanggal']) === 1
                ? $entities['tanggal']
                : null,
            'time' => is_string($entities['jam'] ?? null) && preg_match('/^\d{2}:\d{2}$/', $entities['jam']) === 1
                ? $entities['jam']
                : null,
            'guests' => is_int($entities['jumlah_orang'] ?? null) && $entities['jumlah_orang'] > 0
                ? $entities['jumlah_orang']
                : null,
        ], fn ($value) => $value !== null && $value !== '');

        return [
            'intent' => 'reservasi_baru',
            'source' => $source,
            'ai_ready' => $aiReady,
            'reply' => $reply,
            'items' => [],
            'actions' => [
                [
                    'label' => $hasBookingRoute ? 'Mulai Reservasi' : 'Lihat Lokasi Cabang',
                    'url' => $hasBookingRoute
                        ? route('reservation.create', $bookingQuery)
                        : url('/#outlet'),
                ],
            ],
            'empty' => false,
        ];
    }

    private function reservationStatusGuide(bool $aiReady, string $source): array
    {
        $hasStatusRoute = Route::has('reservation.status');

        if ($hasStatusRoute) {
            return [
                'intent' => 'cek_reservasi',
                'source' => $source,
                'ai_ready' => $aiReady,
                'reply' => 'Kamu dapat mengecek, mengubah jadwal, atau membatalkan reservasi menggunakan kode tiket dan nomor HP melalui halaman Cek Status Reservasi.',
                'items' => [],
                'actions' => [
                    ['label' => 'Buka Cek Status Reservasi', 'url' => route('reservation.status')],
                ],
                'empty' => false,
            ];
        }

        $instagram = $this->instagram();

        return [
            'intent' => 'cek_reservasi',
            'source' => $source,
            'ai_ready' => $aiReady,
            'reply' => "Layanan cek, ubah, atau batal reservasi mandiri belum aktif di website saat ini. Untuk bantuan jadwal atau konfirmasi, silakan hubungi kanal resmi {$instagram['handle']}.",
            'items' => [],
            'actions' => [
                ['label' => "Hubungi {$instagram['handle']}", 'url' => $instagram['url']],
            ],
            'empty' => false,
        ];
    }

    /** @return array{url: string, handle: string} */
    private function instagram(): array
    {
        return app(HomepageContentService::class)->instagram();
    }

    private function politeFallback(bool $aiReady, string $source): array
    {
        $reply = ! $aiReady && trim((string) config('services.ai.url', '')) !== ''
            ? 'Layanan asisten AI sedang tidak tersedia saat ini. Untuk sementara, silakan tanyakan tentang rekomendasi menu, promo aktif, jam & lokasi cabang, atau panduan reservasi.'
            : 'Maaf, aku belum menangkap maksud pertanyaanmu. Coba tanyakan tentang rekomendasi menu, promo aktif, jam operasional & lokasi cabang, atau panduan reservasi.';

        return [
            'intent' => 'fallback',
            'source' => $source,
            'ai_ready' => $aiReady,
            'reply' => $reply,
            'items' => [],
            'actions' => [
                ['label' => 'Lihat Katalog Menu', 'url' => route('menu.index')],
                ['label' => 'Info 4 Cabang', 'url' => url('/#outlet')],
            ],
            'empty' => false,
        ];
    }

    private function formatRupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    private function formatBranchHours(?string $opensAt, ?string $closesAt): string
    {
        if ($opensAt === null || $closesAt === null) {
            return 'Jam operasional belum tersedia';
        }

        $open = str_replace(':', '.', substr($opensAt, 0, 5));
        $close = str_replace(':', '.', substr($closesAt, 0, 5));
        $close = $close === '23.59' ? '00.00' : $close;

        return "{$open}–{$close} WIB";
    }
}
