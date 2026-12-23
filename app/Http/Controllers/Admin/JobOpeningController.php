<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\JobOpeningRequest;
use App\Models\Branch;
use App\Models\JobOpening;
use App\Services\Career\OpeningTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class JobOpeningController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', JobOpening::class);
        $status = JobStatus::tryFrom((string) $request->query('status'));

        return view('admin.openings.index', [
            'status' => $status,
            'statuses' => JobStatus::cases(),
            'openings' => JobOpening::query()->visibleTo($request->user())->with('branch')
                ->withCount(['applications', 'applications as new_applications_count' => fn ($query) => $query->where('status', ApplicationStatus::New)])
                ->when($status, fn ($query) => $query->where('status', $status))
                ->latest()->latest('id')
                ->paginate(15)->withQueryString(),
        ]);
    }

    /** Formulir baru bisa dimulai kosong, dari template posisi, atau dari lowongan lama. */
    public function create(Request $request): View
    {
        Gate::authorize('create', JobOpening::class);

        $source = $request->integer('copy')
            ? JobOpening::query()->visibleTo($request->user())->findOrFail($request->integer('copy'))
                ->only(['branch_id', 'title', 'type', 'summary', 'description', 'questions'])
            : OpeningTemplates::find((string) $request->query('template'));

        return view('admin.openings.create', [
            'opening' => new JobOpening($source ?? []),
            'templates' => OpeningTemplates::names(),
            'template' => (string) $request->query('template'),
            'copy' => $request->integer('copy'),
            'previous' => JobOpening::query()->visibleTo($request->user())->with('branch')->latest()->limit(30)->get(),
            ...$this->formData($request),
        ]);
    }

    public function store(JobOpeningRequest $request): RedirectResponse
    {
        $opening = JobOpening::create($request->validated());

        return redirect()->route('admin.openings.edit', $opening)->with('status', 'Lowongan disimpan.');
    }

    public function edit(Request $request, JobOpening $opening): View
    {
        Gate::authorize('update', $opening);

        return view('admin.openings.edit', ['opening' => $opening->loadCount('applications'), ...$this->formData($request)]);
    }

    public function update(JobOpeningRequest $request, JobOpening $opening): RedirectResponse
    {
        $opening->update($request->validated());

        return redirect()->route('admin.openings.edit', $opening)->with('status', 'Lowongan diperbarui.');
    }

    public function preview(JobOpening $opening): View
    {
        Gate::authorize('view', $opening);

        return view('career.show', ['opening' => $opening->load('branch'), 'preview' => true]);
    }

    public function destroy(JobOpening $opening): RedirectResponse
    {
        Gate::authorize('delete', $opening);

        if ($opening->applications()->exists()) {
            return back()->with('error', 'Lowongan ini sudah punya pelamar, jadi tidak bisa dihapus. Ubah statusnya menjadi Ditutup.');
        }

        $opening->delete();

        return redirect()->route('admin.openings.index')->with('status', 'Lowongan dihapus.');
    }

    /** @return array<string, mixed> */
    private function formData(Request $request): array
    {
        return [
            'statuses' => JobStatus::cases(),
            'branches' => $request->user()->isOwner() ? Branch::query()->orderBy('id')->get(['id', 'name']) : collect(),
        ];
    }
}
