<?php

namespace Modules\Audit\Contracts;

/**
 * A record whose admin actions leave audit entries.
 *
 * The record's own module decides what goes in the audit log, so Audit never learns its columns.
 */
interface Auditable
{
    /**
     * The record's values in an audit entry: an allow-list, so a column added later never leaks into
     * the audit log. Never holds a secret, a password hash or a token. Must read fresh values, so the
     * values taken before and after a change differ when the change is real.
     *
     * @return array<string, mixed>
     */
    public function toAuditableArray(): array;
}
