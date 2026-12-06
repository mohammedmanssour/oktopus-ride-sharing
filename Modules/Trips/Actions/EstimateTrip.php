<?php

namespace Modules\Trips\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Cities\Models\Tariff;
use Modules\Shared\Support\Money;

/**
 * The estimate of a trip from its distance: max(base fare + per-km fare × metres ÷ 1000, minimum fare).
 * Metres ÷ 1000 is an exact decimal string, so the product loses no minor unit; it is rounded half-up
 * to whole minor units. Step 11 adds the per-minute term.
 */
class EstimateTrip
{
    use AsFake,
        AsObject;

    public function handle(Tariff $tariff, int $metres): Money
    {
        $distanceFare = $tariff->per_km_fare->multiplyByRatio(bcdiv((string) $metres, '1000', 3));

        $fare = $tariff->base_fare->add($distanceFare);

        return $fare->max($fare, $tariff->minimum_fare);
    }
}
