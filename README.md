# Laravel Nimbbl

Laravel package for integrating [Nimbbl Payment Gateway](https://docs.nimbbl.tech/api-reference/introduction/) (API v3) into any Laravel application.

Built on top of the official [`nimbbl/nimbbl-sdk`](https://github.com/nimbbl-tech/nimbbl-php-sdk) and aligned with the [Nimbbl API Reference](https://docs.nimbbl.tech/api-reference/introduction/).

## Features

- Laravel service provider with auto-discovery
- Cached merchant token management (20-minute Nimbbl JWT)
- Facade and dependency injection for all core APIs
- Standard Checkout helper for client SDK credentials
- Webhook and callback routes with signature verification
- Laravel events for webhooks and payment callbacks

## Requirements

- PHP 8.1+
- Laravel 10, 11, or 12
- Nimbbl `access_key` and `access_secret` from [Command Center](https://docs.nimbbl.tech/command-center/developer-settings/credentials/)

## Installation

### 1. Require the package

If you publish this package to Packagist or use a VCS repository:

```bash
composer require nimbbl/laravel-nimbbl
```

**Local development (path repository):** add this to your Laravel app's `composer.json`:

```json
{
    "repositories": [
        {
            "type": "path",
            "url": "../nimbbl"
        }
    ]
}
```

Then run:

```bash
composer require nimbbl/laravel-nimbbl:@dev
```

### 2. Publish configuration

```bash
php artisan vendor:publish --tag=nimbbl-config
```

### 3. Configure environment variables

Add to your `.env`:

```env
NIMBBL_ACCESS_KEY=your_access_key
NIMBBL_ACCESS_SECRET=your_access_secret
NIMBBL_BASE_URL=https://api.nimbbl.tech/api/
NIMBBL_API_VERSION=v3
NIMBBL_CURRENCY=INR
```

## Quick Start

### Standard Checkout (recommended)

Flow from [Nimbbl docs](https://docs.nimbbl.tech/api-reference/introduction/): **Generate Token → Create Order → Launch Checkout → Verify Payment**.

```php
use Nimbbl\Laravel\Facades\Nimbbl;

// 1. Create order on your server (uses merchant token internally)
$order = Nimbbl::createOrder([
    'invoice_id' => 'INV-'.time(),
    'amount_before_tax' => 900.00,
    'tax' => 100.00,
    'total_amount' => 1000.00,
    'currency' => 'INR',
    'user' => [
        'email' => 'customer@example.com',
        'first_name' => 'John',
        'last_name' => 'Doe',
        'mobile_number' => '9876543210',
        'country_code' => '+91',
    ],
]);

// 2. Pass credentials to your frontend Nimbbl checkout SDK
$checkout = Nimbbl::checkoutCredentials($order);
// ['token' => '...', 'order_id' => '...', 'access_key' => '...']

return view('checkout', compact('checkout'));
```

On the frontend, initialize the [Nimbbl Standard Checkout SDK](https://docs.nimbbl.tech/standard-checkout/) with the `token` from your server. Never expose `access_secret` or the merchant token to the browser.

### Custom checkout (direct API)

For server-driven or custom checkout flows:

```php
use Nimbbl\Laravel\Facades\Nimbbl;

$order = Nimbbl::createOrder([/* ... */]);
$orderToken = $order['token'];

$modes = Nimbbl::listPaymentModes(['order_id' => $order['order_id']], $orderToken);

$payment = Nimbbl::initiatePayment([
    'order_id' => $order['order_id'],
    'payment_mode_code' => 'net_banking',
    'bank_code' => 'axis',
    'callback_url' => route('nimbbl.callback'),
], $orderToken);
```

### Transaction enquiry & refunds

These use the **merchant token** (cached automatically):

```php
$status = Nimbbl::transactionEnquiry([
    'order_id' => 'your_nimbbl_order_id',
]);

$refund = Nimbbl::refund([
    'transaction_id' => 'your_transaction_id',
    'refund_amount' => 500,
    'comment' => 'Customer requested partial refund',
]);
```

## Webhooks

By default, the package registers:

| Route | Method | Name |
|-------|--------|------|
| `/nimbbl/webhook` | POST | `nimbbl.webhook` |
| `/nimbbl/callback` | GET/POST | `nimbbl.callback` |

Configure paths in `config/nimbbl.php` or `.env`:

```env
NIMBBL_WEBHOOK_PATH=nimbbl/webhook
NIMBBL_CALLBACK_PATH=nimbbl/callback
NIMBBL_REGISTER_ROUTES=true
```

### Listen for webhook events

```php
// app/Providers/EventServiceProvider.php
use Nimbbl\Laravel\Events\NimbblWebhookReceived;

protected $listen = [
    NimbblWebhookReceived::class => [
        \App\Listeners\ProcessNimbblWebhook::class,
    ],
];
```

Example listener:

```php
namespace App\Listeners;

use Nimbbl\Laravel\Events\NimbblWebhookReceived;

class ProcessNimbblWebhook
{
    public function handle(NimbblWebhookReceived $event): void
    {
        $payload = $event->payload;
        $eventType = $payload['event_type'] ?? null;
        $orderId = $payload['nimbbl_order_id'] ?? null;

        // Update your order, send emails, etc.
    }
}
```

### Custom webhook handler (optional)

Implement the contract and bind it in a service provider:

```php
use Nimbbl\Laravel\Contracts\HandlesNimbblWebhooks;

class NimbblWebhookHandler implements HandlesNimbblWebhooks
{
    public function handleNimbblWebhook(\Illuminate\Http\Request $request, array $payload): mixed
    {
        // Your logic here
        return null;
    }
}

// AppServiceProvider::register()
$this->app->singleton(HandlesNimbblWebhooks::class, NimbblWebhookHandler::class);
```

## Dependency Injection

```php
use Nimbbl\Laravel\NimbblManager;

class CheckoutController extends Controller
{
    public function store(NimbblManager $nimbbl)
    {
        $order = $nimbbl->createOrder([/* ... */]);

        return response()->json($nimbbl->checkoutCredentials($order));
    }
}
```

## Available methods

| Method | Token used | Docs |
|--------|------------|------|
| `merchantToken()` | Merchant | [Generate Token](https://docs.nimbbl.tech/api-reference/generate-token-v-3/) |
| `createOrder()` | Merchant | [Create Order](https://docs.nimbbl.tech/api-reference/create-an-order-v-3/) |
| `getOrder()` | Order / Merchant | [Get Order](https://docs.nimbbl.tech/api-reference/get-order-v-3/) |
| `initiatePayment()` | Order | [Initiate Payment](https://docs.nimbbl.tech/api-reference/initiate-a-payment-v-3/) |
| `completePayment()` | Order | [Complete Payment](https://docs.nimbbl.tech/api-reference/complete-a-payment-v-3/) |
| `transactionEnquiry()` | Merchant | [Transaction Enquiry](https://docs.nimbbl.tech/api-reference/transaction-enquiry-v-3/) |
| `refund()` | Merchant | [Refund](https://docs.nimbbl.tech/api-reference/refund-a-payment-v-3/) |
| `createPaymentLink()` | Merchant | [Payment Links](https://docs.nimbbl.tech/api-reference/create-a-payment-link-v-3/) |
| Checkout utilities | Order | [Payment Modes](https://docs.nimbbl.tech/api-reference/list-of-payment-modes-v-3/), etc. |

## Security notes

From the [Nimbbl API introduction](https://docs.nimbbl.tech/api-reference/introduction/):

- **Merchant token** — server-side only. Never expose in JavaScript or mobile apps.
- **Order token** — safe for client-side checkout SDK usage.
- Always verify webhook and callback signatures before updating order status.
- Use [Transaction Enquiry](https://docs.nimbbl.tech/api-reference/transaction-enquiry-v-3/) on your server to confirm payment status.

## Error handling

The underlying SDK throws typed exceptions (`AuthenticationException`, `BadRequestException`, etc.). Catch them in your application:

```php
use Nimbbl\Api\Exception\NimbblException;

try {
    $order = Nimbbl::createOrder($payload);
} catch (NimbblException $e) {
    logger()->error('Nimbbl error', [
        'message' => $e->getMessage(),
        'code' => $e->getErrorCode(),
    ]);
}
```

## Testing

Use Nimbbl sandbox credentials from your Command Center. See [Testing & Going Live](https://docs.nimbbl.tech/guides/integration/testing-going-live/) in the Nimbbl docs.

## License

MIT. See [LICENSE](LICENSE).

## Resources

- [Nimbbl API Reference](https://docs.nimbbl.tech/api-reference/introduction/)
- [Standard Checkout Guide](https://docs.nimbbl.tech/standard-checkout/)
- [Official PHP SDK](https://github.com/nimbbl-tech/nimbbl-php-sdk)
- [Webhooks Guide](https://docs.nimbbl.tech/guides/integration/webhooks-transaction-enquiry/)
