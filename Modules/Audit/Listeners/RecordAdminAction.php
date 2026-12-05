<?php

namespace Modules\Audit\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Audit\Actions\RecordAuditEntry;
use Modules\Shared\Events\AdminAction;
use Throwable;

/**
 * Turns each admin action event into an audit entry, synchronously, after the action committed.
 *
 * A failed write is reported and swallowed: the change already committed, so the admin's
 * request must still succeed. Step 05 calls the action inside the action's transaction and
 * removes this listener.
 *
 * The write runs in its own transaction, a savepoint when one is already open, so a
 * surrounding transaction stays usable when the write fails.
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
