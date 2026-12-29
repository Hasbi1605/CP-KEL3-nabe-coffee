<?php

namespace App\Http\Controllers\Career;

use App\Enums\JobStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Career\StoreApplicationRequest;
use App\Models\Branch;
use App\Models\JobOpening;
use App\Notifications\SubmissionNotificationDispatcher;
use App\Services\Notifications\SubmissionCustomerNotifier;
use App\Services\Seo\StructuredDataBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class CareerController extends Controller
{
    public function index(Request $request, StructuredDataBuilder $structuredData): View
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $branchId = $request->integer('branch') ?: null;
        // '!' dipakai sebagai pelolos karena MySQL dan SQLite membaca garis miring terbalik secara berbeda.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';

        return view('career.index', [
            'search' => $search,
            'branchId' => $branchId,
            'hasOpenings' => JobOpening::query()->accepting()->exists(),
            'branches' => Branch::query()->orderBy('id')->get(['id', 'name']),
            'openings' => JobOpening::query()->accepting()->with('branch')
                ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                    ->whereRaw("title like ? escape '!'", [$like])
                    ->orWhereRaw("summary like ? escape '!'", [$like])))
                // Lowongan untuk semua cabang tetap tampil saat satu cabang dipilih.
                ->when($branchId, fn ($query) => $query->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId)))
                ->latest()->latest('id')->get(),
            'structuredData' => $structuredData->encode($structuredData->breadcrumbGraph('Lowongan Kerja', route('career.index'))),
        ]);
    }

    public function show(JobOpening $opening, StructuredDataBuilder $structuredData): View|Response
    {
        if ($opening->isAccepting()) {
            $opening->load('branch');

            return view('career.show', [
                'opening' => $opening,
                'preview' => false,
                'structuredData' => $structuredData->encode($structuredData->jobPostingGraph($opening)),
            ]);
        }

        abort_if($opening->status === JobStatus::Draft, 404);

        return response()->view('career.closed', [
            'opening' => $opening,
            'others' => JobOpening::query()->accepting()->with('branch')->latest()->latest('id')->limit(6)->get(),
        ], 410)->header('X-Robots-Tag', 'noindex');
    }

    public function store(
        StoreApplicationRequest $request,
        JobOpening $opening,
        SubmissionNotificationDispatcher $notifications,
        SubmissionCustomerNotifier $customerNotifier,
    ): RedirectResponse {
        if (! $opening->isAccepting()) {
            abort_if($opening->status === JobStatus::Draft, 404);

            return redirect()->route('career.show', $opening);
        }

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

        $notifications->dispatch($application);
        $customerNotifier->sendReceived($application);

        return redirect()->to(route('career.show', $opening).'#form')
            ->with('application', ['code' => $application->code, 'name' => $application->name]);
    }
}
