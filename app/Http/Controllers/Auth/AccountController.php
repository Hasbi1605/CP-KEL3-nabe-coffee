<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ConfirmPasswordRequest;
use App\Services\Auth\AccountService;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function edit(Request $request): View
    {
        return view('admin.account.edit', ['user' => $request->user()]);
    }

    public function updatePassword(ChangePasswordRequest $request, AccountService $accounts): RedirectResponse
    {
        // Hancurkan id sesi lama, lalu pertahankan hanya sesi yang baru.
        $request->session()->regenerate(true);
        $accounts->changeOwnPassword($request->user(), $request->validated('password'), $request->session()->getId());

        return redirect()->route('admin.account.edit')
            ->with('success', 'Kata sandi diganti. Perangkat lain sudah dikeluarkan.');
    }

    public function regenerateRecoveryCodes(ConfirmPasswordRequest $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $codes = $twoFactor->generateRecoveryCodes();
        $request->user()->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return redirect()->route('admin.account.edit')->with('recovery_codes', $codes);
    }
}
