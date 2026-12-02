<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AnalyticsDashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Tampilkan ringkasan operasional utama untuk Owner atau Admin Cabang.
     */
    public function index(Request $request, AnalyticsDashboardService $analytics): View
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

        return view('admin.dashboard', array_merge($overview, [
            'role' => $role,
            'userName' => $user?->name,
            'branchName' => $user?->isOwner()
                ? 'Semua cabang'
                : ($user?->branch?->name ?? 'Cabang belum terhubung'),
        ]));
    }
}
