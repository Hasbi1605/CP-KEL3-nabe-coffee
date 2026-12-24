<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = ['reservation_id', 'status', 'total_amount', 'down_payment_amount', 'paid_amount', 'notes', 'marked_by', 'marked_at', 'refund_status'];

    protected $casts = [
        'status' => PaymentStatus::class,
        'total_amount' => 'integer',
        'down_payment_amount' => 'integer',
        'paid_amount' => 'integer',
        'marked_at' => 'datetime',
        'refund_status' => RefundStatus::class,
    ];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
