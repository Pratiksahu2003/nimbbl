<?php

namespace Nimbbl\Laravel\Listeners;

use Nimbbl\Laravel\Enums\PaymentLogEvent;
use Nimbbl\Laravel\Events\NimbblPaymentCallbackReceived;
use Nimbbl\Laravel\Services\PaymentRecorder;

class RecordNimbblCallback
{
    public function __construct(protected PaymentRecorder $recorder) {}

    public function handle(NimbblPaymentCallbackReceived $event): void
    {
        $this->recorder->syncFromWebhookOrCallback(
            $event->payload,
            PaymentLogEvent::CALLBACK_RECEIVED,
            'callback',
            $event->request
        );
    }
}
