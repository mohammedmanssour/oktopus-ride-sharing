<?php

namespace Modules\Shared\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Audit\Contracts\Auditable;
use Modules\Users\Models\User;

/**
 * An event published inside an admin action's transaction, by Modules\Audit\Support\AuditAdminAction.
 * The Audit module turns each one into an audit entry in the same transaction. A listener that sends
 * email, calls an outside service or queues a job waits for the commit: a sync listener implements
 * ShouldHandleEventsAfterCommit, a queued listener implements ShouldQueueAfterCommit (Laravel ignores
 * ShouldHandleEventsAfterCommit on a ShouldQueue listener).
 *
 * It lives in Shared so the acting modules do not depend on Audit. Each module defines its record's
 * audit values as an allow-list; they never hold a secret, a password hash or a token.
 */
abstract class AdminAction
{
    use Dispatchable;

    /**
     * @param  User  $admin  the admin who acted, passed explicitly so the listener never reads the request
     * @param  Model&Auditable  $record  the record the action changed
     * @param  array<string, mixed>  $changes  the record's audit values after the action
     * @param  array<string, mixed>|null  $original  the record's audit values before the action; null when the action created it
     */
    public function __construct(
        public readonly User $admin,
        public readonly Model&Auditable $record,
        public readonly array $changes,
        public readonly ?array $original = null,
    ) {}

    /**
     * What was done, in the form {record}.{past-tense verb}, such as city.created.
     */
    abstract public function action(): string;
}
