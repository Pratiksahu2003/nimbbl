<?php

namespace Nimbbl\Laravel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Nimbbl\Laravel\Enums\PaymentLogEvent;

class NimbblPaymentLog extends Model
{
    protected $guarded = [];

    protected $casts = [
        'request_payload' => 'array',
        'response_payload' => 'array',
        'is_successful' => 'boolean',
    ];

    public function getTable(): string
    {
        return config('nimbbl.database.logs_table', 'nimbbl_payment_logs');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(NimbblPayment::class, 'nimbbl_payment_id');
    }

    public function user(): BelongsTo
    {
        $model = config('nimbbl.database.user_model');

        return $this->belongsTo($model, config('nimbbl.database.user_foreign_key', 'user_id'));
    }

    public function scopeForUser($query, int|string $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeForPayment($query, int $paymentId)
    {
        return $query->where('nimbbl_payment_id', $paymentId);
    }

    public function scopeEvent($query, string $event)
    {
        return $query->where('event', $event);
    }

    public function isWebhook(): bool
    {
        return $this->event === PaymentLogEvent::WEBHOOK_RECEIVED;
    }

    public function isCallback(): bool
    {
        return $this->event === PaymentLogEvent::CALLBACK_RECEIVED;
    }
}
