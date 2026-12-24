<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PromotionRequest;
use App\Models\Branch;
use App\Models\Promotion;
use App\Services\Media\PhotoStore;
use App\Services\Promotion\PromotionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PromotionController extends Controller
{
    /**
     * Pagar owner untuk semua aksi CMS. Middleware `role:owner` dari
     * tugas 1.3 menjadi lapisan utama setelah PR itu merged; cek ini
     * memastikan branch_admin tetap tertolak (403) walau alias
     * middleware belum terdaftar.
     */
    private function ensureOwner(Request $request): void
    {
        abort_unless($request->user()?->isOwner() === true, 403, 'Anda tidak memiliki akses ke halaman ini.');
    }

    public function index(Request $request): View
    {
        $this->ensureOwner($request);

        $branchId = $this->parseBranchFilter($request->query('branch_id'));
        $status = in_array($request->query('status'), ['active', 'upcoming', 'ended'], true)
            ? $request->query('status')
            : null;

        $now = now();

        $promotions = Promotion::query()
            ->with('branch')
            ->when($branchId !== null, fn ($query) => $query->where(function ($q) use ($branchId): void {
                // Promo tanpa cabang berlaku untuk semua cabang, jadi
                // tetap tampil saat memfilter satu cabang.
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            }))
            ->when($status === 'active', fn ($query) => $query->where('starts_at', '<=', $now)->where('ends_at', '>=', $now))
            ->when($status === 'upcoming', fn ($query) => $query->where('starts_at', '>', $now))
            ->when($status === 'ended', fn ($query) => $query->where('ends_at', '<', $now))
            ->orderByDesc('starts_at')
            ->paginate(15)
            ->withQueryString();

        $branches = Branch::query()->orderBy('name')->get();

        $hasFilter = $branchId !== null || $status !== null;

        return view('admin.promotions.index', compact('promotions', 'branches', 'branchId', 'status', 'hasFilter'));
    }

    private function parseBranchFilter(mixed $input): ?int
    {
        if (is_numeric($input) && (int) $input > 0) {
            return (int) $input;
        }

        return null;
    }

    public function create(Request $request): View
    {
        $this->ensureOwner($request);
        $branches = Branch::query()->orderBy('name')->get();

        return view('admin.promotions.create', ['branches' => $branches, 'choices' => PromotionRequest::menuChoices()]);
    }

    public function store(PromotionRequest $request): RedirectResponse
    {
        $this->ensureOwner($request);
        $data = $request->promotionData();

        if ($request->hasFile('banner')) {
            $bannerPath = PhotoStore::store($request->file('banner'), 'promotions');

            if ($bannerPath === false) {
                return back()->withErrors(['banner' => 'Banner promo gagal diunggah. Silakan coba lagi.'])->withInput();
            }

            $data['banner'] = $bannerPath;
        }

        $promotion = Promotion::create($data);

        return redirect()->route('admin.promotions.show', $promotion)
            ->with('status', 'Promo berhasil ditambahkan.');
    }

    public function show(Request $request, Promotion $promotion, PromotionService $promotions): View
    {
        $this->ensureOwner($request);
        $promotion->load('branch');

        return view('admin.promotions.show', [
            'promotion' => $promotion,
            'availability' => $promotion->isOrderable() ? $promotions->availability($promotion) : [],
        ]);
    }

    public function edit(Request $request, Promotion $promotion): View
    {
        $this->ensureOwner($request);
        $branches = Branch::query()->orderBy('name')->get();

        return view('admin.promotions.edit', compact('promotion', 'branches') + ['choices' => PromotionRequest::menuChoices($promotion)]);
    }

    public function update(PromotionRequest $request, Promotion $promotion): RedirectResponse
    {
        $this->ensureOwner($request);
        $data = $request->promotionData();
        $oldBanner = $promotion->banner;
        $newBannerPath = null;

        if ($request->hasFile('banner')) {
            $newBannerPath = PhotoStore::store($request->file('banner'), 'promotions');

            if ($newBannerPath === false) {
                return back()->withErrors(['banner' => 'Banner promo gagal diunggah. Silakan coba lagi.'])->withInput();
            }

            $data['banner'] = $newBannerPath;
        } elseif ($request->boolean('remove_banner')) {
            $data['banner'] = null;
        }

        try {
            $promotion->update($data);
        } catch (\Throwable $exception) {
            if ($newBannerPath !== null) {
                PhotoStore::delete($newBannerPath);
            }

            throw $exception;
        }

        if (($newBannerPath !== null || ($request->boolean('remove_banner') && $oldBanner !== null)) && $oldBanner !== null) {
            PhotoStore::delete($oldBanner);
        }

        return redirect()->route('admin.promotions.show', $promotion)
            ->with('status', 'Promo berhasil diperbarui.');
    }

    public function destroy(Request $request, Promotion $promotion): RedirectResponse
    {
        $this->ensureOwner($request);
        abort_unless($promotion->delete(), 500, 'Promo gagal dihapus.');

        if ($promotion->banner !== null) {
            PhotoStore::delete($promotion->banner);
        }

        return redirect()->route('admin.promotions.index')
            ->with('status', 'Promo berhasil dihapus.');
    }
}
