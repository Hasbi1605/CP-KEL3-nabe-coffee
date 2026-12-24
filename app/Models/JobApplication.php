<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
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

    public function notificationLogs(): MorphMany
    {
        return $this->morphMany(NotificationLog::class, 'subject');
    }

    public function adminUrl(): string
    {
        return route('admin.applications.show', $this);
    }

    /** Pesan awal admin di WhatsApp, mengikuti status. */
    public function whatsappMessage(): string
    {
        return 'Halo '.$this->name.', kami dari Nabe Coffee. Terima kasih sudah melamar sebagai '.$this->opening->title.' ('.$this->code.'). '.match ($this->status) {
            ApplicationStatus::New => 'Lamaranmu sudah kami terima.',
            ApplicationStatus::Reviewed => 'Lamaranmu sudah kami baca.',
            ApplicationStatus::Interview => 'Kami ingin mengajakmu wawancara. Kapan kamu bisa?',
            ApplicationStatus::Accepted => 'Kabar baik, kamu diterima. Yuk bicarakan tanggal mulainya.',
            ApplicationStatus::Rejected => 'Untuk kali ini lamaranmu belum bisa kami lanjutkan. Semoga sukses selalu.',
        };
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->isOwner()) {
            $query->whereHas('opening', fn (Builder $opening) => $opening->visibleTo($user));
        }
    }
}
