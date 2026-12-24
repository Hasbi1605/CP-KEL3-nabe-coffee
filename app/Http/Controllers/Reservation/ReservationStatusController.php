<?php

namespace App\Http\Controllers\Reservation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reservation\CustomerReservationRescheduleRequest;
use App\Http\Requests\Reservation\ReservationLookupRequest;
use App\Services\Reservation\ReservationStatusService;
use App\Services\SubmissionStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReservationStatusController extends Controller
{
    private const SESSION_KEYS = ['verified_reservation_id', 'verified_reservation_code', 'verified_submission'];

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

        if ($this->submissionService->handles((string) $validated['reservation_code'])) {
            return $this->lookupSubmission($request);
        }

        $request->session()->forget('verified_submission');
        $reservation = $this->statusService->findVerified(
            (string) $validated['reservation_code'],
            (string) $validated['phone'],
        );

        if ($reservation === null) {
            $request->session()->forget(['verified_reservation_id', 'verified_reservation_code']);

            return redirect()
                ->route('reservation.status')
                ->withInput($request->only('reservation_code', 'phone'))
                ->with('lookup_error', 'Data reservasi tidak ditemukan. Periksa kembali kode reservasi dan nomor WhatsApp Anda.');
        }

        $request->session()->put([
            'verified_reservation_id' => $reservation->id,
            'verified_reservation_code' => $reservation->reservation_code,
        ]);

        return redirect()->route('reservation.status');
    }

    private function lookupSubmission(ReservationLookupRequest $request): RedirectResponse
    {
        $record = $this->submissionService->findVerified(
            (string) $request->validated('reservation_code'),
            (string) $request->validated('phone'),
        );
        $request->session()->forget(self::SESSION_KEYS);

        if ($record === null) {
            return redirect()
                ->route('reservation.status')
                ->withInput($request->only('reservation_code', 'phone'))
                ->with('lookup_error', 'Data tidak ditemukan. Periksa kembali kode dan nomor WhatsApp Anda.');
        }

        $request->session()->put('verified_submission', ['id' => $record->id, 'code' => $record->code]);

        return redirect()->route('reservation.status');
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
