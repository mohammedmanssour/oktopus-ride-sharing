<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A user has at most one approved application: it is their driver profile (docs/adr/0006-driver-profile-is-the-approved-application.md).
     */
    public function up(): void
    {
        DB::statement("create unique index driver_applications_approved_user_unique on driver_applications (user_id) where status = 'approved'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('drop index if exists driver_applications_approved_user_unique');
    }
};
