<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $branchId = $this->parseBranchFilter($request->query('branch_id'));
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $search = mb_substr($search, 0, 100);
        $role = in_array($request->query('role'), ['owner', 'branch_admin'], true)
            ? (string) $request->query('role')
            : null;

        $users = User::query()->with('branch')
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->when($role !== null, fn ($query) => $query->where('role', $role))
            ->when($search !== '', function ($query) use ($search) {
                // Grup OR wajib dibungkus agar pencarian email/nama tidak
                // menembus filter cabang dan peran (presedens AND/OR SQL).
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $branches = Branch::query()->orderBy('name')->get();

        $hasFilter = $branchId !== null || $search !== '' || $role !== null;

        return view('admin.users.index', compact(
            'users', 'branches', 'branchId', 'search', 'hasFilter', 'role'
        ));
    }

    private function parseBranchFilter(mixed $input): ?int
    {
        if (is_numeric($input) && (int) $input > 0) {
            return (int) $input;
        }

        return null;
    }
}
