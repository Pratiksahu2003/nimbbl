# Webhooks & Callbacks

Production guide for Nimbbl webhook and callback handling in Laravel.

**Author:** Pratik Sahu · pratiksahu1535@gmail.com

---

## Webhook vs Callback

| | Webhook | Callback |
|---|---------|----------|
| **Direction** | Nimbbl → your server (server-to-server) | Browser redirect / popup after checkout |
| **Reliability** | Primary source of truth | User-facing confirmation |
| **Route** | `POST /nimbbl/webhook` | `GET|POST /nimbbl/callback` |
| **Use for** | Order fulfillment, emails, inventory | Thank-you page redirect |

**Best practice:** Always use webhooks for business logic. Use callbacks for UX only. Confirm with `transactionEnquiry()` for critical operations.

Reference: [Nimbbl Webhooks Guide](https://docs.nimbbl.tech/guides/integration/webhooks-transaction-enquiry/)

---

## Default Routes

Auto-registered when `NIMBBL_REGISTER_ROUTES=true`:

```php
POST   /nimbbl/webhook   → nimbbl.webhook
GET    /nimbbl/callback  → nimbbl.callback
POST   /nimbbl/callback  → nimbbl.callback
```

Customize:

```env
NIMBBL_WEBHOOK_PATH=api/payments/nimbbl/webhook
NIMBBL_CALLBACK_PATH=api/payments/nimbbl/callback
```

Disable auto-routes and define your own:

```env
NIMBBL_REGISTER_ROUTES=false
```

```php
// routes/api.php
Route::post('/webhooks/nimbbl', [\Nimbbl\Laravel\Http\Controllers\WebhookController::class]);
```

---

## Configure in Nimbbl Command Center

1. Log in to [Nimbbl Command Center](https://docs.nimbbl.tech/command-center/developer-settings/credentials/)
2. Navigate to **Developer Settings → Webhooks**
3. Set webhook URL:

```
https://yourdomain.com/nimbbl/webhook
```

4. Use HTTPS in production (required)
5. Ensure the URL is publicly reachable (not localhost)

For local testing, use [ngrok](https://ngrok.com/) or [Expose](https://expose.dev/):

```bash
ngrok http 8000
# Register: https://abc123.ngrok.io/nimbbl/webhook
```

---

## What Happens on Webhook

```
Nimbbl POST /nimbbl/webhook
        │
        ▼
WebhookController
        │
        ├─ Parse payload (PayloadHelperUtils)
        ├─ Verify signature (SignatureVerifier)
        ├─ Dispatch NimbblWebhookReceived event
        ├─ Record to nimbbl_payments + nimbbl_payment_logs
        └─ Call HandlesNimbblWebhooks (if bound)
        │
        ▼
Return { "received": true }
```

Invalid signature → HTTP **401**  
Invalid payload → HTTP **400**

---

## Listen to Events

### Option A — Event listener (recommended)

```php
// app/Providers/EventServiceProvider.php
protected $listen = [
    \Nimbbl\Laravel\Events\NimbblWebhookReceived::class => [
        \App\Listeners\ProcessNimbblWebhook::class,
    ],
    \Nimbbl\Laravel\Events\NimbblPaymentCallbackReceived::class => [
        \App\Listeners\ProcessNimbblCallback::class,
    ],
];
```

```php
// app/Listeners/ProcessNimbblWebhook.php
namespace App\Listeners;

use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Nimbbl\Laravel\Enums\PaymentStatus;
use Nimbbl\Laravel\Events\NimbblWebhookReceived;

class ProcessNimbblWebhook implements ShouldQueue
{
    public function handle(NimbblWebhookReceived $event): void
    {
        $payload = $event->payload;
        $status = $payload['transaction']['status'] ?? $payload['status'] ?? null;
        $invoiceId = $payload['invoice_id'] ?? null;

        if (! $invoiceId || ! PaymentStatus::isPaid((string) $status)) {
            return;
        }

        Order::where('invoice_number', $invoiceId)
            ->whereNull('paid_at')
            ->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);
    }
}
```

### Option B — Contract handler

```php
// app/Services/NimbblWebhookHandler.php
namespace App\Services;

use Illuminate\Http\Request;
use Nimbbl\Laravel\Contracts\HandlesNimbblWebhooks;

class NimbblWebhookHandler implements HandlesNimbblWebhooks
{
    public function handleNimbblWebhook(Request $request, array $payload): mixed
    {
        // Your logic
        return null;
    }
}

// AppServiceProvider::register()
$this->app->singleton(
    \Nimbbl\Laravel\Contracts\HandlesNimbblWebhooks::class,
    \App\Services\NimbblWebhookHandler::class
);
```

---

## Verify Payment Manually

Never rely on callback alone. Always confirm server-side:

```php
$enquiry = Nimbbl::transactionEnquiry([
    'order_id' => $nimbblOrderId,
]);

$status = $enquiry['transaction']['status'] ?? $enquiry['status'] ?? null;

if (PaymentStatus::isPaid($status)) {
    // Safe to fulfill order
}
```

---

## CSRF & Middleware

Package routes use `api` middleware by default. For web middleware:

```php
// config/nimbbl.php
'route_middleware' => ['api'],

// Or for web routes with CSRF exemption:
'route_middleware' => ['web'],
```

Exclude webhook from CSRF in `VerifyCsrfToken`:

```php
protected $except = [
    'nimbbl/webhook',
    'nimbbl/callback',
];
```

---

## Debugging Webhooks

Check the log table:

```php
use Nimbbl\Laravel\Models\NimbblPaymentLog;

NimbblPaymentLog::query()
    ->where('event', 'webhook_received')
    ->latest()
    ->limit(10)
    ->get(['id', 'is_successful', 'status_after', 'error_message', 'created_at']);
```

Check Laravel log for signature failures:

```bash
tail -f storage/logs/laravel.log
```

---

## Idempotency

Webhooks may be delivered more than once. Make listeners idempotent:

```php
Order::where('invoice_number', $invoiceId)
    ->whereNull('paid_at')  // only update if not already paid
    ->update(['paid_at' => now()]);
```

Or use database unique constraints on `invoice_id` in your orders table.
