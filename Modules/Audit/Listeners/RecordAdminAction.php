<?php

namespace Modules\Audit\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Audit\Actions\RecordAuditEntry;
use Modules\Shared\Events\AdminAction;
use Throwable;

/**
 * Turns each admin action event into an audit entry, synchronously, inside the admin action's
 * transaction (Modules\Audit\Support\AuditAdminAction opens it).
 *
 * The write runs in its own transaction, a savepoint, so a failed write rolls back alone and the
 * admin change still commits. A failed write is reported and swallowed: the audit log never blocks
 * an admin. See docs/adr/0005-admin-actions-audited-inside-the-transaction.md.
 */
class RecordAdminAction
{
    public function handle(AdminAction $event): void
    {
        try {
            DB::transaction(fn () => RecordAuditEntry::make()->handle(
                $event->admin,
                $event->action(),
                $event->record,
                $event->changes,
                $event->original,
            ));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
