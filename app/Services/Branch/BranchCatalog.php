<?php

namespace App\Services\Branch;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use WeakMap;

/**
 * Memoization koleksi cabang per objek Request agar tidak di-query berulang oleh
 * controller halaman publik, PublicLayoutComposer, dan ChatbotWidget, namun tetap
 * otomatis segar di setiap HTTP request baru (termasuk multi-request dalam 1 test).
 */
class BranchCatalog
{
    /** @var WeakMap<Request, EloquentCollection<int, Branch>> */
    private WeakMap $byRequest;

    public function __construct()
    {
        $this->byRequest = new WeakMap;
    }

    /** @return EloquentCollection<int, Branch> */
    public function all(): EloquentCollection
    {
        $request = app()->bound('request') ? app('request') : null;

        if ($request instanceof Request && isset($this->byRequest[$request])) {
            return $this->byRequest[$request];
        }

        try {
            $branches = Branch::query()->orderBy('id')->get();
        } catch (QueryException) {
            return new EloquentCollection;
        }

        if ($request instanceof Request) {
            $this->byRequest[$request] = $branches;
        }

        return $branches;
    }

    /** @return Collection<int, Branch> */
    public function orderedByName(): Collection
    {
        return $this->all()
            ->sortBy(fn (Branch $branch): string => strtolower((string) $branch->name))
            ->values();
    }
}
