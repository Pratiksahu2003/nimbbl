<?php

namespace Nimbbl\Laravel\Listeners;

use Nimbbl\Laravel\Enums\PaymentLogEvent;
use Nimbbl\Laravel\Events\NimbblWebhookReceived;
use Nimbbl\Laravel\Services\PaymentRecorder;

class RecordNimbblWebhook
{
    public function __construct(protected PaymentRecorder $recorder) {}

    public function handle(NimbblWebhookReceived $event): void
    {
        $this->recorder->syncFromWebhookOrCallback(
            $event->payload,
            PaymentLogEvent::WEBHOOK_RECEIVED,
            'webhook',
            $event->request
        );
    }
}
