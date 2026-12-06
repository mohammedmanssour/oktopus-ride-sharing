<?php

namespace Modules\Drivers\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Drivers\database\factories\DriverPositionFactory;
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

    protected static function newFactory(): DriverPositionFactory
    {
        return DriverPositionFactory::new();
    }
}
