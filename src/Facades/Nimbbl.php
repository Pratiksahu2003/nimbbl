<?php

namespace Nimbbl\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Nimbbl\Laravel\NimbblManager;

/**
 * @method static string merchantToken(bool $forceRefresh = false)
 * @method static array createOrder(array $payload)
 * @method static array getOrder(string $orderId, ?string $orderToken = null)
 * @method static array refreshOrderToken(string $orderId)
 * @method static array initiatePayment(array $payload, string $orderToken)
 * @method static array completePayment(array $payload, string $orderToken)
 * @method static array resendPaymentOtp(array $payload, string $orderToken)
 * @method static array transactionEnquiry(array $payload)
 * @method static array refund(array $payload)
 * @method static array createPaymentLink(array $payload, ?string $orderToken = null)
 * @method static array enquiryPaymentLink(array $payload, ?string $orderToken = null)
 * @method static array updatePaymentLink(array $payload, ?string $orderToken = null)
 * @method static array paymentLinkAction(array $payload, ?string $orderToken = null)
 * @method static array listPaymentModes(array $payload, string $orderToken)
 * @method static array listBanks(array $payload, string $orderToken)
 * @method static array listWallets(array $payload, string $orderToken)
 * @method static array listEmis(array $payload, string $orderToken)
 * @method static array getOffers(array $payload, string $orderToken)
 * @method static array getCardBinData(array $payload, string $orderToken)
 * @method static array validateUpiVpa(array $payload, string $orderToken)
 * @method static array listAddresses(array $payload, string $orderToken)
 * @method static array createAddress(array $payload, string $orderToken)
 * @method static array updateAddress(string $addressId, array $payload, string $orderToken)
 * @method static array deleteAddress(string $addressId, string $orderToken)
 * @method static array checkoutCredentials(array $orderResponse)
 * @method static array parseCallbackPayload(string $payload)
 * @method static array verifyCallbackSignature(array $payload)
 * @method static array parseWebhookPayload(string $payload)
 * @method static array verifyWebhookSignature(array $payload)
 * @method static \Nimbbl\Api\RestClient\NimbblClient client()
 *
 * @see \Nimbbl\Laravel\NimbblManager
 */
class Nimbbl extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return NimbblManager::class;
    }
}
