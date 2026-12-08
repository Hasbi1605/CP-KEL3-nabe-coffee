<?php

namespace App\View\Components;

use App\Models\Branch;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\View\Component;

class ChatbotWidget extends Component
{
    /**
     * @var Collection<int, Branch>
     */
    public Collection $branches;

    public function __construct()
    {
        // Hindari Schema::hasTable() di setiap request; fallback aman hanya bila tabel belum dimigrasi.
        try {
            $this->branches = Branch::query()->orderBy('name')->get(['id', 'name']);
        } catch (QueryException) {
            $this->branches = collect();
        }
    }

    public function render(): View
    {
        return view('components.chatbot-widget');
    }
}
