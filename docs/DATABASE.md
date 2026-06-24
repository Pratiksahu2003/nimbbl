# Database & Payment Logs

How the package stores payment data and user activity logs.

**Author:** Pratik Sahu · pratiksahu1535@gmail.com

---

## Overview

Two tables work together:

| Table | Role |
|-------|------|
| `nimbbl_payments` | **Master record** — one row per order/payment |
| `nimbbl_payment_logs` | **Audit trail** — every API call, webhook, status change |

This separation lets you query current payment state from one table while keeping a full immutable history in the log table.

---

## `nimbbl_payments` Schema

| Column | Type | Description |
|--------|------|-------------|
| `id` | bigint | Primary key |
| `user_id` | bigint | Laravel user who initiated payment (nullable) |
| `payable_type` | string | Morph type — link to your `Order` model (nullable) |
| `payable_id` | bigint | Morph ID (nullable) |
| `invoice_id` | string | Your invoice/reference number |
| `nimbbl_order_id` | string | Nimbbl order ID |
| `transaction_id` | string | Nimbbl transaction ID after payment |
| `payment_link_id` | string | If created via payment link |
| `refund_id` | string | Nimbbl refund ID |
| `status` | string | `pending`, `created`, `initiated`, `succeeded`, `failed`, `refunded`, etc. |
| `currency` | string | Default `INR` |
| `amount_before_tax` | decimal | Pre-tax amount |
| `tax` | decimal | Tax amount |
| `total_amount` | decimal | Total payable |
| `refund_amount` | decimal | Refunded amount |
| `payment_mode` | string | e.g. `upi`, `net_banking`, `card` |
| `bank_code` | string | Bank code if applicable |
| `customer_email` | string | Customer email |
| `customer_phone` | string | Customer phone |
| `customer_name` | string | Customer full name |
| `customer_data` | json | Full user object from create order |
| `meta` | json | Extra metadata |
| `nimbbl_response` | json | Latest Nimbbl API response (sanitized) |
| `paid_at` | timestamp | When payment succeeded |
| `refunded_at` | timestamp | When refund was processed |
| `created_at` | timestamp | Record created |
| `updated_at` | timestamp | Last updated |

### Custom table name

```env
NIMBBL_PAYMENTS_TABLE=my_payments
```

---

## `nimbbl_payment_logs` Schema

| Column | Type | Description |
|--------|------|-------------|
| `id` | bigint | Primary key |
| `nimbbl_payment_id` | bigint | FK to `nimbbl_payments` (nullable) |
| `user_id` | bigint | User who triggered the action |
| `event` | string | Event type (see below) |
| `source` | string | `api`, `webhook`, `callback` |
| `status_before` | string | Payment status before action |
| `status_after` | string | Payment status after action |
| `request_payload` | json | Request sent (sanitized) |
| `response_payload` | json | Response received (sanitized) |
| `ip_address` | string | Client IP (webhooks/callbacks) |
| `user_agent` | text | HTTP user agent |
| `is_successful` | boolean | Whether action succeeded |
| `error_code` | string | Nimbbl error code if failed |
| `error_message` | text | Error message if failed |
| `notes` | text | Optional notes |
| `created_at` | timestamp | When log was created |

### Custom table name

```env
NIMBBL_LOGS_TABLE=my_payment_logs
```

---

## Event Types

| Event | Trigger |
|-------|---------|
| `order_created` | `Nimbbl::createOrder()` |
| `order_retrieved` | `Nimbbl::getOrder()` |
| `payment_initiated` | `Nimbbl::initiatePayment()` |
| `payment_completed` | `Nimbbl::completePayment()` |
| `otp_resent` | `Nimbbl::resendPaymentOtp()` |
| `transaction_enquiry` | `Nimbbl::transactionEnquiry()` |
| `refund_initiated` | `Nimbbl::refund()` |
| `payment_link_created` | `Nimbbl::createPaymentLink()` |
| `payment_link_updated` | `Nimbbl::updatePaymentLink()` |
| `webhook_received` | POST `/nimbbl/webhook` |
| `callback_received` | GET/POST `/nimbbl/callback` |
| `status_changed` | Any status transition |
| `api_error` | Failed API response |

---

## Status Values

Normalized by `PaymentStatus` enum:

| Status | Meaning |
|--------|---------|
| `pending` | Initial state |
| `created` | Order created on Nimbbl |
| `initiated` | Payment flow started |
| `processing` | In progress |
| `succeeded` | Payment successful |
| `failed` | Payment failed |
| `cancelled` | Cancelled by user/system |
| `refunded` | Full refund processed |
| `partial_refund` | Partial refund processed |

```php
use Nimbbl\Laravel\Enums\PaymentStatus;

PaymentStatus::isPaid('succeeded'); // true
PaymentStatus::normalize('success'); // 'succeeded'
```

---

## Query Examples

### Admin dashboard — recent payments

```php
use Nimbbl\Laravel\Models\NimbblPayment;

NimbblPayment::query()
    ->with('user', 'logs')
    ->latest()
    ->paginate(25);
```

### User payment history

```php
Nimbbl::payments()
    ->where('user_id', auth()->id())
    ->where('status', 'succeeded')
    ->latest('paid_at')
    ->get();
```

### User activity log (separate audit table)

```php
Nimbbl::logsForUser(auth()->id())
    ->where('event', 'refund_initiated')
    ->latest()
    ->get();
```

### Payment timeline

```php
$payment = Nimbbl::findPayment($id);

$timeline = $payment->logs()
    ->orderBy('created_at')
    ->get(['event', 'status_before', 'status_after', 'source', 'created_at']);
```

### Failed payments today

```php
Nimbbl::payments()
    ->where('status', 'failed')
    ->whereDate('created_at', today())
    ->count();
```

### Link payment to your Order model

```php
$order = Order::find(1);

Nimbbl::createOrder(
    payload: [/* ... */],
    userId: auth()->id(),
    payable: $order  // sets payable_type + payable_id
);

// Reverse relation on your Order model:
public function nimbblPayments()
{
    return $this->morphMany(\Nimbbl\Laravel\Models\NimbblPayment::class, 'payable');
}
```

---

## Data Sanitization

These keys are **automatically redacted** before storage in log payloads:

- `token`, `order_token`
- `access_key`, `access_secret`
- `otp`, `card_number`, `cvv`

Configure additional keys in `config/nimbbl.php`:

```php
'hidden_log_keys' => [
    'token',
    'order_token',
    // add your own...
],
```

---

## Disable Database Logging

```env
NIMBBL_DATABASE_LOGGING=false
```

API calls still work; nothing is written to the database.

---

## Migrations

Auto-loaded from the package. To publish into your app:

```bash
php artisan vendor:publish --tag=nimbbl-migrations
php artisan migrate
```
