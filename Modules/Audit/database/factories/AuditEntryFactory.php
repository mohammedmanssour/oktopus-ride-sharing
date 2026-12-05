<?php

namespace Modules\Audit\database\factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Audit\Models\AuditEntry;
use Modules\Users\Models\User;

/**
 * Makes an admin grant entry: an admin made a rider an admin.
 *
 * @extends Factory<AuditEntry>
 */
class AuditEntryFactory extends Factory
{
    protected $model = AuditEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'admin_id' => User::factory(),
            'action' => 'user.admin_granted',
            'record_type' => User::morphName(),
            'record_id' => User::factory(),
            'original' => ['roles' => ['rider']],
            'changes' => ['roles' => ['admin', 'rider']],
        ];
    }
}
