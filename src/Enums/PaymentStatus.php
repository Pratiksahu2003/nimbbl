<?php

namespace Nimbbl\Laravel\Enums;

final class PaymentStatus
{
    public const PENDING = 'pending';

    public const CREATED = 'created';

    public const INITIATED = 'initiated';

    public const PROCESSING = 'processing';

    public const SUCCEEDED = 'succeeded';

    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const REFUNDED = 'refunded';

    public const PARTIAL_REFUND = 'partial_refund';

    public static function normalize(?string $status): string
    {
        $status = strtolower((string) $status);

        return match ($status) {
            'success', 'succeeded', 'completed', 'paid' => self::SUCCEEDED,
            'failed', 'failure' => self::FAILED,
            'cancelled', 'canceled' => self::CANCELLED,
            'refunded' => self::REFUNDED,
            'partial_refund', 'partially_refunded' => self::PARTIAL_REFUND,
            'initiated', 'pending_payment' => self::INITIATED,
            'processing', 'in_progress' => self::PROCESSING,
            'created' => self::CREATED,
            default => $status !== '' ? $status : self::PENDING,
        };
    }

    public static function isPaid(string $status): bool
    {
        return in_array(self::normalize($status), [self::SUCCEEDED, self::SUCCESS], true);
    }
}
