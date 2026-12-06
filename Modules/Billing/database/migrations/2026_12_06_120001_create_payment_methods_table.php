<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riders' saved cards: the payment provider's reference and safe display data only, never a card number.
     * A removed card is soft-deleted, because later steps point holds and ledger rows at it. The last four
     * digits are a string: they can start with 0.
     */
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_profile_id')->constrained();
            $table->string('provider_reference')->unique();
            $table->string('brand');
            $table->char('last4', 4);
            $table->unsignedTinyInteger('exp_month');
            $table->unsignedSmallInteger('exp_year');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('billing_profiles', function (Blueprint $table) {
            $table->foreign('default_payment_method_id')->references('id')->on('payment_methods');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('billing_profiles', function (Blueprint $table) {
            $table->dropForeign(['default_payment_method_id']);
        });

        Schema::dropIfExists('payment_methods');
    }
};
