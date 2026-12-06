<?php

namespace Modules\Drivers\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Drivers\database\factories\DriverStatusChangeFactory;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Users\Models\User;

/**
 * One entry of a driver's status history: from created_at, the driver was in this status.
 * Rows are only added, never changed or removed; the newest row is the driver status
 * (docs/adr/0007-driver-status-is-an-insert-only-history.md).
 *
 * @property int $id
 * @property int $user_id
 * @property ?int $previous_id the row this one replaces, null for a driver's first row
 * @property DriverStatus $status
 * @property CarbonInterface $created_at
 * @property-read User $user
 */
class DriverStatusChange extends Model
{
    /** @use HasFactory<DriverStatusChangeFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /**
     * One row can replace a given row: of two parallel changes, one insert succeeds.
     */
    public const string PreviousIndex = 'driver_status_changes_previous_unique';

    /**
     * One first row (previous_id null) per driver.
     */
    public const string FirstRowIndex = 'driver_status_changes_first_row_unique';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'previous_id',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DriverStatus::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Adds the row that replaces the driver's newest row ($latest, null when they have none).
     * Every status change goes through here, so the unique indexes guard it (ADR 0007):
     * when a parallel change replaced the same row first, the insert fails and the driver gets a conflict.
     *
     * @throws ParallelStatusChangeException
     */
    public static function replace(User $driver, ?self $latest, DriverStatus $status): self
    {
        try {
            return static::query()->create([
                'user_id' => $driver->id,
                'previous_id' => $latest?->id,
                'status' => $status,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw static::isParallelChange($exception) ? new ParallelStatusChangeException : $exception;
        }
    }

    /**
     * A violation of one of the two indexes means a parallel change won, by index name.
     */
    private static function isParallelChange(UniqueConstraintViolationException $exception): bool
    {
        return str_contains($exception->getMessage(), self::PreviousIndex)
            || str_contains($exception->getMessage(), self::FirstRowIndex);
    }

    protected static function newFactory(): DriverStatusChangeFactory
    {
        return DriverStatusChangeFactory::new();
    }
}
