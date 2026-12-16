<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CapacitySlotRequest;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Services\DeletionGuard;
use App\Services\QuotaService;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CapacitySlotController extends Controller
{
    public function index(Request $request): View
    {
        $branchId = $this->parseBranchFilter($request->query('branch_id'));
        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));

        if ($dateFrom !== null && $dateTo !== null && $dateTo < $dateFrom) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $slots = CapacitySlot::query()
            ->with('branch')
            ->withCount('reservations')
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->when($dateFrom !== null, fn ($query) => $query->whereDate('date', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($query) => $query->whereDate('date', '<=', $dateTo))
            ->orderBy('date')
            ->orderBy('start_time')
            ->paginate(15)
            ->withQueryString();

        $branches = Branch::query()->orderBy('name')->get();

        $service = new QuotaService;
        $quota = $service->checkAvailabilityBatch($slots->getCollection());

        $hasFilter = $branchId !== null || $dateFrom !== null || $dateTo !== null;

        return view('admin.capacity-slots.index', compact(
            'slots', 'branches', 'branchId', 'dateFrom', 'dateTo', 'quota', 'hasFilter'
        ));
    }

    public function create(): View
    {
        $branches = Branch::query()->orderBy('name')->get();

        return view('admin.capacity-slots.create', compact('branches'));
    }

    public function store(CapacitySlotRequest $request): RedirectResponse
    {
        $slot = CapacitySlot::create($request->validated());

        return redirect()
            ->route('admin.capacity-slots.show', $slot)
            ->with('success', 'Kuota berhasil ditambahkan.');
    }

    public function show(CapacitySlot $slot): View
    {
        $slot->load('branch')->loadCount('reservations');
        $quota = (new QuotaService)->checkAvailability($slot);

        return view('admin.capacity-slots.show', compact('slot', 'quota'));
    }

    public function edit(CapacitySlot $slot): View
    {
        $branches = Branch::query()->orderBy('name')->get();

        return view('admin.capacity-slots.edit', compact('slot', 'branches'));
    }

    public function update(CapacitySlotRequest $request, CapacitySlot $slot): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($slot, $validated): void {
            $lockedSlot = CapacitySlot::query()->lockForUpdate()->findOrFail($slot->id);
            $bookedGuests = (new QuotaService)->bookedGuests($lockedSlot);

            if ((int) $validated['max_quota'] < $bookedGuests) {
                throw ValidationException::withMessages([
                    'max_quota' => "Kapasitas maksimal tidak boleh lebih kecil dari jumlah tamu yang sudah memesan ({$bookedGuests} tamu).",
                ]);
            }

            $lockedSlot->update($validated);
        });

        return redirect()
            ->route('admin.capacity-slots.show', $slot)
            ->with('success', 'Kuota berhasil diperbarui.');
    }

    public function destroy(CapacitySlot $slot): RedirectResponse
    {
        // Tolak dari server di dalam transaksi agar insert konkuren tidak lolos
        // di antara pengecekan DeletionGuard dan penghapusan parent.
        $blockerMessage = DB::transaction(function () use ($slot): ?string {
            $locked = CapacitySlot::query()->lockForUpdate()->findOrFail($slot->id);
            $blockers = DeletionGuard::slotBlockers($locked);

            if ($blockers !== []) {
                return DeletionGuard::slotMessage($blockers);
            }

            $locked->delete();

            return null;
        });

        if ($blockerMessage !== null) {
            return redirect()->back()->with('error', $blockerMessage);
        }

        return redirect()
            ->route('admin.capacity-slots.index')
            ->with('success', 'Kuota berhasil dihapus.');
    }

    private function parseBranchFilter(mixed $input): ?int
    {
        if (is_numeric($input) && (int) $input > 0) {
            return (int) $input;
        }

        return null;
    }

    private function parseDate(mixed $input): ?string
    {
        if (is_string($input)) {
            $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $input);

            if ($parsed !== false && $parsed->format('Y-m-d') === $input) {
                return $input;
            }
        }

        return null;
    }
}
