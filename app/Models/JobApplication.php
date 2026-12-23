<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class JobApplication extends Model
{
    use HasFactory;

    protected $fillable = ['job_opening_id', 'status', 'name', 'whatsapp', 'email', 'cv', 'answers', 'note'];

    protected $casts = [
        'status' => ApplicationStatus::class,
        'answers' => 'array',
    ];

    protected $attributes = ['status' => 'new', 'answers' => '[]'];

    protected static function booted(): void
    {
        static::creating(function (JobApplication $application): void {
            do {
                $application->code = 'JOB-'.Str::upper(Str::random(6));
            } while (static::query()->where('code', $application->code)->exists());
        });
    }

    public function opening(): BelongsTo
    {
        return $this->belongsTo(JobOpening::class, 'job_opening_id');
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->isOwner()) {
            $query->whereHas('opening', fn (Builder $opening) => $opening->visibleTo($user));
        }
    }
}
