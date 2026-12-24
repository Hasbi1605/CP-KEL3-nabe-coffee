<?php

namespace App\Models;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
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

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function activeReservations(): HasMany
    {
        return $this->reservations()->where('status', '!=', ReservationStatus::Canceled)->with('capacitySlot')->orderBy('id');
    }

    /** Jam sesi yang sudah dipesankan, misalnya "09.00–12.00, 13.00–16.00". */
    public function bookedSessions(): string
    {
        return $this->activeReservations()->get()->pluck('capacitySlot')->filter()->sortBy('start_time')
            ->map(fn (CapacitySlot $slot): string => $slot->timeLabel())->join(', ');
    }

    public function notificationLogs(): MorphMany
    {
        return $this->morphMany(NotificationLog::class, 'subject');
    }

    public function adminUrl(): string
    {
        return route('admin.inquiries.show', $this);
    }

    /** Pesan awal admin di WhatsApp, mengikuti status. */
    public function whatsappMessage(): string
    {
        $message = 'Halo '.$this->name.', kami dari Nabe Coffee. Terima kasih atas pengajuan '.($this->event_name ?? $this->category).' ('.$this->code.'). ';

        return $message.match ($this->status) {
            InquiryStatus::New => 'Pengajuanmu sudah kami terima.',
            InquiryStatus::Discussing => 'Boleh kami tanyakan beberapa hal?',
            InquiryStatus::Approved => ($sessions = $this->bookedSessions()) !== ''
                ? 'Proposalmu kami setujui dan tempatnya sudah kami siapkan pada '.$this->event_date->translatedFormat('l, j F Y').', pukul '.$sessions.'.'
                : $this->approvedMessage(),
            InquiryStatus::Rejected => 'Untuk kali ini pengajuanmu belum bisa kami lanjutkan. Semoga ada kesempatan lain.',
        };
    }

    private function approvedMessage(): string
    {
        return $this->type === InquiryType::Proposal
            ? 'Proposalmu kami setujui. Yuk bicarakan jam dan tempatnya.'
            : 'Pengajuanmu kami setujui. Yuk bicarakan langkah berikutnya.';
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
