<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\TwoFactorService;
use App\Services\Security\SecurityAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TwoFactorResetController extends Controller
{
    public function __construct(private TwoFactorService $twoFactor) {}

    /**
     * Owner me-reset 2FA admin cabang yang kehilangan akses.
     */
    public function __invoke(Request $request, User $user, SecurityAuditLogger $audit): RedirectResponse
    {
        abort_unless($user->isBranchAdmin(), 403, 'Hanya 2FA Admin Cabang yang dapat direset.');

        $this->twoFactor->resetForUser($user);
        $audit->record('admin.user_2fa_reset', [
            'target_user_id' => $user->id,
            'target_email' => $user->email,
            'target_branch_id' => $user->branch_id,
        ], level: 'warning', actor: $request->user(), request: $request);

        return back()->with('status', "2FA untuk {$user->email} telah direset. Pengguna wajib mengaktifkan ulang 2FA pada login berikutnya.");
    }
}
