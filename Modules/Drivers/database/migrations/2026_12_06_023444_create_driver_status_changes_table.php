<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The status history of drivers: rows are only added, and the newest is the driver status
     * (docs/adr/0007-driver-status-is-an-insert-only-history.md). Each row names the row it
     * replaces; the two unique indexes let only one of two parallel changes insert.
     */
    public function up(): void
    {
        Schema::create('driver_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('previous_id')->nullable()->constrained('driver_status_changes');
            $table->string('status');
            $table->timestamp('created_at');

            $table->unique('previous_id', 'driver_status_changes_previous_unique');
        });

        DB::statement('create unique index driver_status_changes_first_row_unique on driver_status_changes (user_id) where previous_id is null');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('driver_status_changes');
    }
};
