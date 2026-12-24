<?php

namespace App\View\Composers;

use App\Services\Menu\HomepageContentService;
use Illuminate\View\View;

class InstagramComposer
{
    public function __construct(private readonly HomepageContentService $content) {}

    public function compose(View $view): void
    {
        $view->with('instagram', $this->content->instagram());
    }
}
