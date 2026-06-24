<?php

namespace Nimbbl\Laravel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Nimbbl\Laravel\Enums\PaymentStatus;

class NimbblPayment extends Model
{
    protected $guarded = [];

    protected $casts = [
        'amount_before_tax' => 'decimal:2',
        'tax' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'refund_amount' => 'decimal:2',
        'customer_data' => 'array',
        'meta' => 'array',
        'nimbbl_response' => 'array',
        'paid_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return config('nimbbl.database.payments_table', 'nimbbl_payments');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(NimbblPaymentLog::class, 'nimbbl_payment_id');
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        $model = config('nimbbl.database.user_model');

        return $this->belongsTo($model, config('nimbbl.database.user_foreign_key', 'user_id'));
    }

    public function isPaid(): bool
    {
        return PaymentStatus::isPaid($this->status);
    }

    public function markStatus(string $status): self
    {
        $this->status = PaymentStatus::normalize($status);

        if ($this->isPaid() && ! $this->paid_at) {
            $this->paid_at = now();
        }

        return $this;
    }
}
