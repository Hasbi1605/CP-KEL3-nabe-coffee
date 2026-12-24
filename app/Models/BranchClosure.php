<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BranchClosure extends Model
{
    protected $fillable = ['branch_id', 'date_from', 'date_to', 'reason', 'created_by'];

    protected $casts = [
        'branch_id' => 'integer',
        'date_from' => 'date',
        'date_to' => 'date',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function covers(int $branchId, string $date): bool
    {
        return $this->branch_id === $branchId
            && $this->date_from->toDateString() <= $date
            && $this->date_to->toDateString() >= $date;
    }

    public function periodLabel(): string
    {
        $from = $this->date_from->translatedFormat('j M Y');

        return $this->date_from->equalTo($this->date_to) ? $from : $from.' – '.$this->date_to->translatedFormat('j M Y');
    }
}
