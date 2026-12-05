<?php

namespace Modules\Audit\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Shared\Events\AdminAction;

/**
 * Runs one admin action and its audit entry in one transaction (docs/adr/0005-admin-actions-audited-inside-the-transaction.md).
 *
 * Inside the transaction it locks and reloads the record, reads the values before, runs the Action,
 * reads the values after and dispatches the admin action event; the Audit listener writes the entry
 * in a savepoint. A throw while reading the values or running the Action rolls the change back.
 *
 * The setters keep state, so each admin action takes a new instance from make(); never bind it as a singleton.
 */
class AuditAdminAction
{
    private ?Model $record = null;

    private ?Closure $originalUsing = null;

    private ?Closure $changesUsing = null;

    private ?Closure $makeEventUsing = null;

    public static function make(): self
    {
        return new self;
    }

    /**
     * Locks the record's row and reloads the model before the values before are read.
     */
    public function lock(Model $record): self
    {
        $this->record = $record;

        return $this;
    }

    /**
     * Returns the values before the Action. Not set for a create, so the values before are null.
     *
     * @param  Closure(): array<string, mixed>  $originalUsing
     */
    public function setOriginalUsing(Closure $originalUsing): self
    {
        $this->originalUsing = $originalUsing;

        return $this;
    }

    /**
     * Receives the Action's return value and returns the values after it. Required.
     *
     * @param  Closure(mixed): array<string, mixed>  $changesUsing
     */
    public function setChangesUsing(Closure $changesUsing): self
    {
        $this->changesUsing = $changesUsing;

        return $this;
    }

    /**
     * Receives the Action's return value, the values after and the values before (null when
     * setOriginalUsing() was not called), and returns the AdminAction event to dispatch. Required.
     *
     * The parameters stay free, so the caller's closure keeps its own parameter types: an event
     * may want its record's exact value shape, and an update event wants values before that are never null.
     * watch() checks the return value at run time.
     *
     * @param  Closure(never, never, never): AdminAction  $makeEventUsing
     */
    public function makeEventUsing(Closure $makeEventUsing): self
    {
        $this->makeEventUsing = $makeEventUsing;

        return $this;
    }

    /**
     * Runs the Action closure in the transaction and returns its value.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $action
     * @return TResult
     *
     * @throws LogicException when setChangesUsing() or makeEventUsing() was not called; nothing runs then
     * @throws LogicException when the makeEventUsing() closure does not return an AdminAction; the change rolls back
     */
    public function watch(Closure $action): mixed
    {
        if (! $this->changesUsing || ! $this->makeEventUsing) {
            throw new LogicException('Call setChangesUsing() and makeEventUsing() before watch().');
        }

        return DB::transaction(function () use ($action): mixed {
            if ($this->record) {
                $this->lockAndReload($this->record);
            }

            $original = $this->originalUsing ? call_user_func($this->originalUsing) : null;
            $result = call_user_func($action);
            $changes = call_user_func($this->changesUsing, $result);

            $event = call_user_func($this->makeEventUsing, $result, $changes, $original);

            if (! $event instanceof AdminAction) {
                throw new LogicException('The makeEventUsing() closure must return an '.AdminAction::class.'.');
            }

            event($event);

            return $result;
        });
    }

    private function lockAndReload(Model $record): void
    {
        $record->newQueryWithoutScopes()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
        $record->refresh();
    }
}
