<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\Branch;
use App\Models\User;
use App\Services\Auth\AccountService;
use App\Services\Security\SecurityAuditLogger;
use Illuminate\Http\RedirectResponse;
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

    public function create(): View
    {
        return view('admin.users.create', ['branches' => Branch::query()->orderBy('name')->get()]);
    }

    public function store(UserRequest $request, AccountService $accounts, SecurityAuditLogger $audit): RedirectResponse
    {
        [$user, $password] = $accounts->create($request->validated());
        $audit->record('admin.user_created', [
            'target_user_id' => $user->id,
            'target_email' => $user->email,
            'target_role' => $user->role->value,
            'target_branch_id' => $user->branch_id,
        ], actor: $request->user(), request: $request);

        return $this->showPassword($user, $password, "Akun {$user->email} dibuat.");
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', [
            'user' => $user,
            'branches' => Branch::query()->orderBy('name')->get(),
        ]);
    }

    public function update(UserRequest $request, User $user, AccountService $accounts, SecurityAuditLogger $audit): RedirectResponse
    {
        $previousEmail = $user->email;
        $previousRole = $user->role->value;
        $previousBranchId = $user->branch_id;

        $accounts->update($request->user(), $user, $request->validated());
        $updated = $user->fresh();
        $audit->record('admin.user_updated', [
            'target_user_id' => $updated->id,
            'previous_email' => $previousEmail,
            'target_email' => $updated->email,
            'previous_role' => $previousRole,
            'new_role' => $updated->role->value,
            'previous_branch_id' => $previousBranchId,
            'new_branch_id' => $updated->branch_id,
        ], actor: $request->user(), request: $request);

        return redirect()->route('admin.users.index')->with('success', 'Perubahan akun disimpan.');
    }

    public function deactivate(Request $request, User $user, AccountService $accounts, SecurityAuditLogger $audit): RedirectResponse
    {
        $accounts->deactivate($request->user(), $user);
        $audit->record('admin.user_deactivated', [
            'target_user_id' => $user->id,
            'target_email' => $user->email,
            'target_role' => $user->role->value,
            'target_branch_id' => $user->branch_id,
        ], level: 'warning', actor: $request->user(), request: $request);

        return redirect()->route('admin.users.index')
            ->with('success', "Akun {$user->email} dinonaktifkan. Pastikan juga mengeluarkan yang bersangkutan dari grup WhatsApp Admin hari ini.");
    }

    public function activate(Request $request, User $user, AccountService $accounts, SecurityAuditLogger $audit): RedirectResponse
    {
        $accounts->activate($user);
        $audit->record('admin.user_activated', [
            'target_user_id' => $user->id,
            'target_email' => $user->email,
        ], actor: $request->user(), request: $request);

        return redirect()->route('admin.users.index')->with('success', "Akun {$user->email} diaktifkan.");
    }

    public function resetPassword(Request $request, User $user, AccountService $accounts, SecurityAuditLogger $audit): RedirectResponse
    {
        $password = $accounts->resetPassword($request->user(), $user);
        $audit->record('admin.user_password_reset', [
            'target_user_id' => $user->id,
            'target_email' => $user->email,
        ], level: 'warning', actor: $request->user(), request: $request);

        return $this->showPassword($user, $password, "Kata sandi {$user->email} direset.");
    }

    /** Sandi sementara hanya lewat flash session: tampil satu kali. */
    private function showPassword(User $user, string $password, string $message): RedirectResponse
    {
        return redirect()->route('admin.users.index')
            ->with('success', $message)
            ->with('temporary_password', ['email' => $user->email, 'password' => $password]);
    }

    private function parseBranchFilter(mixed $input): ?int
    {
        if (is_numeric($input) && (int) $input > 0) {
            return (int) $input;
        }

        return null;
    }
}
