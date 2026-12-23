<?php

namespace App\Models;

use App\Enums\JobStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class JobOpening extends Model
{
    use HasFactory;

    public const TYPES = ['Full time', 'Part time', 'Magang', 'Freelance'];

    protected $fillable = ['branch_id', 'title', 'type', 'summary', 'description', 'closes_at', 'status', 'questions'];

    protected $casts = [
        'status' => JobStatus::class,
        'closes_at' => 'date',
        'questions' => 'array',
    ];

    protected $attributes = ['status' => 'draft', 'questions' => '[]'];

    protected static function booted(): void
    {
        // Slug dibuat sekali supaya tautan yang sudah dibagikan tidak berubah.
        static::creating(function (JobOpening $opening): void {
            $base = Str::slug($opening->title.' '.Str::after((string) $opening->branch?->name, 'Nabe Coffee ')) ?: 'lowongan';
            $slug = $base;
            for ($i = 2; static::query()->where('slug', $slug)->exists(); $i++) {
                $slug = $base.'-'.$i;
            }
            $opening->slug = $slug;
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function placeName(): string
    {
        return $this->branch ? Str::after($this->branch->name, 'Nabe Coffee ') : 'Semua cabang';
    }

    public function isAccepting(): bool
    {
        return $this->status === JobStatus::Open && ($this->closes_at === null || $this->closes_at->gte(today()));
    }

    /** Aturannya sama dengan isAccepting(). */
    public function scopeAccepting(Builder $query): void
    {
        $query->where('status', JobStatus::Open)
            ->where(fn (Builder $q) => $q->whereNull('closes_at')->orWhereDate('closes_at', '>=', today()));
    }

    /** Owner melihat semua. Admin Cabang hanya lowongan cabangnya. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->isOwner()) {
            $query->whereNotNull('branch_id')->where('branch_id', $user->branch_id);
        }
    }
}
