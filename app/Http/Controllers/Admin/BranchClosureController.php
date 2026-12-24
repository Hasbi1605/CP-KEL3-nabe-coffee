<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BranchClosureRequest;
use App\Models\Branch;
use App\Models\BranchClosure;
use App\Services\Reservation\AffectedReservations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BranchClosureController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', BranchClosure::class);

        $user = $request->user();
        $closures = BranchClosure::query()
            ->with('branch')
            ->when(! $user->isOwner(), fn ($query) => $query->where('branch_id', $user->branch_id))
            ->whereDate('date_to', '>=', today())
            ->orderBy('date_from')
            ->orderBy('branch_id')
            ->get();

        return view('admin.closures.index', [
            'closures' => $closures,
            'affected' => AffectedReservations::forClosures($closures),
            'branches' => $user->isOwner() ? Branch::query()->orderBy('name')->get() : collect(),
            'canPickBranch' => $user->isOwner(),
            'maxDays' => BranchClosureRequest::MAX_DAYS,
        ]);
    }

    public function store(BranchClosureRequest $request): RedirectResponse
    {
        $closure = BranchClosure::create($request->validated() + ['created_by' => $request->user()->id]);
        $reservations = AffectedReservations::forClosures(collect([$closure]))[$closure->id];

        $redirect = redirect()
            ->route('admin.closures.index')
            ->with('success', "{$closure->branch->name} ditutup untuk {$closure->periodLabel()}.");

        return $reservations->isEmpty() ? $redirect : $redirect->with('affected_reservations', AffectedReservations::notice(
            "Ada {$reservations->count()} reservasi aktif pada tanggal tutup. Hubungi pelanggannya, reservasi tidak dibatalkan otomatis.",
            $reservations,
        ));
    }

    public function destroy(BranchClosure $closure): RedirectResponse
    {
        Gate::authorize('delete', $closure);

        $closure->delete();

        return redirect()
            ->route('admin.closures.index')
            ->with('success', "{$closure->branch->name} dibuka lagi untuk {$closure->periodLabel()}.");
    }
}
