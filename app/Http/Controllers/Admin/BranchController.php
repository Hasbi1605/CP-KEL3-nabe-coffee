<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BranchRequest;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Services\DeletionGuard;
use App\Services\Media\PhotoStore;
use App\Services\Reservation\AffectedReservations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        $branches = Branch::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.branches.index', compact('branches', 'search'));
    }

    public function create(): View
    {
        return view('admin.branches.create');
    }

    public function store(BranchRequest $request): RedirectResponse
    {
        $branch = $this->save($request, new Branch);

        if ($branch === null) {
            return $this->photoFailed();
        }

        return redirect()
            ->route('admin.branches.show', $branch)
            ->with('success', 'Cabang berhasil ditambahkan.');
    }

    public function show(Branch $branch): View
    {
        $branch->loadCount(['menus', 'capacitySlots', 'promotions', 'reservations', 'users']);

        return view('admin.branches.show', compact('branch'));
    }

    public function edit(Branch $branch): View
    {
        return view('admin.branches.edit', compact('branch'));
    }

    public function update(BranchRequest $request, Branch $branch): RedirectResponse
    {
        if ($this->save($request, $branch) === null) {
            return $this->photoFailed();
        }

        $redirect = redirect()
            ->route('admin.branches.show', $branch)
            ->with('success', 'Cabang berhasil diperbarui.');

        return $branch->wasChanged(['opens_at', 'closes_at']) ? $this->warnOutsideHours($redirect, $branch) : $redirect;
    }

    /** Sesi yang tidak lagi muat di jam buka baru berhenti bisa dipesan, jadi Owner harus tahu. */
    private function warnOutsideHours(RedirectResponse $redirect, Branch $branch): RedirectResponse
    {
        $slotIds = $branch->capacitySlots()
            ->whereDate('date', '>=', today())
            ->get()
            ->filter(fn (CapacitySlot $slot): bool => $slot->setRelation('branch', $branch)->isOutsideOpeningHours())
            ->pluck('id');

        if ($slotIds->isEmpty()) {
            return $redirect;
        }

        $reservations = AffectedReservations::forSlots($slotIds);

        return $redirect->with('affected_reservations', AffectedReservations::notice(
            "{$slotIds->count()} sesi kuota di luar jam buka baru dan tidak bisa dipesan lagi."
                .($reservations->isEmpty() ? '' : " Ada {$reservations->count()} reservasi di sesi itu. Hubungi pelanggannya, reservasi tidak dibatalkan otomatis."),
            $reservations,
            5,
        ));
    }

    public function destroy(Branch $branch): RedirectResponse
    {
        $blockerMessage = DB::transaction(function () use ($branch): ?string {
            $locked = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            $blockers = DeletionGuard::branchBlockers($locked);

            if ($blockers !== []) {
                return DeletionGuard::branchMessage($blockers);
            }

            $locked->delete();

            return null;
        });

        if ($blockerMessage !== null) {
            return redirect()->back()->with('error', $blockerMessage);
        }

        PhotoStore::deleteUpload($branch->image);

        return redirect()
            ->route('admin.branches.index')
            ->with('success', 'Cabang berhasil dihapus.');
    }

    /**
     * Simpan cabang beserta fotonya. Foto lama baru dihapus setelah record tersimpan.
     * Hasilnya null bila foto baru gagal ditulis ke disk.
     */
    private function save(BranchRequest $request, Branch $branch): ?Branch
    {
        $data = $request->safe()->except(['photo', 'remove_photo']);
        $oldImage = $branch->image;
        $newImage = null;

        if ($request->hasFile('photo')) {
            $newImage = PhotoStore::store($request->file('photo'), 'branches');

            if ($newImage === false) {
                return null;
            }

            $data['image'] = $newImage;
        } elseif ($request->boolean('remove_photo')) {
            $data['image'] = null;
        }

        try {
            $branch->fill($data)->save();
        } catch (\Throwable $exception) {
            PhotoStore::deleteUpload($newImage);

            throw $exception;
        }

        if ($branch->image !== $oldImage) {
            PhotoStore::deleteUpload($oldImage);
        }

        return $branch;
    }

    private function photoFailed(): RedirectResponse
    {
        return redirect()->back()
            ->withErrors(['photo' => 'Foto cabang gagal diunggah. Silakan coba lagi.'])
            ->withInput();
    }
}
