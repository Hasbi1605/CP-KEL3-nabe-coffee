<?php

namespace App\View\Components;

use App\Models\Branch;
use App\Services\Branch\BranchCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\View\Component;

class ChatbotWidget extends Component
{
    /**
     * @var Collection<int, Branch>
     */
    public Collection $branches;

    public function __construct(BranchCatalog $branchCatalog)
    {
        $this->branches = $branchCatalog->orderedByName();
    }

    public function render(): View
    {
        return view('components.chatbot-widget');
    }
}
