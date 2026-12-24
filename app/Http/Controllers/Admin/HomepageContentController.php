<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HomepageContentRequest;
use App\Models\Branch;
use App\Services\Menu\FeaturedMenuService;
use App\Services\Menu\HomepageContentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomepageContentController extends Controller
{
    public function __construct(private HomepageContentService $content) {}

    public function edit(Request $request, FeaturedMenuService $featured): View
    {
        abort_unless($request->user()?->isOwner() === true, 403, 'Anda tidak memiliki akses ke halaman ini.');

        $branches = Branch::query()->orderBy('id')->get(['id', 'name']);

        return view('admin.homepage-content.edit', [
            'content' => $this->content->all(),
            'featured' => $this->content->featured(),
            'featuredLimit' => HomepageContentService::FEATURED_LIMIT,
            'menuOptions' => $featured->options(),
            'missingMenus' => $featured->missing(),
            'branches' => $branches,
            'mainBranchId' => $this->content->mainBranch($branches)?->id,
        ]);
    }

    public function update(HomepageContentRequest $request): RedirectResponse
    {
        abort_unless($request->user()?->isOwner() === true, 403, 'Anda tidak memiliki akses ke halaman ini.');
        $this->content->update($request->input('content', []));

        return redirect()->route('admin.homepage-content.edit')
            ->with('status', 'Halaman utama berhasil diperbarui.');
    }
}
