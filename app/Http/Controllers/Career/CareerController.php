<?php

namespace App\Http\Controllers\Career;

use App\Http\Controllers\Controller;
use App\Http\Requests\Career\StoreApplicationRequest;
use App\Models\Branch;
use App\Models\JobOpening;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CareerController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $branchId = $request->integer('branch') ?: null;
        $like = '%'.addcslashes($search, '%_\\').'%';

        return view('career.index', [
            'search' => $search,
            'branchId' => $branchId,
            'hasOpenings' => JobOpening::query()->accepting()->exists(),
            'branches' => Branch::query()->orderBy('id')->get(['id', 'name']),
            'openings' => JobOpening::query()->accepting()->with('branch')
                ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                    ->whereRaw("title like ? escape '\\'", [$like])
                    ->orWhereRaw("summary like ? escape '\\'", [$like])))
                // Lowongan untuk semua cabang tetap tampil saat satu cabang dipilih.
                ->when($branchId, fn ($query) => $query->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId)))
                ->latest()->latest('id')->get(),
        ]);
    }

    public function show(JobOpening $opening): View
    {
        abort_unless($opening->isAccepting(), 404);

        return view('career.show', ['opening' => $opening->load('branch'), 'preview' => false]);
    }

    public function store(StoreApplicationRequest $request, JobOpening $opening): RedirectResponse
    {
        abort_unless($opening->isAccepting(), 404);

        // Kolom jebakan untuk bot: pengunjung biasa tidak pernah melihatnya.
        if ($request->filled('website')) {
            return redirect()->route('career.show', $opening);
        }

        $path = $request->file('cv')->store('applications', 'local');

        if ($path === false) {
            return back()->withFragment('lamar')->withErrors(['cv' => 'CV gagal disimpan. Silakan coba lagi.'])->withInput();
        }

        $application = $opening->applications()->create([
            ...$request->safe()->only(['name', 'whatsapp', 'email']),
            'cv' => $path,
            'answers' => $request->answers(),
        ]);

        return redirect()->to(route('career.show', $opening).'#form')
            ->with('application', ['code' => $application->code, 'name' => $application->name]);
    }
}
