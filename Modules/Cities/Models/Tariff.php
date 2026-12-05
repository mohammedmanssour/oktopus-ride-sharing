<?php

namespace Modules\Cities\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Cities\Data\TariffData;
use Modules\Cities\database\factories\TariffFactory;
use Modules\Cities\Exceptions\TariffImmutableException;
use Modules\Shared\Casts\Money as MoneyCast;
use Modules\Shared\Casts\Percentage as PercentageCast;
use Modules\Shared\Support\Money;
use Modules\Shared\Support\Percentage;

/**
 * One set of prices for a city. A tariff is never updated; a new price is a new tariff.
 * See docs/adr/0003-immutable-tariffs.md.
 *
 * @property int $id
 * @property int $city_id
 * @property string $currency
 * @property Money $base_fare
 * @property Money $per_km_fare
 * @property Money $per_minute_fare
 * @property Money $minimum_fare
 * @property Percentage $platform_fee
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read City $city
 */
class Tariff extends Model
{
    /** @use HasFactory<TariffFactory> */
    use HasFactory;

    /**
     * The currency comes first, so the Money casts check each fare against it.
     *
     * @var list<string>
     */
    protected $fillable = [
        'currency',
        'base_fare',
        'per_km_fare',
        'per_minute_fare',
        'minimum_fare',
        'platform_fee',
    ];

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * Whether this tariff has exactly the given currency, fares and platform fee.
     */
    public function equals(TariffData $prices): bool
    {
        if ($this->currency !== $prices->currency || $this->platform_fee->basisPoints !== $prices->platform_fee->basisPoints) {
            return false;
        }

        $given = $prices->toArray();

        foreach (['base_fare', 'per_km_fare', 'per_minute_fare', 'minimum_fare'] as $fare) {
            if ($this->getAttribute($fare)->getAmount() !== $given[$fare]->getAmount()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every update path of the model ends here, with or without model events.
     *
     * @param  Builder<static>  $query
     *
     * @throws TariffImmutableException
     */
    protected function performUpdate(Builder $query): never
    {
        throw TariffImmutableException::cannotUpdate($this->getKey());
    }

    protected static function newFactory(): TariffFactory
    {
        return TariffFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_fare' => MoneyCast::class.':currency',
            'per_km_fare' => MoneyCast::class.':currency',
            'per_minute_fare' => MoneyCast::class.':currency',
            'minimum_fare' => MoneyCast::class.':currency',
            'platform_fee' => PercentageCast::class,
        ];
    }
}
