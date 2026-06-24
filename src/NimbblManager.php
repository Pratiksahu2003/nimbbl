<?php

namespace Nimbbl\Laravel;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Model;
use Nimbbl\Api\Common\PayloadHelperUtils;
use Nimbbl\Api\Common\SignatureVerifier;
use Nimbbl\Api\RestClient\NimbblClient;
use Nimbbl\Laravel\Enums\PaymentLogEvent;
use Nimbbl\Laravel\Models\NimbblPayment;
use Nimbbl\Laravel\Models\NimbblPaymentLog;
use Nimbbl\Laravel\Services\PaymentRecorder;

class NimbblManager
{
    public function __construct(
        protected NimbblClient $client,
        protected array $config,
        protected CacheRepository $cache,
        protected PaymentRecorder $recorder
    ) {}

    public function client(): NimbblClient
    {
        return $this->client;
    }

    public function recorder(): PaymentRecorder
    {
        return $this->recorder;
    }

    public function payments()
    {
        return NimbblPayment::query();
    }

    public function paymentLogs()
    {
        return NimbblPaymentLog::query();
    }

    public function findPayment(int $id): ?NimbblPayment
    {
        return NimbblPayment::query()->find($id);
    }

    public function logsForUser(int|string $userId)
    {
        return NimbblPaymentLog::query()->forUser($userId)->latest();
    }

    /**
     * Get a cached merchant token (valid ~20 minutes on Nimbbl side).
     */
    public function merchantToken(bool $forceRefresh = false): string
    {
        $cacheKey = $this->config['merchant_token_cache_key'];
        $ttl = (int) $this->config['merchant_token_cache_ttl'];

        if ($forceRefresh) {
            $this->cache->forget($cacheKey);
        }

        return $this->cache->remember($cacheKey, $ttl, function () {
            $response = $this->client->auth()->generateToken();

            if (! empty($response['error']) || empty($response['token'])) {
                throw new \RuntimeException(
                    $response['nimbbl_merchant_message']
                        ?? $response['message']
                        ?? 'Unable to generate Nimbbl merchant token.'
                );
            }

            return $response['token'];
        });
    }

    /**
     * Create an order and persist payment + activity log when database logging is enabled.
     *
     * @see https://docs.nimbbl.tech/api-reference/create-an-order-v-3/
     */
    public function createOrder(array $payload, ?int $userId = null, ?Model $payable = null): array
    {
        $payload = $this->withDefaultCurrency($payload);

        $response = $this->client->orders()->createOrder(
            $payload,
            $this->merchantToken()
        );

        $this->recorder->recordOrderCreated($payload, $response, $userId, $payable);

        return $response;
    }

    /**
     * @see https://docs.nimbbl.tech/api-reference/get-order-v-3/
     */
    public function getOrder(string $orderId, ?string $orderToken = null): array
    {
        $response = $this->client->orders()->getOrderById(
            $orderId,
            $orderToken ?? $this->merchantToken()
        );

        $this->recorder->recordApiAction(
            PaymentLogEvent::ORDER_RETRIEVED,
            ['order_id' => $orderId],
            $response
        );

        return $response;
    }

    public function refreshOrderToken(string $orderId): array
    {
        return $this->getOrder($orderId);
    }

    /**
     * @see https://docs.nimbbl.tech/api-reference/initiate-a-payment-v-3/
     */
    public function initiatePayment(array $payload, string $orderToken): array
    {
        $response = $this->client->payments()->initiatePayment($payload, $orderToken);

        $this->recorder->recordApiAction(
            PaymentLogEvent::PAYMENT_INITIATED,
            $payload,
            $response
        );

        return $response;
    }

    /**
     * @see https://docs.nimbbl.tech/api-reference/complete-a-payment-v-3/
     */
    public function completePayment(array $payload, string $orderToken): array
    {
        $response = $this->client->payments()->completePayment($payload, $orderToken);

        $this->recorder->recordApiAction(
            PaymentLogEvent::PAYMENT_COMPLETED,
            $payload,
            $response
        );

        return $response;
    }

    public function resendPaymentOtp(array $payload, string $orderToken): array
    {
        $response = $this->client->payments()->resendPaymentOtp($payload, $orderToken);

        $this->recorder->recordApiAction(
            PaymentLogEvent::OTP_RESENT,
            $payload,
            $response
        );

        return $response;
    }

    /**
     * @see https://docs.nimbbl.tech/api-reference/transaction-enquiry-v-3/
     */
    public function transactionEnquiry(array $payload): array
    {
        $response = $this->client->transactions()->transactionEnquiry(
            $payload,
            $this->merchantToken()
        );

        $this->recorder->recordApiAction(
            PaymentLogEvent::TRANSACTION_ENQUIRY,
            $payload,
            $response
        );

        return $response;
    }

    /**
     * @see https://docs.nimbbl.tech/api-reference/refund-a-payment-v-3/
     */
    public function refund(array $payload, ?int $userId = null): array
    {
        $response = $this->client->refunds()->initiateRefund(
            $payload,
            $this->merchantToken()
        );

        $this->recorder->recordRefund($payload, $response, $userId);

        return $response;
    }

    public function createPaymentLink(array $payload, ?string $orderToken = null): array
    {
        $payload = $this->withDefaultCurrency($payload);

        $response = $this->client->paymentLinks()->createPaymentLink(
            $payload,
            $orderToken ?? $this->merchantToken()
        );

        $this->recorder->recordApiAction(
            PaymentLogEvent::PAYMENT_LINK_CREATED,
            $payload,
            $response
        );

        return $response;
    }

    public function enquiryPaymentLink(array $payload, ?string $orderToken = null): array
    {
        return $this->client->paymentLinks()->enquiryPaymentLink(
            $payload,
            $orderToken ?? $this->merchantToken()
        );
    }

    public function updatePaymentLink(array $payload, ?string $orderToken = null): array
    {
        $response = $this->client->paymentLinks()->updatePaymentLink(
            $payload,
            $orderToken ?? $this->merchantToken()
        );

        $this->recorder->recordApiAction(
            PaymentLogEvent::PAYMENT_LINK_UPDATED,
            $payload,
            $response
        );

        return $response;
    }

    public function paymentLinkAction(array $payload, ?string $orderToken = null): array
    {
        return $this->client->paymentLinks()->performPaymentLinkActions(
            $payload,
            $orderToken ?? $this->merchantToken()
        );
    }

    public function listPaymentModes(array $payload, string $orderToken): array
    {
        return $this->client->checkoutUtilities()->listPaymentModes($payload, $orderToken);
    }

    public function listBanks(array $payload, string $orderToken): array
    {
        return $this->client->checkoutUtilities()->listBanks($payload, $orderToken);
    }

    public function listWallets(array $payload, string $orderToken): array
    {
        return $this->client->checkoutUtilities()->listWallets($payload, $orderToken);
    }

    public function listEmis(array $payload, string $orderToken): array
    {
        return $this->client->checkoutUtilities()->listEMIs($payload, $orderToken);
    }

    public function getOffers(array $payload, string $orderToken): array
    {
        return $this->client->checkoutUtilities()->getOffers($payload, $orderToken);
    }

    public function getCardBinData(array $payload, string $orderToken): array
    {
        return $this->client->checkoutUtilities()->getCardBinData($payload, $orderToken);
    }

    public function validateUpiVpa(array $payload, string $orderToken): array
    {
        return $this->client->checkoutUtilities()->validateUpiVpa($payload, $orderToken);
    }

    public function listAddresses(array $payload, string $orderToken): array
    {
        return $this->client->addresses()->listAddresses($payload, $orderToken);
    }

    public function createAddress(array $payload, string $orderToken): array
    {
        return $this->client->addresses()->createAddress($payload, $orderToken);
    }

    public function updateAddress(string $addressId, array $payload, string $orderToken): array
    {
        return $this->client->addresses()->updateAddress($addressId, $payload, $orderToken);
    }

    public function deleteAddress(string $addressId, string $orderToken): array
    {
        return $this->client->addresses()->deleteAddress($addressId, $orderToken);
    }

    /**
     * @see https://docs.nimbbl.tech/standard-checkout/setting-client/
     */
    public function checkoutCredentials(array $orderResponse): array
    {
        return [
            'token' => $orderResponse['token'] ?? null,
            'order_id' => $orderResponse['order_id']
                ?? $orderResponse['nimbbl_order_id']
                ?? null,
            'access_key' => $this->config['access_key'],
        ];
    }

    public function parseCallbackPayload(string $payload): array
    {
        return PayloadHelperUtils::parseResponse($payload, $this->config['access_secret']);
    }

    public function verifyCallbackSignature(array $payload): array
    {
        return (new SignatureVerifier())->verifyCallbackSignature(
            $payload,
            $this->config['access_secret']
        );
    }

    public function parseWebhookPayload(string $payload): array
    {
        return PayloadHelperUtils::parse($payload, $this->config['access_secret']);
    }

    public function verifyWebhookSignature(array $payload): array
    {
        return (new SignatureVerifier())->verifySignature(
            $payload,
            $this->config['access_secret']
        );
    }

    protected function withDefaultCurrency(array $payload): array
    {
        if (! isset($payload['currency']) && ! empty($this->config['currency'])) {
            $payload['currency'] = $this->config['currency'];
        }

        return $payload;
    }
}
