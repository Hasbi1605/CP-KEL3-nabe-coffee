<?php

namespace App\Models;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Inquiry extends Model
{
    use HasFactory;

    /** Sama dengan pilihan fasilitas di form reservasi. */
    public const FACILITIES = ['Terminal charger', 'Sound', 'Microphone', 'Meeting room', 'Lainnya'];

    protected $fillable = [
        'type', 'status', 'name', 'organization', 'whatsapp', 'email', 'category', 'message',
        'event_name', 'event_date', 'guests', 'facilities', 'branch_id', 'attachment', 'note',
    ];

    protected $casts = [
        'type' => InquiryType::class,
        'status' => InquiryStatus::class,
        'event_date' => 'date',
        'facilities' => 'array',
    ];

    protected $attributes = ['status' => 'new'];

    protected static function booted(): void
    {
        static::creating(function (Inquiry $inquiry): void {
            do {
                $inquiry->code = ($inquiry->type === InquiryType::Proposal ? 'PRO-' : 'PAR-').Str::upper(Str::random(6));
            } while (static::query()->where('code', $inquiry->code)->exists());
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Owner melihat semua. Admin Cabang hanya proposal acara di cabangnya.
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isOwner()) {
            return;
        }

        $query->where('type', InquiryType::Proposal)
            ->whereNotNull('branch_id')
            ->where('branch_id', $user->branch_id);
    }
}
