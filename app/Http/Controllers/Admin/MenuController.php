<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MenuRequest;
use App\Models\Branch;
use App\Models\Menu;
use App\Services\DeletionGuard;
use App\Services\Media\PhotoStore;
use App\Services\Menu\FeaturedMenuService;
use App\Services\Menu\MenuPriceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MenuController extends Controller
{
    public function index(Request $request): View
    {
        $branchId = $this->parseBranchFilter($request->query('branch_id'));
        $category = in_array($request->query('category'), Menu::CATEGORIES, true)
            ? $request->query('category')
            : null;
        $available = in_array($request->query('is_available'), ['0', '1'], true)
            ? $request->query('is_available')
            : null;
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $menus = Menu::query()->with('branch')
            ->withExists('reservationItems')
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->when($category !== null, fn ($query) => $query->where('category', $category))
            ->when($available !== null, fn ($query) => $query->where('is_available', $available === '1'))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->orderBy('branch_id')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        $branches = Branch::query()->orderBy('name')->get();

        $hasFilter = $branchId !== null || $category !== null || $available !== null || $search !== '';

        return view('admin.menus.index', compact(
            'menus', 'branches', 'branchId', 'category', 'available', 'search', 'hasFilter'
        ));
    }

    private function parseBranchFilter(mixed $input): ?int
    {
        if (is_numeric($input) && (int) $input > 0) {
            return (int) $input;
        }

        return null;
    }

    public function create(): View
    {
        $branches = Branch::query()->orderBy('name')->get();

        return view('admin.menus.create', compact('branches'));
    }

    public function store(MenuRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['is_best_seller'] = $request->boolean('is_best_seller');
        // Checkbox yang tidak dicentang tidak mengirim field; itu berarti
        // tidak tersedia, bukan tersedia (default form: hidden input 0).
        $data['is_available'] = $request->boolean('is_available');

        if ($request->hasFile('photo')) {
            $photoPath = PhotoStore::store($request->file('photo'), 'menus');

            // Disk public memakai 'throw' => false, jadi kegagalan tulis
            // mengembalikan false, bukan exception. Tolak sebelum record
            // dibuat agar photo tidak tersimpan sebagai "0".
            if ($photoPath === false) {
                return redirect()->back()
                    ->withErrors(['photo' => 'Foto menu gagal diunggah. Silakan coba lagi.'])
                    ->withInput();
            }

            $data['photo'] = $photoPath;
        }

        $menu = Menu::create($data);

        return redirect()
            ->route('admin.menus.show', $menu)
            ->with('success', 'Menu berhasil ditambahkan.');
    }

    public function show(Menu $menu): View
    {
        $menu->load('branch');

        return view('admin.menus.show', compact('menu'));
    }

    public function edit(Menu $menu, MenuPriceService $prices): View
    {
        $branches = Branch::query()->orderBy('name')->get();
        $siblings = $prices->siblings($menu);

        return view('admin.menus.edit', compact('menu', 'branches', 'siblings'));
    }

    public function update(MenuRequest $request, Menu $menu, MenuPriceService $prices, FeaturedMenuService $featured): RedirectResponse
    {
        $data = $request->safe()->except('apply_to');
        $applyTo = $request->validated('apply_to') ?? [];
        $oldName = $menu->name;
        $data['is_best_seller'] = $request->boolean('is_best_seller');
        $data['is_available'] = $request->boolean('is_available');

        $oldPhoto = $menu->photo;
        $newPhotoPath = null;

        if ($request->hasFile('photo')) {
            // Simpan foto baru dulu. Foto lama baru dihapus setelah
            // record berhasil diperbarui, supaya tidak hilang saat
            // penyimpanan foto atau database gagal.
            $newPhotoPath = PhotoStore::store($request->file('photo'), 'menus');

            // Disk public memakai 'throw' => false, jadi kegagalan tulis
            // mengembalikan false, bukan exception. Tolak sebelum record
            // diubah atau foto lama dihapus, agar photo tidak tersimpan
            // sebagai "0" dan file lama tetap utuh.
            if ($newPhotoPath === false) {
                return redirect()->back()
                    ->withErrors(['photo' => 'Foto menu gagal diunggah. Silakan coba lagi.'])
                    ->withInput();
            }

            $data['photo'] = $newPhotoPath;
        }

        try {
            $branchCount = DB::transaction(function () use ($menu, $data, $applyTo, $prices): int {
                $menu->update($data);

                return $applyTo === [] ? 0 : $prices->apply($menu, $applyTo);
            });
        } catch (\Throwable $exception) {
            // Record gagal diperbarui: bersihkan foto baru yang
            // sempat terunggah, foto lama tetap utuh.
            if ($newPhotoPath !== null) {
                PhotoStore::delete($newPhotoPath);
            }

            throw $exception;
        }

        if ($newPhotoPath !== null) {
            PhotoStore::deleteUpload($oldPhoto);
        }

        if ($menu->name !== $oldName) {
            $featured->renamed($oldName, $menu->name);
        }

        return redirect()
            ->route('admin.menus.show', $menu)
            ->with('success', 'Menu berhasil diperbarui.'
                .($branchCount > 0 ? " Harga juga diterapkan ke {$branchCount} cabang lain." : ''));
    }

    public function toggleAvailability(Menu $menu): RedirectResponse
    {
        $menu->update([
            'is_available' => ! $menu->is_available,
        ]);

        $statusLabel = $menu->is_available ? 'diaktifkan kembali' : 'dinonaktifkan';

        return redirect()
            ->back()
            ->with('success', "Menu \"{$menu->name}\" berhasil {$statusLabel}.");
    }

    public function destroy(Menu $menu): RedirectResponse
    {
        $result = DB::transaction(function () use ($menu): array {
            $locked = Menu::query()->lockForUpdate()->findOrFail($menu->id);
            $blockers = DeletionGuard::menuBlockers($locked);

            if ($blockers !== []) {
                return ['error' => DeletionGuard::menuMessage($blockers), 'photo' => null];
            }

            $photo = $locked->photo;
            $locked->delete();

            return ['error' => null, 'photo' => $photo];
        });

        if ($result['error'] !== null) {
            return redirect()->back()->with('error', $result['error']);
        }

        // Foto seed resmi (images/...) adalah aset repo bersama dan tidak
        // boleh dihapus dari disk saat satu menu dihapus; hanya unggahan
        // admin yang berkasnya dimiliki record ini yang dibersihkan.
        PhotoStore::deleteUpload($result['photo']);

        return redirect()
            ->route('admin.menus.index')
            ->with('success', 'Menu berhasil dihapus.');
    }
}
