<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The ledger: one row for each money movement (ADR 0010). A row is never removed; only its status,
     * provider reference, failure code and settle time change. The unique idempotency key is written before
     * the call to the payment provider, so the same request never has two rows.
     *
     * The payment method is null when the rider had none. The two indexes serve "the payments of a trip" and
     * "the unpaid trips of a rider".
     */
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained();
            $table->foreignId('billing_profile_id')->constrained();
            $table->foreignId('payment_method_id')->nullable()->constrained();
            $table->string('type');
            $table->string('status');
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->string('idempotency_key')->unique();
            $table->string('provider_reference')->nullable();
            $table->string('failure_code')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['trip_id', 'type', 'status']);
            $table->index(['billing_profile_id', 'type', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};
