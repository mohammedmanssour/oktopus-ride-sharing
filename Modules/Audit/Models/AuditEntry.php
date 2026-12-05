<?php

namespace Modules\Audit\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Audit\database\factories\AuditEntryFactory;
use Modules\Audit\Exceptions\AuditEntryAppendOnlyException;

/**
 * One admin action in the audit log. Entries are only ever added; none is changed or removed.
 * See docs/adr/0004-own-audit-log-not-spatie-activitylog.md.
 *
 * @property int $id
 * @property ?int $admin_id
 * @property string $action
 * @property string $record_type
 * @property int $record_id
 * @property ?array<string, mixed> $original
 * @property array<string, mixed> $changes
 * @property Carbon $created_at
 */
class AuditEntry extends Model
{
    /** @use HasFactory<AuditEntryFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'admin_id',
        'action',
        'record_type',
        'record_id',
        'original',
        'changes',
    ];

    /**
     * Every update path of the model ends here, with or without model events.
     *
     * @param  Builder<static>  $query
     *
     * @throws AuditEntryAppendOnlyException
     */
    protected function performUpdate(Builder $query): never
    {
        throw AuditEntryAppendOnlyException::cannotUpdate($this->getKey());
    }

    /**
     * Every delete path of the model ends here, with or without model events.
     *
     * @throws AuditEntryAppendOnlyException
     */
    protected function performDeleteOnModel(): never
    {
        throw AuditEntryAppendOnlyException::cannotDelete($this->getKey());
    }

    protected static function newFactory(): AuditEntryFactory
    {
        return AuditEntryFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'original' => 'array',
            'changes' => 'array',
        ];
    }
}
