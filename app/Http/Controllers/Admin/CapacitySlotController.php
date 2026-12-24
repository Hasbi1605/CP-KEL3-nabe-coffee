<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CapacitySlotRequest;
use App\Http\Requests\Admin\ExtendQuotaRequest;
use App\Models\Branch;
use App\Models\CapacitySlot;
use App\Services\DeletionGuard;
use App\Services\QuotaExtensionService;
use App\Services\QuotaService;
use Carbon\CarbonPeriod;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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

        // Tanpa filter tanggal, yang tampil hanya kuota mulai hari ini. Riwayat dibuka lewat ?past=1.
        $showPast = $request->boolean('past');
        $upcomingOnly = ! $showPast && $dateFrom === null && $dateTo === null;

        $slots = CapacitySlot::query()
            ->with('branch')
            ->withCount('reservations')
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->when($upcomingOnly, fn ($query) => $query->whereDate('date', '>=', today()))
            ->when($dateFrom !== null, fn ($query) => $query->whereDate('date', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($query) => $query->whereDate('date', '<=', $dateTo))
            ->orderBy('date')
            ->orderBy('branch_id')
            ->orderBy('start_time')
            ->paginate(15)
            ->withQueryString();

        $branches = Branch::query()->orderBy('name')->get();

        $service = new QuotaService;
        $quota = $service->checkAvailabilityBatch($slots->getCollection());

        $hasFilter = $branchId !== null || $dateFrom !== null || $dateTo !== null || $showPast;

        $maxExtendDate = today()->addDays(QuotaExtensionService::MAX_DAYS)->toDateString();

        return view('admin.capacity-slots.index', compact(
            'slots', 'branches', 'branchId', 'dateFrom', 'dateTo', 'quota', 'hasFilter', 'upcomingOnly', 'maxExtendDate'
        ));
    }

    public function create(): View
    {
        $branches = Branch::query()->orderBy('name')->get();

        return view('admin.capacity-slots.create', compact('branches'));
    }

    public function store(CapacitySlotRequest $request): RedirectResponse
    {
        $data = Arr::except($request->validated(), 'repeat_until');

        if ($request->repeats()) {
            return $this->storeRepeated($data, $request->validated('repeat_until'));
        }

        $slot = CapacitySlot::create($data);

        return redirect()
            ->route('admin.capacity-slots.show', $slot)
            ->with('success', 'Kuota berhasil ditambahkan.');
    }

    /**
     * Buat sesi yang sama untuk setiap hari sampai tanggal akhir. Hari yang sudah
     * punya sesi dengan jam itu dilewati, jadi kuota lama tidak pernah tertimpa.
     *
     * @param  array<string, mixed>  $data
     */
    private function storeRepeated(array $data, string $until): RedirectResponse
    {
        [$created, $skipped] = DB::transaction(function () use ($data, $until): array {
            $existing = CapacitySlot::query()
                ->where('branch_id', $data['branch_id'])
                ->whereBetween(DB::raw('DATE(date)'), [$data['date'], $until])
                ->whereRaw('TIME(start_time) = ?', [$data['start_time']])
                ->whereRaw('TIME(end_time) = ?', [$data['end_time']])
                ->pluck('date')
                ->map(fn ($date): string => $date->toDateString())
                ->flip();

            $created = 0;
            foreach (CarbonPeriod::create($data['date'], $until) as $day) {
                if (! $existing->has($day->toDateString())) {
                    CapacitySlot::create(['date' => $day->toDateString()] + $data);
                    $created++;
                }
            }

            return [$created, $existing->count()];
        });

        return redirect()
            ->route('admin.capacity-slots.index', ['branch_id' => $data['branch_id'], 'date_from' => $data['date'], 'date_to' => $until])
            ->with($created > 0 ? 'success' : 'error', $created > 0
                ? "{$created} sesi kuota berhasil dibuat.".($skipped > 0 ? " {$skipped} tanggal dilewati karena sudah ada." : '')
                : 'Semua tanggal pada rentang ini sudah punya sesi dengan jam yang sama.');
    }

    public function extend(ExtendQuotaRequest $request, QuotaExtensionService $extension): RedirectResponse
    {
        $result = $extension->extend($request->integer('branch_id') ?: null, $request->validated('until'));

        $warnings = array_filter([
            $result['without_pattern'] === [] ? null : 'Belum ada jadwal untuk disalin di '.implode(', ', $result['without_pattern']).'. Tambahkan kuota cabang itu dulu.',
            $result['with_gaps'] === [] ? null : 'Ada hari yang dilewati di '.implode(', ', $result['with_gaps']).' karena hari itu tidak punya jadwal dalam 4 minggu terakhir.',
        ]);

        $redirect = redirect()->route('admin.capacity-slots.index');

        if ($result['created'] > 0) {
            $redirect->with('success', "{$result['created']} sesi kuota berhasil dibuat.");
        } elseif ($warnings === []) {
            $warnings = ['Tidak ada sesi baru. Kuota sudah sampai tanggal itu.'];
        }

        return $warnings === [] ? $redirect : $redirect->with('error', implode(' ', $warnings));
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
