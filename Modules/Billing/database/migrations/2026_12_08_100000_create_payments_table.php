<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row for each payment of a trip: who pays, with which card, how much, and the payment provider's
     * id for it. A trip can have more than one payment. The provider's id is null until the provider answers.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained();
            $table->foreignId('billing_profile_id')->constrained();
            $table->foreignId('payment_method_id')->constrained();
            $table->char('currency', 3);
            $table->unsignedInteger('amount');
            $table->string('status');
            $table->string('provider_reference_id')->nullable()->unique();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
