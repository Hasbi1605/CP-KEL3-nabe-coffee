<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BranchRequest;
use App\Models\Branch;
use App\Services\DeletionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function index(): View
    {
        $branches = Branch::query()->orderBy('name')->paginate(15);

        return view('admin.branches.index', compact('branches'));
    }

    public function create(): View
    {
        return view('admin.branches.create');
    }

    public function store(BranchRequest $request): RedirectResponse
    {
        $branch = Branch::create($request->validated());

        return redirect()
            ->route('admin.branches.show', $branch)
            ->with('success', 'Cabang berhasil ditambahkan.');
    }

    public function show(Branch $branch): View
    {
        return view('admin.branches.show', compact('branch'));
    }

    public function edit(Branch $branch): View
    {
        return view('admin.branches.edit', compact('branch'));
    }

    public function update(BranchRequest $request, Branch $branch): RedirectResponse
    {
        $branch->update($request->validated());

        return redirect()
            ->route('admin.branches.show', $branch)
            ->with('success', 'Cabang berhasil diperbarui.');
    }

    public function destroy(Branch $branch): RedirectResponse
    {
        // Tolak dari server bila cabang masih memiliki data turunan:
        // tanpa penjaga ini, foreign key cascadeOnDelete akan ikut
        // menghapus menu, kuota, promo, reservasi, dan akun pengguna.
        $blockers = DeletionGuard::branchBlockers($branch);

        if ($blockers !== []) {
            return redirect()->back()->with('error', DeletionGuard::branchMessage($blockers));
        }

        $branch->delete();

        return redirect()
            ->route('admin.branches.index')
            ->with('success', 'Cabang berhasil dihapus.');
    }
}
