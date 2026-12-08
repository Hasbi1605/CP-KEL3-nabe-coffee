<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MenuRequest;
use App\Models\Branch;
use App\Models\Menu;
use App\Services\DeletionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->when($category !== null, fn ($query) => $query->where('category', $category))
            ->when($available !== null, fn ($query) => $query->where('is_available', $available === '1'))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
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
            $photoPath = $request->file('photo')->store('menus', 'public');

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

    public function edit(Menu $menu): View
    {
        $branches = Branch::query()->orderBy('name')->get();

        return view('admin.menus.edit', compact('menu', 'branches'));
    }

    public function update(MenuRequest $request, Menu $menu): RedirectResponse
    {
        $data = $request->validated();
        $data['is_best_seller'] = $request->boolean('is_best_seller');
        $data['is_available'] = $request->boolean('is_available');

        $oldPhoto = $menu->photo;
        $newPhotoPath = null;

        if ($request->hasFile('photo')) {
            // Simpan foto baru dulu. Foto lama baru dihapus setelah
            // record berhasil diperbarui, supaya tidak hilang saat
            // penyimpanan foto atau database gagal.
            $newPhotoPath = $request->file('photo')->store('menus', 'public');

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
            $menu->update($data);
        } catch (\Throwable $exception) {
            // Record gagal diperbarui: bersihkan foto baru yang
            // sempat terunggah, foto lama tetap utuh.
            if ($newPhotoPath !== null) {
                Storage::disk('public')->delete($newPhotoPath);
            }

            throw $exception;
        }

        if ($newPhotoPath !== null && $oldPhoto !== null && ! str_starts_with(ltrim($oldPhoto, '/'), 'images/')) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return redirect()
            ->route('admin.menus.show', $menu)
            ->with('success', 'Menu berhasil diperbarui.');
    }

    public function destroy(Menu $menu): RedirectResponse
    {
        // Tolak dulu bila menu masih dipakai item reservasi; foto
        // tidak boleh ikut terhapus saat penghapusan ditolak.
        $blockers = DeletionGuard::menuBlockers($menu);

        if ($blockers !== []) {
            return redirect()->back()->with('error', DeletionGuard::menuMessage($blockers));
        }

        // Simpan path dulu, hapus record dulu, baru hapus file: kalau
        // penghapusan record gagal, foto tetap utuh dan path di
        // database masih menunjuk ke file yang ada.
        $photo = $menu->photo;

        $menu->delete();

        if ($photo !== null && ! str_starts_with(ltrim($photo, '/'), 'images/')) {
            Storage::disk('public')->delete($photo);
        }

        return redirect()
            ->route('admin.menus.index')
            ->with('success', 'Menu berhasil dihapus.');
    }
}
