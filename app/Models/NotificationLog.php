<?php

namespace App\Models;

use App\Enums\InquiryType;
use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Services\Notifications\SubmissionCustomerNotifier;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class NotificationLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'reservation_id', 'subject_type', 'subject_id', 'kind', 'recipient', 'channel',
        'status', 'attempts', 'last_error', 'message',
        'payload', 'fallback_url', 'sent_at',
    ];

    protected $casts = [
        'status' => NotificationStatus::class,
        'sent_at' => 'datetime',
    ];

    public function reservation()
    {
        return $this->belongsTo(Reservation::class);
    }

    public function isRetryable(): bool
    {
        if (! $this->isFailed()) {
            return false;
        }

        if ($this->subject !== null) {
            if (SubmissionCustomerNotifier::isCustomerSubmissionKind($this->kind)) {
                return SubmissionCustomerNotifier::retryBlocker($this) === null;
            }

            return true;
        }

        if ($this->reservation === null) {
            return false;
        }

        if (WhatsAppNotificationService::isCustomerKind($this->kind)) {
            return $this->channel === WhatsAppNotificationService::CHANNEL_EMAIL
                && WhatsAppNotificationService::isStatusValidForKind($this->reservation->status, $this->kind);
        }

        return $this->reservation->status !== ReservationStatus::Canceled;
    }

    /** Lamaran atau pengajuan, untuk notifikasi yang bukan reservasi. */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** Baris milik satu cabang. Partnership dan lowongan semua cabang tidak termasuk. */
    public function scopeForBranch(Builder $query, int $branchId): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereHas('reservation', fn (Builder $r) => $r->where('branch_id', $branchId))
            ->orWhereHasMorph('subject', [JobApplication::class], fn (Builder $a) => $a
                ->whereHas('opening', fn (Builder $o) => $o->where('branch_id', $branchId)))
            ->orWhereHasMorph('subject', [Inquiry::class], fn (Builder $i) => $i
                ->where('type', InquiryType::Proposal)->where('branch_id', $branchId)));
    }

    public function isSent(): bool
    {
        return $this->status === NotificationStatus::Sent;
    }

    public function isFailed(): bool
    {
        return $this->status === NotificationStatus::Failed;
    }
}
