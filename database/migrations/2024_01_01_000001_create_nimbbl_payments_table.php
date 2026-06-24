<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('nimbbl.database.payments_table', 'nimbbl_payments'), function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->nullableMorphs('payable');
            $table->string('invoice_id')->nullable()->index();
            $table->string('nimbbl_order_id')->nullable()->index();
            $table->string('transaction_id')->nullable()->index();
            $table->string('payment_link_id')->nullable()->index();
            $table->string('refund_id')->nullable()->index();
            $table->string('status', 50)->default('pending')->index();
            $table->string('currency', 10)->default('INR');
            $table->decimal('amount_before_tax', 15, 2)->nullable();
            $table->decimal('tax', 15, 2)->nullable();
            $table->decimal('total_amount', 15, 2)->nullable();
            $table->decimal('refund_amount', 15, 2)->nullable();
            $table->string('payment_mode')->nullable();
            $table->string('bank_code')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('customer_name')->nullable();
            $table->json('customer_data')->nullable();
            $table->json('meta')->nullable();
            $table->json('nimbbl_response')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('nimbbl.database.payments_table', 'nimbbl_payments'));
    }
};
