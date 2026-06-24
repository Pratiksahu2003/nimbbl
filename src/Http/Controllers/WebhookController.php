<?php

namespace Nimbbl\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Nimbbl\Laravel\Contracts\HandlesNimbblWebhooks;
use Nimbbl\Laravel\Events\NimbblWebhookReceived;
use Nimbbl\Laravel\NimbblManager;

class WebhookController extends Controller
{
    public function __invoke(Request $request, NimbblManager $nimbbl): JsonResponse
    {
        $rawPayload = $request->getContent();

        if ($rawPayload === '') {
            return response()->json(['message' => 'Empty webhook payload.'], 400);
        }

        try {
            $payload = $nimbbl->parseWebhookPayload($rawPayload);
            $verification = $nimbbl->verifyWebhookSignature($payload);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Invalid webhook payload.'], 400);
        }

        if (! ($verification['success'] ?? false)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        event(new NimbblWebhookReceived($request, $payload));

        if (app()->bound(HandlesNimbblWebhooks::class)) {
            app(HandlesNimbblWebhooks::class)->handleNimbblWebhook($request, $payload);
        }

        return response()->json(['received' => true]);
    }
}
