<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaymentSettingsRequest;
use App\Services\Payment\PaymentSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PaymentSettingsController extends Controller
{
    public function __construct(private readonly PaymentSettingsService $settings) {}

    public function edit(): View
    {
        abort_unless(request()->user()?->isOwner() === true, 403, 'Pengaturan pembayaran hanya dapat diakses oleh owner.');

        return view('admin.payments.settings', [
            'role' => 'owner',
            'userName' => request()->user()->name,
            'branchName' => 'Semua cabang',
            'settings' => $this->settings->all(),
        ]);
    }

    public function update(PaymentSettingsRequest $request): RedirectResponse
    {
        abort_unless($request->user()?->isOwner() === true, 403, 'Pengaturan pembayaran hanya dapat diakses oleh owner.');
        $this->settings->update($request->settings());

        return redirect()
            ->route('admin.payment-settings.edit')
            ->with('success', 'Konfigurasi acuan DP berhasil diperbarui.');
    }
}
