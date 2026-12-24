<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Models\CapacitySlot;
use App\Models\Reservation;
use App\Services\Admin\AnalyticsDashboardService;
use App\Services\QuotaExtensionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Tampilkan ringkasan operasional utama untuk Owner atau Admin Cabang.
     */
    public function index(Request $request, AnalyticsDashboardService $analytics, QuotaExtensionService $extension): View
    {
        $user = $request->user();

        // Mode dashboard mengikuti akun yang benar-benar login, bukan query
        // string, agar Admin Cabang tidak melihat menu pusat milik Owner.
        $isBranchAdmin = $user?->isBranchAdmin() === true;
        $role = $isBranchAdmin ? 'branch' : 'owner';

        $overview = $analytics->buildOperationalOverview(
            branchId: $isBranchAdmin ? $user?->branch_id : null,
            scopeToSingleBranch: $isBranchAdmin,
        );

        $reservations = fn () => Reservation::query()
            ->with(['branch', 'customer', 'capacitySlot'])
            ->when($isBranchAdmin, fn ($query) => $query->where('branch_id', $user?->branch_id))
            ->orderBy('reservation_date')
            ->orderBy(CapacitySlot::select('start_time')->whereColumn('capacity_slots.id', 'reservations.capacity_slot_id'))
            ->orderBy('id');

        return view('admin.dashboard', array_merge($overview, [
            'todo' => $reservations()->needsAction()->limit(6)->get(),
            'todayVisits' => $reservations()->whereDate('reservation_date', today())
                ->where('status', ReservationStatus::Confirmed)->limit(8)->get(),
            'runningOut' => $user?->isOwner() ? $extension->branchesRunningOut() : collect(),
            'role' => $role,
            'userName' => $user?->name,
            'branchName' => $user?->isOwner()
                ? 'Semua cabang'
                : ($user?->branch?->name ?? 'Cabang belum terhubung'),
        ]));
    }
}
