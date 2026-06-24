<?php

namespace Nimbbl\Laravel;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Nimbbl\Api\Common\PayloadHelperUtils;
use Nimbbl\Api\Common\SignatureVerifier;
use Nimbbl\Api\RestClient\NimbblClient;

class NimbblManager
{
    public function __construct(
        protected NimbblClient $client,
        protected array $config,
        protected CacheRepository $cache
    ) {}

    public function client(): NimbblClient
    {
        return $this->client;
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
     * Create an order and return the full API response (includes order token).
     *
     * @see https://docs.nimbbl.tech/api-reference/create-an-order-v-3/
     */
    public function createOrder(array $payload): array
    {
        return $this->client->orders()->createOrder(
            $this->withDefaultCurrency($payload),
            $this->merchantToken()
        );
    }

    /**
     * Retrieve an order by ID using an order token or a fresh merchant token.
     *
     * @see https://docs.nimbbl.tech/api-reference/get-order-v-3/
     */
    public function getOrder(string $orderId, ?string $orderToken = null): array
    {
        return $this->client->orders()->getOrderById(
            $orderId,
            $orderToken ?? $this->merchantToken()
        );
    }

    /**
     * Fetch a fresh order token for an existing order.
     */
    public function refreshOrderToken(string $orderId): array
    {
        return $this->getOrder($orderId);
    }

    /**
     * @see https://docs.nimbbl.tech/api-reference/initiate-a-payment-v-3/
     */
    public function initiatePayment(array $payload, string $orderToken): array
    {
        return $this->client->payments()->initiatePayment($payload, $orderToken);
    }

    /**
     * @see https://docs.nimbbl.tech/api-reference/complete-a-payment-v-3/
     */
    public function completePayment(array $payload, string $orderToken): array
    {
        return $this->client->payments()->completePayment($payload, $orderToken);
    }

    public function resendPaymentOtp(array $payload, string $orderToken): array
    {
        return $this->client->payments()->resendPaymentOtp($payload, $orderToken);
    }

    /**
     * @see https://docs.nimbbl.tech/api-reference/transaction-enquiry-v-3/
     */
    public function transactionEnquiry(array $payload): array
    {
        return $this->client->transactions()->transactionEnquiry(
            $payload,
            $this->merchantToken()
        );
    }

    /**
     * @see https://docs.nimbbl.tech/api-reference/refund-a-payment-v-3/
     */
    public function refund(array $payload): array
    {
        return $this->client->refunds()->initiateRefund(
            $payload,
            $this->merchantToken()
        );
    }

    public function createPaymentLink(array $payload, ?string $orderToken = null): array
    {
        return $this->client->paymentLinks()->createPaymentLink(
            $this->withDefaultCurrency($payload),
            $orderToken ?? $this->merchantToken()
        );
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
        return $this->client->paymentLinks()->updatePaymentLink(
            $payload,
            $orderToken ?? $this->merchantToken()
        );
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
     * Shape order response data for Nimbbl Standard Checkout client SDKs.
     *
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

    /**
     * Parse Standard Checkout callback payload (GET base64 or POST JSON).
     */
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
