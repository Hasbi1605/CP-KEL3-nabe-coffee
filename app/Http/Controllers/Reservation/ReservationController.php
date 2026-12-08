<?php

namespace App\Http\Controllers\Reservation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reservation\StoreReservationRequest;
use App\Models\Branch;
use App\Services\Menu\MenuCatalogService;
use App\Services\Reservation\Contracts\ReservationCreatorInterface;
use App\Services\Reservation\Contracts\SlotAlternativeServiceInterface;
use App\Services\Reservation\Contracts\SlotAvailabilityServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReservationController extends Controller
{
    public function __construct(
        private SlotAvailabilityServiceInterface $slotAvailability,
        private SlotAlternativeServiceInterface $slotAlternatives,
        private ReservationCreatorInterface $reservationCreator,
        private MenuCatalogService $menuCatalog,
    ) {}

    public function create(Request $request): View
    {
        $branches = Branch::query()->orderBy('id')->get();
        $requestedBranch = $request->query('branch');
        $selectedBranchId = null;

        if ($branches->isNotEmpty()) {
            $oldBranchId = old('branch_id');
            if ($oldBranchId && $branches->contains('id', (int) $oldBranchId)) {
                $selectedBranchId = (int) $oldBranchId;
            } elseif ($requestedBranch !== null) {
                $matched = $branches->first(function (Branch $branch) use ($requestedBranch): bool {
                    return (string) $branch->id === (string) $requestedBranch
                        || str_contains(strtolower($branch->name), strtolower((string) $requestedBranch));
                });
                $selectedBranchId = $matched?->id ?? $branches->first()->id;
            } else {
                $selectedBranchId = $branches->first()->id;
            }
        }

        $initialDate = (string) old('reservation_date', now()->toDateString());
        $initialGuests = max(1, (int) old('guests', 2));
        $initialSlots = $selectedBranchId
            ? $this->slotAvailability->getSlotsForDate($selectedBranchId, $initialDate, $initialGuests)
            : [];

        $ticket = null;
        if ((int) $request->query('step') === 6 && session()->has('reservation_ticket')) {
            $ticket = session('reservation_ticket');
        }

        $initialStep = $this->resolveInitialStep($request, $ticket !== null);

        $branchPayload = $branches->map(fn (Branch $branch): array => [
            'id' => $branch->id,
            'name' => $branch->name,
            'address' => $branch->address,
            'hours' => $this->formatHours($branch->opens_at, $branch->closes_at),
            'admin_whatsapp' => $branch->admin_whatsapp,
        ])->values()->all();

        $menusByBranch = $this->menuCatalog
            ->catalog()
            ->groupBy('branch_id')
            ->map(fn ($items) => $items->values()->all())
            ->all();

        return view('reservations.create', [
            'branches' => $branches,
            'branchPayload' => $branchPayload,
            'menusByBranch' => $menusByBranch,
            'selectedBranchId' => $selectedBranchId,
            'initialDate' => $initialDate,
            'initialGuests' => $initialGuests,
            'initialSlots' => $initialSlots,
            'initialStep' => $initialStep,
            'ticket' => $ticket,
        ]);
    }

    public function slots(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'date' => ['required', 'date'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:200'],
            'selected_time' => ['nullable', 'string', 'max:10'],
        ], [
            'branch_id.required' => 'Cabang wajib dipilih.',
            'branch_id.exists' => 'Cabang tidak ditemukan.',
            'date.required' => 'Tanggal kunjungan wajib diisi.',
            'date.date' => 'Format tanggal tidak valid.',
        ]);

        $branchId = (int) $validated['branch_id'];
        $date = (string) $validated['date'];
        $guests = (int) ($validated['guests'] ?? 1);
        $selectedTime = $validated['selected_time'] ?? null;

        $slots = $this->slotAvailability->getSlotsForDate($branchId, $date, $guests);

        $selectedSlot = null;
        if ($selectedTime !== null && trim($selectedTime) !== '') {
            $normalized = substr(str_replace('.', ':', trim($selectedTime)), 0, 5);
            $selectedSlot = collect($slots)->firstWhere('time', $normalized)
                ?? $this->slotAvailability->checkSlotAvailability($branchId, $date, $selectedTime, $guests);
        } else {
            $selectedSlot = $slots[0] ?? null;
        }

        $isFull = $selectedSlot ? ! $selectedSlot['is_available'] : false;
        $alternatives = $isFull && $selectedSlot
            ? $this->slotAlternatives->getAlternatives($branchId, $date, $selectedSlot['time'], $guests)
            : [];

        return response()->json([
            'branch_id' => $branchId,
            'date' => $date,
            'guests' => $guests,
            'slots' => $slots,
            'is_full' => $isFull,
            'alternatives' => $alternatives,
        ]);
    }

    public function store(StoreReservationRequest $request): RedirectResponse
    {
        $ticket = $this->reservationCreator->createPending($request->validated());

        return redirect()
            ->route('reservation.create', ['step' => 6])
            ->with('reservation_ticket', $ticket);
    }

    private function resolveInitialStep(Request $request, bool $hasTicket): int
    {
        if ($hasTicket) {
            return 6;
        }

        $errors = session('errors');
        if ($errors) {
            if ($errors->hasAny(['branch_id'])) {
                return 1;
            }
            if ($errors->hasAny(['reservation_date', 'reservation_time', 'guests'])) {
                return 2;
            }
            if ($errors->hasAny(['preorder_pathway', 'preorder_items', 'preorder_items.*'])) {
                return 3;
            }
            if ($errors->hasAny(['event_purpose', 'facilities', 'facilities.*', 'notes'])) {
                return 4;
            }
            if ($errors->hasAny(['customer_name', 'customer_phone', 'customer_email', 'payment_scheme'])) {
                return 5;
            }
        }

        $requestedStep = (int) $request->query('step', 1);

        return max(1, min(5, $requestedStep));
    }

    private function formatHours(?string $opensAt, ?string $closesAt): string
    {
        return Branch::formatOperatingHours($opensAt, $closesAt) ?? '07.00–00.00';
    }
}
