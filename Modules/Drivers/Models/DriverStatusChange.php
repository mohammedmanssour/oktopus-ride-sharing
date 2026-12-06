<?php

namespace Modules\Drivers\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Modules\Drivers\database\factories\DriverStatusChangeFactory;
use Modules\Drivers\Enums\DriverStatus;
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
     * Only each driver's newest row, their driver status: no row of the same driver has a higher id. Ids grow
     * with each insert, so the highest id is the newest. With the (user_id, id) index each check is one index lookup.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function newest(Builder $query): void
    {
        $query->whereNotExists(fn (QueryBuilder $newer) => $newer
            ->from('driver_status_changes as newer')
            ->whereColumn('newer.user_id', 'driver_status_changes.user_id')
            ->whereColumn('newer.id', '>', 'driver_status_changes.id'));
    }

    /**
     * Only rows at the given status.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function status(Builder $query, DriverStatus $status): void
    {
        $query->where('status', $status);
    }

    protected static function newFactory(): DriverStatusChangeFactory
    {
        return DriverStatusChangeFactory::new();
    }
}
