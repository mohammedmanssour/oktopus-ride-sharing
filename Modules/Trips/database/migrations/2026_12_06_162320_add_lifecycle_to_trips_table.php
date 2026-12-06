<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The time of each move after the match, and the final fare in the trip's currency. Each one is null
     * until its move: departed_at at the departure, picked_up_at at the pickup, completed_at and final_fare
     * at the completion.
     */
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->timestamp('departed_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('final_fare')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['departed_at', 'picked_up_at', 'completed_at', 'final_fare']);
        });
    }
};
