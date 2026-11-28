<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A city points to its current tariff; a tariff belongs to its city. See docs/adr/0003-immutable-tariffs.md.
     */
    public function up(): void
    {
        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedBigInteger('current_tariff_id')->nullable();
            $table->timestamps();
        });

        Schema::create('tariffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained();
            $table->char('currency', 3);
            $table->unsignedInteger('base_fare');
            $table->unsignedInteger('per_km_fare');
            $table->unsignedInteger('per_minute_fare');
            $table->unsignedInteger('minimum_fare');
            $table->unsignedSmallInteger('platform_fee');
            $table->timestamps();
        });

        Schema::table('cities', function (Blueprint $table) {
            $table->foreign('current_tariff_id')->references('id')->on('tariffs');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            $table->dropForeign(['current_tariff_id']);
        });

        Schema::dropIfExists('tariffs');
        Schema::dropIfExists('cities');
    }
};
