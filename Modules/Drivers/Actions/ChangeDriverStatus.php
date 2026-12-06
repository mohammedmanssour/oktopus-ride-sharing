<?php

namespace Modules\Drivers\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Drivers\Data\DriverStatusData;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Drivers\Models\DriverStatusChange;
use Modules\Users\Models\User;
use Throwable;

/**
 * The driver moves between online and offline: the driver app's go online and go offline.
 *
 * A driver already in the target status stays as they are, with no new row, so a retry is safe.
 * A busy driver is refused. Otherwise the driver gets a row that replaces their newest row,
 * and the new row becomes the user's loaded driver status.
 *
 * Every status change inserts through here, so the unique indexes guard it (docs/adr/0007-driver-status-is-an-insert-only-history.md):
 * when a parallel change replaced the same row first, the insert fails and the driver gets ParallelStatusChangeException.
 */
class ChangeDriverStatus
{
    use AsFake,
        AsObject;

    /**
     * @throws DriverBusyException
     * @throws ParallelStatusChangeException
     */
    public function handle(User $driver, DriverStatus $target): DriverStatusData
    {
        $current = $driver->currentStatus();

        if ($current->status === $target) {
            return $current;
        }

        if ($current->status === DriverStatus::Busy) {
            throw new DriverBusyException;
        }

        $row = $this->replaceNewestRow($driver, $target);
        $driver->setRelation('currentDriverStatus', $row);

        return DriverStatusData::fromModel($row);
    }

    /**
     * Adds the row that replaces the driver's newest row (none for a driver's first row).
     */
    private function replaceNewestRow(User $driver, DriverStatus $target): DriverStatusChange
    {
        try {
            return $driver->driverStatusChanges()->create([
                'previous_id' => $driver->currentDriverStatus?->id,
                'status' => $target,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->conflictFor($exception);
        }
    }

    /**
     * A violation of one of the two indexes means a parallel change won, by index name.
     */
    private function conflictFor(UniqueConstraintViolationException $exception): Throwable
    {
        return match (true) {
            str_contains($exception->getMessage(), DriverStatusChange::PreviousIndex),
            str_contains($exception->getMessage(), DriverStatusChange::FirstRowIndex) => new ParallelStatusChangeException,
            default => $exception,
        };
    }
}
