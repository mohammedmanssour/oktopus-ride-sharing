<?php

namespace Modules\Audit\Actions;

use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Audit\Contracts\Auditable;
use Modules\Audit\Models\AuditEntry;
use Modules\Users\Models\User;

/**
 * Writes one audit entry for one admin action. An action that changed nothing leaves no entry.
 */
class RecordAuditEntry
{
    use AsFake,
        AsObject;

    /**
     * @param  User  $admin  the admin who acted
     * @param  string  $action  what was done, in the form {record}.{past-tense verb}
     * @param  Model&Auditable  $record  the record the action changed
     * @param  array<string, mixed>  $changes  the record's audit values after the action
     * @param  array<string, mixed>|null  $original  the record's audit values before the action; null when the action created it
     */
    public function handle(User $admin, string $action, Model&Auditable $record, array $changes, ?array $original = null): ?AuditEntry
    {
        if ($original === $changes) {
            return null;
        }

        return AuditEntry::query()->create([
            'admin_id' => $admin->getKey(),
            'action' => $action,
            'record_type' => $record->getMorphClass(),
            'record_id' => $record->getKey(),
            'original' => $original,
            'changes' => $changes,
        ]);
    }
}
