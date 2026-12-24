<?php

namespace App\Models;

use App\Enums\NotificationStatus;
use App\Enums\ReservationStatus;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NotificationLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'reservation_id', 'kind', 'recipient', 'channel',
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
        return $this->isFailed() && $this->reservation !== null
            && ($this->channel === 'whatsapp'
                ? $this->reservation->status === WhatsAppNotificationService::statusFor($this->kind)
                : $this->reservation->status !== ReservationStatus::Canceled);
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
