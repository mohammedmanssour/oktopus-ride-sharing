<?php

namespace Modules\Cities\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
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
class City extends Model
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

    public static function transformer(): CityTransformer
    {
        return new CityTransformer;
    }

    protected static function newFactory(): CityFactory
    {
        return CityFactory::new();
    }
}
