<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A user's applications to become a driver. Applying again makes a new row, so the
     * two race rules are partial unique indexes: one pending application per user, and
     * one licence number among pending and approved applications.
     */
    public function up(): void
    {
        Schema::create('driver_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('vehicle_plate', 32);
            $table->string('licence_number', 32);
            $table->date('licence_expires_at');
            $table->string('licence_image');
            $table->string('status');
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });

        DB::statement("create unique index driver_applications_pending_user_unique on driver_applications (user_id) where status = 'pending'");
        DB::statement("create unique index driver_applications_active_licence_unique on driver_applications (licence_number) where status in ('pending', 'approved')");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('driver_applications');
    }
};
