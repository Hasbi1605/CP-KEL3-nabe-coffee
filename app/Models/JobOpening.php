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

    /**
     * Penjelasan diurai menjadi bagian supaya bisa dipindai. Baris yang diawali "- " adalah daftar,
     * baris tepat di atas daftar atau yang diakhiri titik dua adalah judul, sisanya paragraf.
     *
     * @return list<array{title: ?string, text: list<string>, items: list<string>}>
     */
    public function sections(): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $this->description)), fn (string $line): bool => $line !== ''));
        $item = fn (?string $line): ?string => preg_match('/^[-•*](?:\s+(.+))?$/u', (string) $line, $match) ? ($match[1] ?? '') : null;
        $sections = [];

        foreach ($lines as $i => $line) {
            $last = array_key_last($sections);

            if (($entry = $item($line)) !== null) {
                $sections[$last ?? 0] ??= ['title' => null, 'text' => [], 'items' => []];
                if ($entry !== '') {
                    $sections[$last ?? 0]['items'][] = $entry;
                }
            } elseif (mb_strlen($line) <= 60 && (str_ends_with($line, ':') || (! str_ends_with($line, '.') && $item($lines[$i + 1] ?? null) !== null))) {
                $sections[] = ['title' => rtrim($line, ' :'), 'text' => [], 'items' => []];
            } elseif ($last === null || $sections[$last]['items'] !== []) {
                $sections[] = ['title' => null, 'text' => [$line], 'items' => []];
            } else {
                $sections[$last]['text'][] = $line;
            }
        }

        // Judul yang belum diisi tidak ditampilkan.
        return array_values(array_filter($sections, fn (array $section): bool => $section['text'] !== [] || $section['items'] !== []));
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
