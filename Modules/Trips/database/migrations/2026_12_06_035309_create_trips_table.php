<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riders' trips. A trip keeps the tariff it was priced with (ADR 0003), the distance and the predicted
     * duration the estimate used, and its estimate in the tariff's currency. An approximate estimate used the
     * straight-line distance and has no predicted duration. A rider has one open trip at most: a partial unique
     * index on the rider for the open statuses, so of two parallel requests one insert succeeds.
     */
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rider_id')->constrained('users');
            $table->foreignId('city_id')->constrained();
            $table->foreignId('tariff_id')->constrained();
            $table->decimal('pickup_latitude', 10, 7);
            $table->decimal('pickup_longitude', 10, 7);
            $table->decimal('dropoff_latitude', 10, 7);
            $table->decimal('dropoff_longitude', 10, 7);
            $table->unsignedInteger('distance_metres');
            $table->unsignedInteger('predicted_seconds')->nullable();
            $table->char('currency', 3);
            $table->unsignedInteger('estimate');
            $table->boolean('estimate_is_approximate')->default(false);
            $table->string('status');
            $table->timestamps();
        });

        DB::statement("create unique index trips_open_rider_unique on trips (rider_id) where status in ('requested', 'matched', 'en_route', 'in_progress')");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trips');
    }
};
