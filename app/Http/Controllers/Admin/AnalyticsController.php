<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AnalyticsFilterRequest;
use App\Services\Admin\AnalyticsDashboardService;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function index(AnalyticsFilterRequest $request, AnalyticsDashboardService $analytics): View
    {
        $user = $request->user();
        abort_unless($user?->isOwner() === true, 403, 'Halaman ini hanya dapat diakses oleh owner.');

        $branchId = $request->branchId();
        $periodDays = $request->periodDays();
        $heatmapDate = $request->heatmapDate();

        $dashboard = $analytics->build($branchId, $periodDays, $heatmapDate);

        return view('admin.analytics', array_merge($dashboard, [
            'role' => 'owner',
            'userName' => $user->name,
            'branchName' => $dashboard['selectedBranch']?->name ?? 'Semua cabang',
            'branchId' => $branchId,
            'periodDays' => $periodDays,
            'heatmapDate' => $heatmapDate,
        ]));
    }
}
