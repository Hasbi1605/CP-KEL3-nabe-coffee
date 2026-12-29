<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\JobApplicationUpdateRequest;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Services\Notifications\SubmissionCustomerNotifier;
use App\Services\Security\SecurityAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JobApplicationController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', JobApplication::class);
        $user = $request->user();
        $status = ApplicationStatus::tryFrom((string) $request->query('status'));
        $openingId = $request->integer('opening') ?: null;

        return view('admin.applications.index', [
            'status' => $status,
            'statuses' => ApplicationStatus::cases(),
            'openingId' => $openingId,
            'openings' => JobOpening::query()->visibleTo($user)->with('branch')->latest()->get(),
            'applications' => JobApplication::query()->visibleTo($user)->with('opening.branch')
                ->when($status, fn ($query) => $query->where('status', $status))
                ->when($openingId, fn ($query) => $query->where('job_opening_id', $openingId))
                ->latest()->latest('id')
                ->paginate(15)->withQueryString(),
        ]);
    }

    public function show(JobApplication $application): View
    {
        Gate::authorize('view', $application);

        return view('admin.applications.show', [
            'application' => $application->load('opening.branch'),
            'statuses' => ApplicationStatus::cases(),
        ]);
    }

    public function update(
        JobApplicationUpdateRequest $request,
        JobApplication $application,
        SubmissionCustomerNotifier $customerNotifier,
    ): RedirectResponse {
        $previousStatus = $application->status->value;
        $application->update($request->validated());
        $customerNotifier->sendStatusUpdated($application->refresh(), $previousStatus);

        return redirect()->route('admin.applications.show', $application)->with('status', 'Lamaran diperbarui.');
    }

    public function cv(JobApplication $application): StreamedResponse
    {
        Gate::authorize('view', $application);
        abort_unless(Storage::disk('local')->exists($application->cv), 404);

        return Storage::disk('local')->download($application->cv, 'CV '.Str::slug($application->name, ' ').' '.$application->code.'.pdf');
    }

    public function destroy(Request $request, JobApplication $application, SecurityAuditLogger $audit): RedirectResponse
    {
        Gate::authorize('delete', $application);
        $code = $application->code;
        $openingId = $application->job_opening_id;
        $application->notificationLogs()->delete();
        $application->delete();
        Storage::disk('local')->delete($application->cv);

        $audit->record('admin.application_deleted', [
            'application_code' => $code,
            'job_opening_id' => $openingId,
        ], level: 'warning', actor: $request->user(), request: $request);

        return redirect()->route('admin.applications.index')->with('status', 'Lamaran dihapus.');
    }
}
