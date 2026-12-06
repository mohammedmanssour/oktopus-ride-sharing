<?php

namespace Modules\Trips\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Cities\Models\City;
use Modules\Cities\Models\Tariff;
use Modules\Shared\Casts\Money as MoneyCast;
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
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read User $rider
 * @property-read ?User $driver
 * @property-read City $city
 * @property-read Tariff $tariff
 */
class Trip extends Model
{
    /** @use HasFactory<TripFactory> */
    use HasFactory;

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
     * Only trips at the given status.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function status(Builder $query, TripStatus $status): void
    {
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
        $query->whereIn('status', TripStatus::open());
    }

    public function isRequested(): bool
    {
        return $this->status === TripStatus::Requested;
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
