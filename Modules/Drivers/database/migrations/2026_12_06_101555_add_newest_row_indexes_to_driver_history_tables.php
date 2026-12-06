<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes for the nearby-driver query. (user_id, id) finds a driver's newest row, and checks that no newer row
     * exists, with one index lookup. created_at lets the query start from the positions that are not stale.
     */
    public function up(): void
    {
        Schema::table('driver_positions', function (Blueprint $table) {
            $table->index(['user_id', 'id']);
            $table->index('created_at');
        });

        Schema::table('driver_status_changes', function (Blueprint $table) {
            $table->index(['user_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('driver_positions', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'id']);
            $table->dropIndex(['created_at']);
        });

        Schema::table('driver_status_changes', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'id']);
        });
    }
};
