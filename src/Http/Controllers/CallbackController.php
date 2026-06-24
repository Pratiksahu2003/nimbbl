<?php

namespace Nimbbl\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Nimbbl\Laravel\Events\NimbblPaymentCallbackReceived;
use Nimbbl\Laravel\NimbblManager;

class CallbackController extends Controller
{
    public function __invoke(Request $request, NimbblManager $nimbbl): JsonResponse
    {
        $rawPayload = $request->input('response')
            ?? $request->getContent();

        if (! is_string($rawPayload) || $rawPayload === '') {
            return response()->json(['message' => 'Missing callback payload.'], 400);
        }

        try {
            $payload = $nimbbl->parseCallbackPayload($rawPayload);
            $verification = $nimbbl->verifyCallbackSignature($payload);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Invalid callback payload.'], 400);
        }

        if (! ($verification['success'] ?? false)) {
            return response()->json(['message' => 'Invalid callback signature.'], 401);
        }

        event(new NimbblPaymentCallbackReceived($request, $payload));

        return response()->json([
            'verified' => true,
            'order_id' => $payload['nimbbl_order_id'] ?? $payload['order_id'] ?? null,
            'transaction_id' => $payload['transaction']['transaction_id'] ?? null,
            'status' => $payload['transaction']['status'] ?? $payload['status'] ?? null,
        ]);
    }
}
