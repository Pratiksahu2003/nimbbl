<?php

namespace Nimbbl\Laravel\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Nimbbl\Laravel\Enums\PaymentLogEvent;
use Nimbbl\Laravel\Enums\PaymentStatus;
use Nimbbl\Laravel\Models\NimbblPayment;
use Nimbbl\Laravel\Models\NimbblPaymentLog;

class PaymentRecorder
{
    public function enabled(): bool
    {
        return (bool) config('nimbbl.database.enabled', true);
    }

    /**
     * @param  array<string, mixed>  $requestPayload
     * @param  array<string, mixed>  $response
     */
    public function recordOrderCreated(
        array $requestPayload,
        array $response,
        ?int $userId = null,
        ?Model $payable = null
    ): ?NimbblPayment {
        if (! $this->enabled()) {
            return null;
        }

        $user = $this->resolveUser($userId);
        $userData = $requestPayload['user'] ?? [];

        $payment = NimbblPayment::query()->create([
            'user_id' => $user,
            'payable_type' => $payable?->getMorphClass(),
            'payable_id' => $payable?->getKey(),
            'invoice_id' => $requestPayload['invoice_id'] ?? $response['invoice_id'] ?? null,
            'nimbbl_order_id' => $response['order_id'] ?? $response['nimbbl_order_id'] ?? null,
            'status' => PaymentStatus::normalize($response['status'] ?? PaymentStatus::CREATED),
            'currency' => $requestPayload['currency'] ?? $response['currency'] ?? config('nimbbl.currency', 'INR'),
            'amount_before_tax' => $requestPayload['amount_before_tax'] ?? null,
            'tax' => $requestPayload['tax'] ?? null,
            'total_amount' => $requestPayload['total_amount'] ?? $response['total_amount'] ?? null,
            'customer_email' => $userData['email'] ?? null,
            'customer_phone' => $this->formatPhone($userData),
            'customer_name' => $this->formatName($userData),
            'customer_data' => $this->sanitizePayload($userData),
            'meta' => [
                'order_token_present' => ! empty($response['token']),
            ],
            'nimbbl_response' => $this->sanitizePayload($response),
        ]);

        $this->log(
            payment: $payment,
            event: PaymentLogEvent::ORDER_CREATED,
            source: 'api',
            requestPayload: $requestPayload,
            responsePayload: $response,
            statusAfter: $payment->status,
            userId: $user
        );

        return $payment;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function syncFromWebhookOrCallback(
        array $payload,
        string $event,
        string $source,
        ?Request $request = null
    ): ?NimbblPayment {
        if (! $this->enabled()) {
            return null;
        }

        $payment = $this->findPayment($payload);
        $status = $this->extractStatus($payload);
        $transactionId = $payload['transaction']['transaction_id'] ?? $payload['transaction_id'] ?? null;

        if (! $payment) {
            $payment = NimbblPayment::query()->create([
                'invoice_id' => $payload['invoice_id'] ?? null,
                'nimbbl_order_id' => $payload['nimbbl_order_id'] ?? $payload['order_id'] ?? null,
                'transaction_id' => $transactionId,
                'status' => PaymentStatus::normalize($status ?? PaymentStatus::PENDING),
                'currency' => $payload['currency'] ?? config('nimbbl.currency', 'INR'),
                'total_amount' => $payload['total_amount'] ?? $payload['transaction']['amount'] ?? null,
                'nimbbl_response' => $this->sanitizePayload($payload),
            ]);
        } else {
            $previousStatus = $payment->status;

            $payment->fill([
                'transaction_id' => $transactionId ?? $payment->transaction_id,
                'payment_mode' => $payload['payment_mode_code'] ?? $payload['transaction']['payment_mode'] ?? $payment->payment_mode,
                'nimbbl_response' => $this->sanitizePayload($payload),
            ]);

            if ($status) {
                $payment->markStatus($status);
            }

            $payment->save();

            if ($status && PaymentStatus::normalize($status) !== PaymentStatus::normalize($previousStatus)) {
                $this->log(
                    payment: $payment,
                    event: PaymentLogEvent::STATUS_CHANGED,
                    source: $source,
                    responsePayload: $payload,
                    statusBefore: $previousStatus,
                    statusAfter: $payment->status,
                    request: $request
                );
            }
        }

        $this->log(
            payment: $payment,
            event: $event,
            source: $source,
            responsePayload: $payload,
            statusAfter: $payment->status,
            request: $request
        );

        return $payment;
    }

    /**
     * @param  array<string, mixed>  $requestPayload
     * @param  array<string, mixed>  $response
     */
    public function recordApiAction(
        string $event,
        array $requestPayload,
        array $response,
        ?NimbblPayment $payment = null,
        ?int $userId = null
    ): ?NimbblPaymentLog {
        if (! $this->enabled()) {
            return null;
        }

        if (! $payment) {
            $payment = $this->findPayment(array_merge($requestPayload, $response));
        }

        $isSuccessful = empty($response['error']);
        $status = $this->extractStatus($response);
        $previousStatus = $payment?->status;

        if ($payment && $status) {
            $payment->markStatus($status);
            $payment->transaction_id = $response['transaction_id']
                ?? $response['transaction']['transaction_id']
                ?? $payment->transaction_id;
            $payment->payment_mode = $requestPayload['payment_mode_code'] ?? $payment->payment_mode;
            $payment->bank_code = $requestPayload['bank_code'] ?? $payment->bank_code;
            $payment->nimbbl_response = $this->sanitizePayload($response);
            $payment->save();
        }

        return $this->log(
            payment: $payment,
            event: $event,
            source: 'api',
            requestPayload: $requestPayload,
            responsePayload: $response,
            statusBefore: $previousStatus,
            statusAfter: $payment?->status ?? ($status ? PaymentStatus::normalize($status) : null),
            userId: $userId,
            isSuccessful: $isSuccessful,
            errorCode: $response['nimbbl_error_code'] ?? null,
            errorMessage: $response['nimbbl_merchant_message'] ?? $response['message'] ?? null
        );
    }

    /**
     * @param  array<string, mixed>  $requestPayload
     * @param  array<string, mixed>  $response
     */
    public function recordRefund(
        array $requestPayload,
        array $response,
        ?int $userId = null
    ): ?NimbblPayment {
        if (! $this->enabled()) {
            return null;
        }

        $payment = $this->findPayment(array_merge($requestPayload, $response));
        $previousStatus = $payment?->status;

        if ($payment) {
            $refundAmount = $requestPayload['refund_amount'] ?? $response['refund_amount'] ?? null;

            $payment->refund_id = $response['refund_id'] ?? $payment->refund_id;
            $payment->refund_amount = $refundAmount ?? $payment->refund_amount;
            $payment->refunded_at = now();
            $payment->markStatus(
                $refundAmount && $payment->total_amount && $refundAmount < $payment->total_amount
                    ? PaymentStatus::PARTIAL_REFUND
                    : PaymentStatus::REFUNDED
            );
            $payment->nimbbl_response = $this->sanitizePayload($response);
            $payment->save();
        }

        $this->log(
            payment: $payment,
            event: PaymentLogEvent::REFUND_INITIATED,
            source: 'api',
            requestPayload: $requestPayload,
            responsePayload: $response,
            statusBefore: $previousStatus,
            statusAfter: $payment?->status,
            userId: $this->resolveUser($userId),
            isSuccessful: empty($response['error'])
        );

        return $payment;
    }

    /**
     * @param  array<string, mixed>|null  $requestPayload
     * @param  array<string, mixed>|null  $responsePayload
     */
    public function log(
        ?NimbblPayment $payment,
        string $event,
        string $source = 'api',
        ?array $requestPayload = null,
        ?array $responsePayload = null,
        ?string $statusBefore = null,
        ?string $statusAfter = null,
        ?int $userId = null,
        ?Request $request = null,
        bool $isSuccessful = true,
        ?string $errorCode = null,
        ?string $errorMessage = null,
        ?string $notes = null
    ): ?NimbblPaymentLog {
        if (! $this->enabled()) {
            return null;
        }

        return NimbblPaymentLog::query()->create([
            'nimbbl_payment_id' => $payment?->id,
            'user_id' => $this->resolveUser($userId),
            'event' => $event,
            'source' => $source,
            'status_before' => $statusBefore ? PaymentStatus::normalize($statusBefore) : null,
            'status_after' => $statusAfter ? PaymentStatus::normalize($statusAfter) : null,
            'request_payload' => $requestPayload ? $this->sanitizePayload($requestPayload) : null,
            'response_payload' => $responsePayload ? $this->sanitizePayload($responsePayload) : null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'is_successful' => $isSuccessful,
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
            'notes' => $notes,
        ]);
    }

    public function findByInvoiceId(string $invoiceId): ?NimbblPayment
    {
        return NimbblPayment::query()->where('invoice_id', $invoiceId)->latest('id')->first();
    }

    public function findByNimbblOrderId(string $orderId): ?NimbblPayment
    {
        return NimbblPayment::query()->where('nimbbl_order_id', $orderId)->latest('id')->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function findPayment(array $payload): ?NimbblPayment
    {
        if (! empty($payload['invoice_id'])) {
            $payment = $this->findByInvoiceId((string) $payload['invoice_id']);
            if ($payment) {
                return $payment;
            }
        }

        $orderId = $payload['nimbbl_order_id'] ?? $payload['order_id'] ?? null;
        if ($orderId) {
            return $this->findByNimbblOrderId((string) $orderId);
        }

        $transactionId = $payload['transaction_id'] ?? $payload['transaction']['transaction_id'] ?? null;
        if ($transactionId) {
            return NimbblPayment::query()->where('transaction_id', $transactionId)->latest('id')->first();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function extractStatus(array $payload): ?string
    {
        return $payload['transaction']['status']
            ?? $payload['status']
            ?? $payload['payment_status']
            ?? null;
    }

    protected function resolveUser(?int $userId = null): ?int
    {
        if ($userId) {
            return $userId;
        }

        $guard = config('nimbbl.database.auth_guard');

        if ($guard && Auth::guard($guard)->check()) {
            return (int) Auth::guard($guard)->id();
        }

        if (Auth::check()) {
            return (int) Auth::id();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $userData
     */
    protected function formatPhone(array $userData): ?string
    {
        $phone = $userData['mobile_number'] ?? $userData['phone'] ?? null;
        $code = $userData['country_code'] ?? null;

        if (! $phone) {
            return null;
        }

        return trim(($code ?? '').$phone) ?: null;
    }

    /**
     * @param  array<string, mixed>  $userData
     */
    protected function formatName(array $userData): ?string
    {
        $name = trim(
            ($userData['first_name'] ?? '').' '.($userData['last_name'] ?? '')
        );

        return $name !== '' ? $name : ($userData['name'] ?? null);
    }

    /**
     * Remove sensitive values before persisting to database logs.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function sanitizePayload(array $payload): array
    {
        $hidden = config('nimbbl.database.hidden_log_keys', [
            'token',
            'order_token',
            'access_secret',
            'access_key',
            'otp',
            'card_number',
            'cvv',
        ]);

        return Arr::map($payload, function ($value, $key) use ($hidden) {
            if (in_array(strtolower((string) $key), $hidden, true)) {
                return '[REDACTED]';
            }

            if (is_array($value)) {
                return $this->sanitizePayload($value);
            }

            return $value;
        });
    }
}
