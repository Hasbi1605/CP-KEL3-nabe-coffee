<?php

namespace App\Http\Controllers\Inquiry;

use App\Enums\InquiryType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inquiry\StoreInquiryRequest;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Notifications\SubmissionNotificationDispatcher;
use App\Services\Notifications\SubmissionCustomerNotifier;
use App\Services\Seo\StructuredDataBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

class InquiryController extends Controller
{
    public function partnership(StructuredDataBuilder $structuredData): View
    {
        return view('inquiries.partnership', [
            'categories' => InquiryType::Partnership->categories(),
            'structuredData' => $structuredData->encode($structuredData->breadcrumbGraph('Partnership', route('partnership.create'))),
        ]);
    }

    public function proposal(StructuredDataBuilder $structuredData): View
    {
        return view('inquiries.proposal', [
            'categories' => array_keys(InquiryType::Proposal->categories()),
            'facilities' => Inquiry::FACILITIES,
            'branches' => Branch::query()->orderBy('id')->get(['id', 'name']),
            'structuredData' => $structuredData->encode($structuredData->breadcrumbGraph('Proposal Acara', route('proposal.create'))),
        ]);
    }

    public function store(
        StoreInquiryRequest $request,
        SubmissionNotificationDispatcher $notifications,
        SubmissionCustomerNotifier $customerNotifier,
    ): RedirectResponse {
        $page = $request->type()->value;

        // Kolom jebakan untuk bot: pengunjung biasa tidak pernah melihatnya.
        if ($request->filled('website')) {
            return redirect()->route($page.'.create');
        }

        $data = $request->safe()->except('attachment');
        $data['type'] = $request->type();

        if ($request->hasFile('attachment')) {
            $path = $request->file('attachment')->store('inquiries', 'local');

            if ($path === false) {
                return back()->withErrors(['attachment' => 'Berkas gagal disimpan. Silakan coba lagi.'])->withInput();
            }

            $data['attachment'] = $path;
        }

        $inquiry = Inquiry::create($data);
        $notifications->dispatch($inquiry);
        $customerNotifier->sendReceived($inquiry);

        return redirect()->to(route($page.'.create').'#form')
            ->with('inquiry', ['code' => $inquiry->code, 'name' => $inquiry->name])
            ->with('poster', $this->poster($inquiry));
    }

    /**
     * Isi poster acara di halaman tanda terima.
     *
     * @return array<string, string|null>
     */
    private function poster(Inquiry $inquiry): array
    {
        return [
            'category' => $inquiry->category,
            'guests' => $inquiry->guests.' orang',
            'event_name' => $inquiry->event_name,
            'event_date' => $inquiry->event_date?->translatedFormat('l, j F'),
            'organization' => $inquiry->organization,
            'branch_id' => $inquiry->branch ? Str::after($inquiry->branch->name, 'Nabe Coffee ') : null,
        ];
    }
}
