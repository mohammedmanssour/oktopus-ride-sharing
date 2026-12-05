<?php

namespace Modules\Cities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Audit\Contracts\Auditable;
use Modules\Cities\database\factories\CityFactory;
use Modules\Cities\Transformers\CityTransformer;

/**
 * A place where the service runs. It points to its current tariff.
 *
 * @property int $id
 * @property string $name
 * @property ?int $current_tariff_id
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read ?Tariff $currentTariff
 */
class City extends Model implements Auditable
{
    /** @use HasFactory<CityFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
    ];

    /**
     * @return BelongsTo<Tariff, $this>
     */
    public function currentTariff(): BelongsTo
    {
        return $this->belongsTo(Tariff::class, 'current_tariff_id');
    }

    /**
     * @return HasMany<Tariff, $this>
     */
    public function tariffs(): HasMany
    {
        return $this->hasMany(Tariff::class);
    }

    /**
     * The city's values in an audit entry: its name and the whole current tariff.
     * Holds the whole current tariff, with the fares in minor units and the platform fee in basis points.
     * Reads the tariff from the database, so the values are fresh before and after a change, without touching the loaded relations.
     *
     * @return array{name: string, tariff: ?array{id: int, currency: string, base_fare: int, per_km_fare: int, per_minute_fare: int, minimum_fare: int, platform_fee: int}}
     */
    public function toAuditableArray(): array
    {
        $tariff = $this->currentTariff()->first();

        return [
            'name' => $this->name,
            'tariff' => ! $tariff ? null : [
                'id' => $tariff->id,
                'currency' => $tariff->currency,
                'base_fare' => (int) $tariff->base_fare->getAmount(),
                'per_km_fare' => (int) $tariff->per_km_fare->getAmount(),
                'per_minute_fare' => (int) $tariff->per_minute_fare->getAmount(),
                'minimum_fare' => (int) $tariff->minimum_fare->getAmount(),
                'platform_fee' => $tariff->platform_fee->basisPoints,
            ],
        ];
    }

    public static function transformer(): CityTransformer
    {
        return new CityTransformer;
    }

    protected static function newFactory(): CityFactory
    {
        return CityFactory::new();
    }
}
