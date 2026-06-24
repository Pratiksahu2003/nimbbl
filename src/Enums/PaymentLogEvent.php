<?php

namespace Nimbbl\Laravel\Enums;

final class PaymentLogEvent
{
    public const ORDER_CREATED = 'order_created';

    public const ORDER_RETRIEVED = 'order_retrieved';

    public const PAYMENT_INITIATED = 'payment_initiated';

    public const PAYMENT_COMPLETED = 'payment_completed';

    public const OTP_RESENT = 'otp_resent';

    public const TRANSACTION_ENQUIRY = 'transaction_enquiry';

    public const REFUND_INITIATED = 'refund_initiated';

    public const PAYMENT_LINK_CREATED = 'payment_link_created';

    public const PAYMENT_LINK_UPDATED = 'payment_link_updated';

    public const WEBHOOK_RECEIVED = 'webhook_received';

    public const CALLBACK_RECEIVED = 'callback_received';

    public const STATUS_CHANGED = 'status_changed';

    public const API_ERROR = 'api_error';
}
