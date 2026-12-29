<?php

namespace App\Http\Controllers\Reservation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reservation\CustomerReservationRescheduleRequest;
use App\Http\Requests\Reservation\ReservationLookupRequest;
use App\Services\Reservation\ReservationStatusService;
use App\Services\SubmissionStatusService;
use App\Services\WhatsApp\WaMeLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class ReservationStatusController extends Controller
{
    private const SESSION_KEYS = ['verified_reservation_id', 'verified_reservation_code', 'verified_submission'];

    private const MAX_PHONE_LOOKUP_FAILURES = 5;

    private const PHONE_LOOKUP_DECAY_SECONDS = 900;

    public function __construct(
        private readonly ReservationStatusService $statusService,
        private readonly SubmissionStatusService $submissionService,
    ) {}

    public function index(Request $request): View
    {
        $reservation = $this->statusService->findVerifiedFromSession(
            $request->session()->get('verified_reservation_id'),
            $request->session()->get('verified_reservation_code'),
        );

        if ($reservation === null && $request->session()->has('verified_reservation_id')) {
            $request->session()->forget(['verified_reservation_id', 'verified_reservation_code']);
        }

        $submission = $this->submissionService->findFromSession($request->session()->get('verified_submission'));

        if ($submission === null) {
            $request->session()->forget('verified_submission');
        }

        return view('reservations.status', [
            'submission' => $submission,
            'summary' => $submission !== null ? $this->submissionService->summary($submission) : null,
            'reservation' => $reservation,
            'upcomingSlots' => $reservation !== null ? $this->statusService->upcomingBranchSlots($reservation) : collect(),
            'adminWhatsappUrl' => $reservation !== null ? $this->statusService->adminWhatsappUrl($reservation) : null,
            'paymentSummary' => $reservation !== null ? $this->statusService->paymentSummary($reservation) : null,
        ]);
    }

    public function lookup(ReservationLookupRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $phoneKey = $this->phoneLookupThrottleKey((string) $validated['phone']);

        if ($phoneKey !== null && RateLimiter::tooManyAttempts($phoneKey, self::MAX_PHONE_LOOKUP_FAILURES)) {
            $request->session()->forget(self::SESSION_KEYS);

            return redirect()
                ->route('reservation.status')
                ->withInput($request->only('reservation_code', 'phone'))
                ->with('lookup_error', 'Terlalu banyak percobaan pencarian untuk nomor ini. Coba lagi dalam beberapa menit.');
        }

        if ($this->submissionService->handles((string) $validated['reservation_code'])) {
            return $this->lookupSubmission($request, $phoneKey);
        }

        $request->session()->forget('verified_submission');
        $reservation = $this->statusService->findVerified(
            (string) $validated['reservation_code'],
            (string) $validated['phone'],
        );

        if ($reservation === null) {
            if ($phoneKey !== null) {
                RateLimiter::hit($phoneKey, self::PHONE_LOOKUP_DECAY_SECONDS);
            }

            $request->session()->forget(['verified_reservation_id', 'verified_reservation_code']);

            return redirect()
                ->route('reservation.status')
                ->withInput($request->only('reservation_code', 'phone'))
                ->with('lookup_error', 'Data reservasi tidak ditemukan. Periksa kembali kode reservasi dan nomor WhatsApp Anda.');
        }

        if ($phoneKey !== null) {
            RateLimiter::clear($phoneKey);
        }

        $request->session()->put([
            'verified_reservation_id' => $reservation->id,
            'verified_reservation_code' => $reservation->reservation_code,
        ]);

        return redirect()->route('reservation.status');
    }

    private function lookupSubmission(ReservationLookupRequest $request, ?string $phoneKey = null): RedirectResponse
    {
        $record = $this->submissionService->findVerified(
            (string) $request->validated('reservation_code'),
            (string) $request->validated('phone'),
        );
        $request->session()->forget(self::SESSION_KEYS);

        if ($record === null) {
            if ($phoneKey !== null) {
                RateLimiter::hit($phoneKey, self::PHONE_LOOKUP_DECAY_SECONDS);
            }

            return redirect()
                ->route('reservation.status')
                ->withInput($request->only('reservation_code', 'phone'))
                ->with('lookup_error', 'Data tidak ditemukan. Periksa kembali kode dan nomor WhatsApp Anda.');
        }

        if ($phoneKey !== null) {
            RateLimiter::clear($phoneKey);
        }

        $request->session()->put('verified_submission', ['id' => $record->id, 'code' => $record->code]);

        return redirect()->route('reservation.status');
    }

    private function phoneLookupThrottleKey(string $phone): ?string
    {
        $normalized = WaMeLink::normalizePhone($phone);

        if ($normalized === '') {
            return null;
        }

        return 'status-lookup-phone|'.hash('sha256', $normalized);
    }

    public function reschedule(CustomerReservationRescheduleRequest $request): RedirectResponse
    {
        $reservation = $this->statusService->findVerifiedFromSession(
            $request->session()->get('verified_reservation_id'),
            $request->session()->get('verified_reservation_code'),
        );

        if ($reservation === null) {
            $request->session()->forget(['verified_reservation_id', 'verified_reservation_code']);

            return redirect()
                ->route('reservation.status')
                ->with('lookup_error', 'Sesi verifikasi reservasi telah berakhir. Silakan cek ulang kode reservasi dan nomor WhatsApp Anda.');
        }

        $targetSlot = $request->resolveTargetSlot($reservation);

        if ($targetSlot === null) {
            return redirect()
                ->route('reservation.status')
                ->withErrors(['capacity_slot_id' => 'Slot kuota untuk tanggal dan jam tersebut tidak tersedia di cabang ini.']);
        }

        $result = $this->statusService->reschedule($reservation, $targetSlot);

        if (! $result['ok']) {
            return redirect()
                ->route('reservation.status')
                ->withErrors(['capacity_slot_id' => $result['message']])
                ->with('slot_alternatives', $result['alternatives']);
        }

        return redirect()
            ->route('reservation.status')
            ->with('status_success', $result['message']);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $reservation = $this->statusService->findVerifiedFromSession(
            $request->session()->get('verified_reservation_id'),
            $request->session()->get('verified_reservation_code'),
        );

        if ($reservation === null) {
            $request->session()->forget(['verified_reservation_id', 'verified_reservation_code']);

            return redirect()
                ->route('reservation.status')
                ->with('lookup_error', 'Sesi verifikasi reservasi telah berakhir. Silakan cek ulang kode reservasi dan nomor WhatsApp Anda.');
        }

        if (! $this->statusService->cancel($reservation)) {
            return redirect()
                ->route('reservation.status')
                ->with('status_error', $reservation->hasStarted()
                    ? ReservationStatusService::STARTED_MESSAGE
                    : 'Reservasi dengan status '.$reservation->status->label().' tidak dapat dibatalkan.');
        }

        return redirect()
            ->route('reservation.status')
            ->with('status_success', 'Reservasi berhasil dibatalkan. Kuota pada slot tersebut telah dilepaskan.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEYS);

        return redirect()->route('reservation.status');
    }
}
