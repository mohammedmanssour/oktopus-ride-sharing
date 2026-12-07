<?php

namespace Modules\Trips\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Modules\Billing\Concerns\HasPayments;
use Modules\Billing\Models\LedgerEntry;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;
use Modules\Shared\Casts\Money as MoneyCast;
use Modules\Shared\Casts\NullableMoney as NullableMoneyCast;
use Modules\Shared\Casts\Point as PointCast;
use Modules\Shared\Support\Money;
use Modules\Shared\Support\Point;
use Modules\Trips\database\factories\TripFactory;
use Modules\Trips\Enums\TripCancellationReason;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Transformers\TripTransformer;
use Modules\Users\Models\User;

/**
 * A ride a rider asks for, from a pickup point to a drop-off point. It keeps the tariff it was
 * priced with (ADR 0003), so its estimate never changes after the request.
 *
 * @property int $id
 * @property int $rider_id
 * @property ?int $driver_id the driver who accepted the trip; null until the match
 * @property int $city_id
 * @property int $tariff_id
 * @property Point $pickup
 * @property Point $dropoff
 * @property int $distance_metres the distance the estimate used, in whole metres: the road distance, or the straight-line distance when the estimate is approximate
 * @property ?int $predicted_seconds the predicted duration the estimate used, in whole seconds; null when the estimate is approximate
 * @property string $currency the tariff's currency
 * @property Money $estimate
 * @property bool $estimate_is_approximate whether the maps provider gave no journey, so the estimate used the straight-line distance
 * @property TripStatus $status
 * @property ?Carbon $matched_at when a driver accepted the trip; null until the match
 * @property ?Carbon $cancelled_at when the trip was cancelled; null until the cancel
 * @property ?TripCancellationReason $cancellation_reason why the trip was cancelled; null until the cancel
 * @property ?Carbon $departed_at when the driver left for the pickup point; null until the departure
 * @property ?Carbon $picked_up_at when the rider got in; null until the pickup
 * @property ?Carbon $completed_at when the trip ended; null until the completion
 * @property ?Money $final_fare the fare from the trip's distance and the time from pickup to completion; null until the completion
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read User $rider
 * @property-read ?User $driver
 * @property-read City $city
 * @property-read Tariff $tariff
 * @property-read ?LedgerEntry $latestPayment the trip's newest payment; null until the completion
 */
class Trip extends Model
{
    /** @use HasFactory<TripFactory> */
    use HasFactory,
        HasPayments;

    /**
     * One open trip per rider.
     */
    public const string OpenRiderIndex = 'trips_open_rider_unique';

    /**
     * The shortest distance a rider may request: by road, or in a straight line during the fallback.
     */
    public const int MinimumDistanceMetres = 100;

    /**
     * The longest distance a rider may request: by road, or in a straight line during the fallback.
     */
    public const int MaximumDistanceMetres = 200_000;

    /**
     * The currency comes before the estimate, so the Money cast checks the estimate against it.
     *
     * @var list<string>
     */
    protected $fillable = [
        'rider_id',
        'driver_id',
        'city_id',
        'tariff_id',
        'pickup',
        'dropoff',
        'distance_metres',
        'predicted_seconds',
        'currency',
        'estimate',
        'estimate_is_approximate',
        'status',
        'matched_at',
        'cancelled_at',
        'cancellation_reason',
        'departed_at',
        'picked_up_at',
        'completed_at',
        'final_fare',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pickup' => PointCast::class,
            'dropoff' => PointCast::class,
            'distance_metres' => 'integer',
            'predicted_seconds' => 'integer',
            'estimate' => MoneyCast::class.':currency',
            'estimate_is_approximate' => 'boolean',
            'status' => TripStatus::class,
            'matched_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancellation_reason' => TripCancellationReason::class,
            'departed_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'completed_at' => 'datetime',
            'final_fare' => NullableMoneyCast::class.':currency',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    /**
     * The driver who accepted the trip, from the match on.
     *
     * @return BelongsTo<User, $this>
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return BelongsTo<Tariff, $this>
     */
    public function tariff(): BelongsTo
    {
        return $this->belongsTo(Tariff::class);
    }

    /**
     * Only trips at the given status, or at one of the given statuses.
     *
     * @param  Builder<self>  $query
     * @param  TripStatus|list<TripStatus>  $status
     */
    #[Scope]
    protected function status(Builder $query, TripStatus|array $status): void
    {
        if (is_array($status)) {
            $query->whereIn('status', $status);

            return;
        }

        $query->where('status', $status);
    }

    /**
     * Only open trips: not completed and not cancelled.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->status(TripStatus::open());
    }

    /**
     * Only the trips a driver may view: any requested trip, and every trip they drive, at any status.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleToDriver(Builder $query, User $driver): void
    {
        $query->where(fn (Builder $visible) => $visible
            ->status(TripStatus::Requested)
            ->orWhere('driver_id', $driver->id));
    }

    /**
     * Moves the trip to the target status with one conditional update on the status it was loaded with,
     * and sets the given columns with it. The move must be in the table of TripStatus::canMoveTo().
     *
     * When the update changes the row, the loaded trip takes the same values, updated_at too. When a parallel change
     * moved the row first, the update changes nothing, and the loaded trip stays as it was.
     *
     * @param  array<string, mixed>  $values  the columns that change with the status, such as the time of the move
     * @return bool whether this call moved the trip: false when the table forbids the move, or when a parallel change won
     */
    public function moveTo(TripStatus $target, array $values = []): bool
    {
        if (! $this->status->canMoveTo($target)) {
            return false;
        }

        $move = ['status' => $target, ...$values];
        $updatedAt = $this->freshTimestamp();

        $moved = self::query()
            ->whereKey($this->id)
            ->status($this->status)
            ->update([...$this->castForUpdate($move), $this->getUpdatedAtColumn() => $updatedAt]) === 1;

        if ($moved) {
            $this->fill($move)->setUpdatedAt($updatedAt)->syncOriginal();
        }

        return $moved;
    }

    /**
     * The values as the columns store them, through the casts, because a query update skips the casts.
     * A copy of the trip sets them, so the Money cast checks each amount against the trip's currency.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function castForUpdate(array $values): array
    {
        return Arr::only($this->replicate()->fill($values)->getAttributes(), array_keys($values));
    }

    public function isRequested(): bool
    {
        return $this->status === TripStatus::Requested;
    }

    /**
     * Whether the user is the driver who accepted the trip. Nobody is, before the match.
     */
    public function isDriver(User $driver): bool
    {
        return $this->driver_id === $driver->id;
    }

    /**
     * Whether the user is the rider who requested the trip.
     */
    public function isRider(User $rider): bool
    {
        return $this->rider_id === $rider->id;
    }

    public static function transformer(): TripTransformer
    {
        return new TripTransformer;
    }

    protected static function newFactory(): TripFactory
    {
        return TripFactory::new();
    }
}
