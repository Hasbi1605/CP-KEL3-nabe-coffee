<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EventBookingRequest;
use App\Http\Requests\Admin\InquiryUpdateRequest;
use App\Models\Inquiry;
use App\Services\Inquiry\EventBookingService;
use App\Services\Notifications\SubmissionCustomerNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InquiryController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Inquiry::class);
        $user = $request->user();

        // Partnership hanya untuk Owner, jadi Admin Cabang selalu di tab Proposal.
        $types = $user->isOwner() ? InquiryType::cases() : [InquiryType::Proposal];
        $type = InquiryType::tryFrom((string) $request->query('type'));
        $type = in_array($type, $types, true) ? $type : $types[0];
        $status = InquiryStatus::tryFrom((string) $request->query('status'));

        return view('admin.inquiries.index', [
            'types' => $types,
            'type' => $type,
            'status' => $status,
            'statuses' => InquiryStatus::cases(),
            'newCounts' => Inquiry::query()->visibleTo($user)->where('status', InquiryStatus::New)
                ->toBase()->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
            'inquiries' => Inquiry::query()->visibleTo($user)->with('branch')
                ->where('type', $type)
                ->when($status, fn ($query) => $query->where('status', $status))
                ->latest()->latest('id')
                ->paginate(15)->withQueryString(),
        ]);
    }

    public function show(Inquiry $inquiry, EventBookingService $events): View
    {
        Gate::authorize('view', $inquiry);

        return view('admin.inquiries.show', [
            'inquiry' => $inquiry->load('branch'),
            'statuses' => InquiryStatus::cases(),
            'booked' => $inquiry->activeReservations()->get(),
            'sessions' => $events->canBook($inquiry) ? $events->sessions($inquiry) : null,
        ]);
    }

    /** Pesankan tempat untuk acara yang proposalnya disetujui. */
    public function book(
        EventBookingRequest $request,
        Inquiry $inquiry,
        EventBookingService $events,
        SubmissionCustomerNotifier $customerNotifier,
    ): RedirectResponse {
        $slotIds = array_map('intval', $request->validated('slots'));
        $count = $events->book($inquiry, $slotIds);
        $bookedSessions = $inquiry->activeReservations()
            ->whereIn('capacity_slot_id', $slotIds)
            ->with(['branch', 'capacitySlot'])
            ->get();
        $customerNotifier->sendEventBooked($inquiry, $bookedSessions);

        return redirect()->route('admin.inquiries.show', $inquiry)->withFragment('tempat-acara')
            ->with('status', $count.' sesi dipesan dan masuk ke menu Reservasi.');
    }

    public function update(
        InquiryUpdateRequest $request,
        Inquiry $inquiry,
        SubmissionCustomerNotifier $customerNotifier,
    ): RedirectResponse {
        $previousStatus = $inquiry->status->value;
        $inquiry->update($request->validated());
        $customerNotifier->sendStatusUpdated($inquiry->refresh(), $previousStatus);

        return redirect()->route('admin.inquiries.show', $inquiry)->with('status', 'Pengajuan diperbarui.');
    }

    public function attachment(Inquiry $inquiry): StreamedResponse
    {
        Gate::authorize('view', $inquiry);
        abort_unless($inquiry->attachment && Storage::disk('local')->exists($inquiry->attachment), 404);

        return Storage::disk('local')->download($inquiry->attachment, $inquiry->code.'.pdf');
    }

    public function destroy(Inquiry $inquiry): RedirectResponse
    {
        Gate::authorize('delete', $inquiry);
        $inquiry->notificationLogs()->delete();
        $inquiry->delete();

        if ($inquiry->attachment) {
            Storage::disk('local')->delete($inquiry->attachment);
        }

        return redirect()->route('admin.inquiries.index', ['type' => $inquiry->type->value])
            ->with('status', 'Pengajuan '.$inquiry->code.' dihapus.');
    }
}
