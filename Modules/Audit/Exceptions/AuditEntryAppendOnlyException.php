<?php

namespace Modules\Audit\Exceptions;

use LogicException;

/**
 * The audit log is append-only: an entry is never changed or removed.
 */
class AuditEntryAppendOnlyException extends LogicException
{
    public static function cannotUpdate(int $auditEntryId): self
    {
        return new self("Audit entry [{$auditEntryId}] cannot be updated. The audit log is append-only.");
    }

    public static function cannotDelete(int $auditEntryId): self
    {
        return new self("Audit entry [{$auditEntryId}] cannot be deleted. The audit log is append-only.");
    }
}
