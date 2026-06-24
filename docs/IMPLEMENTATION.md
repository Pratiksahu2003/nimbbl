# Implementation Guide

Complete step-by-step guide to integrate **Laravel Nimbbl** into your application.

**Author:** Pratik Sahu · pratiksahu1535@gmail.com  
**Package:** `pratiksahu/laravel-nimbbl`  
**Nimbbl API:** [docs.nimbbl.tech](https://docs.nimbbl.tech/api-reference/introduction/)

---

## Table of Contents

1. [Prerequisites](#1-prerequisites)
2. [Install & Configure](#2-install--configure)
3. [Standard Checkout Integration](#3-standard-checkout-integration)
4. [Custom API Checkout](#4-custom-api-checkout)
5. [Database & Payment Logs](#5-database--payment-logs)
6. [Webhooks & Callbacks](#6-webhooks--callbacks)
7. [Refunds & Transaction Enquiry](#7-refunds--transaction-enquiry)
8. [Production Checklist](#8-production-checklist)
9. [Troubleshooting](#9-troubleshooting)

---

## 1. Prerequisites

### Nimbbl account setup

1. Sign up at [Nimbbl Command Center](https://docs.nimbbl.tech/command-center/developer-settings/credentials/)
2. Copy your **Access Key** and **Access Secret**
3. Enable sandbox mode for testing
4. Configure webhook URL in Command Center (see [Webhooks Guide](WEBHOOKS.md))

### Laravel app requirements

- PHP 8.1+, Laravel 10/11/12
- Database configured (MySQL recommended for production)
- Queue worker (recommended for webhook processing)

---

## 2. Install & Configure

### Step 1 — Install package

```bash
composer require pratiksahu/laravel-nimbbl
```

Or from GitHub before Packagist:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/Pratiksahu2003/nimbbl" }
]
```

```bash
composer require pratiksahu/laravel-nimbbl:dev-main
```

### Step 2 — Publish config & migrate

```bash
php artisan vendor:publish --tag=nimbbl-config
php artisan migrate
```

This creates:

- `config/nimbbl.php`
- `nimbbl_payments` table
- `nimbbl_payment_logs` table

### Step 3 — Environment variables

```env
# Required
NIMBBL_ACCESS_KEY=your_sandbox_or_live_access_key
NIMBBL_ACCESS_SECRET=your_sandbox_or_live_access_secret

# Optional (defaults shown)
NIMBBL_BASE_URL=https://api.nimbbl.tech/api/
NIMBBL_API_VERSION=v3
NIMBBL_CURRENCY=INR

# Database logging
NIMBBL_DATABASE_LOGGING=true
NIMBBL_USER_MODEL=App\Models\User

# Routes (auto-registered)
NIMBBL_REGISTER_ROUTES=true
NIMBBL_WEBHOOK_PATH=nimbbl/webhook
NIMBBL_CALLBACK_PATH=nimbbl/callback
```

### Step 4 — Verify installation

```bash
php artisan tinker
```

```php
Nimbbl::merchantToken(); // Should return a JWT string
```

---

## 3. Standard Checkout Integration

This is the **recommended** approach from [Nimbbl Standard Checkout](https://docs.nimbbl.tech/standard-checkout/).

**Flow:** Generate Token → Create Order → Launch Checkout SDK → Verify Payment

### Step 1 — Checkout controller

Create `app/Http/Controllers/CheckoutController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Nimbbl\Api\Exception\NimbblException;
use Nimbbl\Laravel\Facades\Nimbbl;

class CheckoutController extends Controller
{
    public function show(Order $order)
    {
        abort_unless($order->user_id === auth()->id(), 403);
        abort_if($order->isPaid(), 422, 'Order already paid.');

        return view('checkout.show', compact('order'));
    }

    public function pay(Request $request, Order $order)
    {
        abort_unless($order->user_id === auth()->id(), 403);

        try {
            $response = Nimbbl::createOrder(
                payload: [
                    'invoice_id' => $order->invoice_number,
                    'amount_before_tax' => $order->subtotal,
                    'tax' => $order->tax,
                    'total_amount' => $order->total,
                    'currency' => 'INR',
                    'user' => [
                        'email' => $order->user->email,
                        'first_name' => $order->user->first_name,
                        'last_name' => $order->user->last_name,
                        'mobile_number' => $order->user->phone,
                        'country_code' => '+91',
                    ],
                    'callback_url' => route('nimbbl.callback'),
                ],
                userId: auth()->id(),
                payable: $order
            );

            if (! empty($response['error'])) {
                return back()->withErrors(['payment' => $response['nimbbl_consumer_message'] ?? 'Payment failed.']);
            }

            return view('checkout.launch', [
                'checkout' => Nimbbl::checkoutCredentials($response),
            ]);
        } catch (NimbblException $e) {
            report($e);

            return back()->withErrors(['payment' => 'Unable to start payment. Please try again.']);
        }
    }

    public function success(Request $request)
    {
        return view('checkout.success');
    }

    public function failed(Request $request)
    {
        return view('checkout.failed');
    }
}
```

### Step 2 — Routes

```php
// routes/web.php
use App\Http\Controllers\CheckoutController;

Route::middleware('auth')->group(function () {
    Route::get('/orders/{order}/checkout', [CheckoutController::class, 'show'])->name('checkout.show');
    Route::post('/orders/{order}/pay', [CheckoutController::class, 'pay'])->name('checkout.pay');
    Route::get('/checkout/success', [CheckoutController::class, 'success'])->name('checkout.success');
    Route::get('/checkout/failed', [CheckoutController::class, 'failed'])->name('checkout.failed');
});
```

### Step 3 — Blade view with Nimbbl Web SDK

```blade
{{-- resources/views/checkout/launch.blade.php --}}
<!DOCTYPE html>
<html>
<head>
    <title>Complete Payment</title>
    {{-- Include Nimbbl Standard Checkout SDK --}}
    <script src="https://checkout.nimbbl.tech/v3/checkout.js"></script>
</head>
<body>
    <h1>Redirecting to secure checkout...</h1>
    <button id="pay-btn">Pay Now</button>

    <script>
        const checkout = @json($checkout);

        document.getElementById('pay-btn').addEventListener('click', function () {
            // Pass ONLY the order token to the client SDK
            NimbblCheckout.open({
                token: checkout.token,
                callback_url: '{{ route('checkout.success') }}',
                onSuccess: function (response) {
                    window.location.href = '{{ route('checkout.success') }}';
                },
                onFailure: function (response) {
                    window.location.href = '{{ route('checkout.failed') }}';
                },
            });
        });
    </script>
</body>
</html>
```

> **Important:** Only pass `checkout.token` to the browser. Never expose `NIMBBL_ACCESS_SECRET` or merchant tokens client-side.  
> Reference: [Nimbbl Authentication](https://docs.nimbbl.tech/api-reference/introduction/#authentication)

### Step 4 — Mark order as paid (webhook listener)

```php
// app/Listeners/MarkOrderPaid.php
namespace App\Listeners;

use App\Models\Order;
use Nimbbl\Laravel\Enums\PaymentStatus;
use Nimbbl\Laravel\Events\NimbblWebhookReceived;

class MarkOrderPaid
{
    public function handle(NimbblWebhookReceived $event): void
    {
        $payload = $event->payload;
        $status = $payload['transaction']['status'] ?? $payload['status'] ?? null;

        if (! PaymentStatus::isPaid((string) $status)) {
            return;
        }

        $invoiceId = $payload['invoice_id'] ?? null;
        if (! $invoiceId) {
            return;
        }

        Order::where('invoice_number', $invoiceId)
            ->whereNull('paid_at')
            ->update(['paid_at' => now(), 'status' => 'paid']);
    }
}
```

Register in `EventServiceProvider`:

```php
use Nimbbl\Laravel\Events\NimbblWebhookReceived;
use App\Listeners\MarkOrderPaid;

protected $listen = [
    NimbblWebhookReceived::class => [MarkOrderPaid::class],
];
```

---

## 4. Custom API Checkout

For fully custom checkout UIs using [Nimbbl API Reference](https://docs.nimbbl.tech/api-reference/introduction/):

```php
use Nimbbl\Laravel\Facades\Nimbbl;

// 1. Create order (server)
$order = Nimbbl::createOrder([/* payload */], auth()->id());
$orderToken = $order['token'];
$orderId = $order['order_id'] ?? $order['nimbbl_order_id'];

// 2. List payment modes (server or client with order token)
$modes = Nimbbl::listPaymentModes(['order_id' => $orderId], $orderToken);

// 3. Initiate payment
$payment = Nimbbl::initiatePayment([
    'order_id' => $orderId,
    'payment_mode_code' => 'upi',
    'callback_url' => route('nimbbl.callback'),
], $orderToken);

// 4. Complete payment (e.g. OTP for Pay Later)
$completed = Nimbbl::completePayment([
    'transaction_id' => $payment['transaction_id'],
    'payment_flow' => 'otp',
    'otp' => '123456',
], $orderToken);
```

---

## 5. Database & Payment Logs

Every API call, webhook, and callback is stored automatically when `NIMBBL_DATABASE_LOGGING=true`.

See full schema: **[Database Guide](DATABASE.md)**

```php
// All payments for current user
$payments = Nimbbl::payments()->where('user_id', auth()->id())->latest()->paginate(20);

// User activity audit trail (separate log table)
$logs = Nimbbl::logsForUser(auth()->id())->latest()->paginate(50);

// Payment with full history
$payment = Nimbbl::findPayment(1);
$history = $payment->logs()->latest()->get();

// Find by your invoice number
$payment = Nimbbl::recorder()->findByInvoiceId('INV-1001');
```

---

## 6. Webhooks & Callbacks

Full guide: **[Webhooks Guide](WEBHOOKS.md)**

Default routes (auto-registered):

| URL | Method | Route name |
|-----|--------|------------|
| `/nimbbl/webhook` | POST | `nimbbl.webhook` |
| `/nimbbl/callback` | GET/POST | `nimbbl.callback` |

Configure in Nimbbl Command Center:

```
https://yourdomain.com/nimbbl/webhook
```

---

## 7. Refunds & Transaction Enquiry

Always use **merchant token** operations server-side only:

```php
// Verify payment before shipping
$status = Nimbbl::transactionEnquiry([
    'order_id' => $nimbblOrderId,
]);

// Full refund
Nimbbl::refund([
    'transaction_id' => $transactionId,
    'comment' => 'Customer cancellation',
], auth()->id());

// Partial refund
Nimbbl::refund([
    'transaction_id' => $transactionId,
    'refund_amount' => 250.00,
    'comment' => 'Partial item return',
], auth()->id());
```

---

## 8. Production Checklist

- [ ] Replace sandbox credentials with live `NIMBBL_ACCESS_KEY` / `NIMBBL_ACCESS_SECRET`
- [ ] Set `APP_URL` correctly in `.env`
- [ ] Register webhook URL in Nimbbl Command Center: `https://yourdomain.com/nimbbl/webhook`
- [ ] Enable HTTPS on webhook/callback endpoints
- [ ] Run `php artisan migrate` on production
- [ ] Set up queue worker for webhook listeners (`php artisan queue:work`)
- [ ] Never log or expose `access_secret`, merchant tokens, or card data
- [ ] Always confirm payment via `transactionEnquiry()` before order fulfillment
- [ ] Test refund flow in sandbox before going live
- [ ] Monitor `nimbbl_payment_logs` for failed API calls

---

## 9. Troubleshooting

### `Unable to generate Nimbbl merchant token`

- Verify `NIMBBL_ACCESS_KEY` and `NIMBBL_ACCESS_SECRET` in `.env`
- Run `php artisan config:clear`
- Check Nimbbl Command Center credentials are active

### Webhook not updating order status

- Confirm webhook URL is reachable (not blocked by firewall)
- Check `nimbbl_payment_logs` for `webhook_received` events
- Verify signature: invalid signatures return HTTP 401

### Payment created but not in database

- Ensure `NIMBBL_DATABASE_LOGGING=true`
- Run migrations: `php artisan migrate`
- Check Laravel logs for database errors

### 429 Too Many Requests

Nimbbl rate-limits API calls. The package caches merchant tokens for 19 minutes to reduce token generation calls. Back off and retry on 429 responses.

Reference: [Nimbbl Error Handling](https://docs.nimbbl.tech/api-reference/introduction/#error-handling)

---

## Need help?

- [GitHub Issues](https://github.com/Pratiksahu2003/nimbbl/issues)
- Email: pratiksahu1535@gmail.com
- [Nimbbl Official Support](mailto:help@nimbbl.biz)
