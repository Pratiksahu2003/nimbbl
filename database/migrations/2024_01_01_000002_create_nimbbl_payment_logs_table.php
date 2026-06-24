<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('nimbbl.database.logs_table', 'nimbbl_payment_logs'), function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('nimbbl_payment_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('event', 80)->index();
            $table->string('source', 40)->default('api')->index();
            $table->string('status_before', 50)->nullable();
            $table->string('status_after', 50)->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->boolean('is_successful')->default(true)->index();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('nimbbl_payment_id')
                ->references('id')
                ->on(config('nimbbl.database.payments_table', 'nimbbl_payments'))
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('nimbbl.database.logs_table', 'nimbbl_payment_logs'));
    }
};
