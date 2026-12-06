<?php

namespace Modules\Drivers\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Modules\Drivers\database\factories\DriverPositionFactory;
use Modules\Shared\Support\Distance;
use Modules\Shared\Support\Point;
use Modules\Users\Models\User;

/**
 * One entry of a driver's position history: where the driver was when the server received it.
 * Rows are only added, never changed; the newest row is the driver's position.
 *
 * @property int $id
 * @property int $user_id
 * @property float $latitude
 * @property float $longitude
 * @property CarbonInterface $created_at the server time when the position arrived
 * @property-read User $user
 */
class DriverPosition extends Model
{
    /** @use HasFactory<DriverPositionFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /**
     * A position older than this many seconds is stale.
     */
    public const int StaleAfterSeconds = 30;

    /**
     * The haversine distance from a point to the position, in metres, on the mean Earth radius as Distance.
     * least(1, …) keeps a rounding overshoot out of asin()'s range, as Distance does.
     */
    private const string HaversineMetresSql = '2 * ? * asin(least(1, sqrt('
        .'power(sin(radians(driver_positions.latitude - ?) / 2), 2)'
        .' + cos(radians(?)) * cos(radians(driver_positions.latitude)) * power(sin(radians(driver_positions.longitude - ?) / 2), 2)'
        .')))';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'latitude',
        'longitude',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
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
     * Stale when it arrived more than StaleAfterSeconds before now, read from the clock.
     */
    public function isStale(): bool
    {
        return $this->created_at->lt(now()->subSeconds(self::StaleAfterSeconds));
    }

    /**
     * Only each driver's newest position: no position of the same driver has a higher id. Ids grow with each
     * insert, so the highest id is the newest. With the (user_id, id) index each check is one index lookup.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function newest(Builder $query): void
    {
        $query->whereNotExists(fn (QueryBuilder $newer) => $newer
            ->from('driver_positions as newer')
            ->whereColumn('newer.user_id', 'driver_positions.user_id')
            ->whereColumn('newer.id', '>', 'driver_positions.id'));
    }

    /**
     * Only recent positions, the ones that are not stale: received StaleAfterSeconds ago or later, read from the clock.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function recent(Builder $query): void
    {
        $query->where('driver_positions.created_at', '>=', now()->subSeconds(self::StaleAfterSeconds));
    }

    /**
     * Only positions within the given straight-line distance of the point. A latitude and longitude box that
     * holds the whole radius is checked first, so the haversine runs only on positions close enough. A degree of
     * longitude shrinks with the cosine of the latitude, so the box is wider than it is tall away from the equator.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withinMetresOf(Builder $query, Point $point, int $metres): void
    {
        $latitudeDegrees = rad2deg($metres / Distance::EarthRadiusMetres);
        $longitudeDegrees = min(180, rad2deg($metres / (Distance::EarthRadiusMetres * max(cos(deg2rad($point->latitude)), 1e-9))));

        $query
            ->whereBetween('driver_positions.latitude', [$point->latitude - $latitudeDegrees, $point->latitude + $latitudeDegrees])
            ->whereBetween('driver_positions.longitude', [$point->longitude - $longitudeDegrees, $point->longitude + $longitudeDegrees])
            ->whereRaw(self::HaversineMetresSql.' <= ?', [...self::haversineBindings($point), $metres]);
    }

    /**
     * Selects the straight-line distance from the point to the position, in metres, as distance_metres.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function selectDistanceMetresTo(Builder $query, Point $point): void
    {
        $query->selectRaw(self::HaversineMetresSql.' as distance_metres', self::haversineBindings($point));
    }

    /**
     * The bindings of HaversineMetresSql, in order: the Earth radius, the latitude twice and the longitude.
     *
     * @return list<float|int>
     */
    private static function haversineBindings(Point $point): array
    {
        return [Distance::EarthRadiusMetres, $point->latitude, $point->latitude, $point->longitude];
    }

    protected static function newFactory(): DriverPositionFactory
    {
        return DriverPositionFactory::new();
    }
}
