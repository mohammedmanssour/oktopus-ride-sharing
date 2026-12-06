<?php

namespace Modules\Trips\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Cities\Models\Tariff;
use Modules\Shared\Support\Money;
use Money\Money as PHPMoney;

/**
 * The estimate of a trip from its journey:
 * max(base fare + per-km fare × metres ÷ 1000 + per-minute fare × seconds ÷ 60, minimum fare).
 *
 * Each product is rounded half-up to whole minor units, once. Metres ÷ 1000 is an exact decimal string,
 * so the distance term loses no minor unit. Seconds ÷ 60 has no exact decimal, so the duration term
 * multiplies first and divides by 60 last.
 *
 * An approximate estimate has no predicted duration (null seconds), so it has no per-minute term.
 */
class EstimateTrip
{
    use AsFake,
        AsObject;

    public function handle(Tariff $tariff, int $metres, ?int $seconds): Money
    {
        $distanceFare = $tariff->per_km_fare->multiplyByRatio(bcdiv((string) $metres, '1000', 3));

        $durationFare = $tariff->per_minute_fare->multiply((string) ($seconds ?? 0))->divide('60', PHPMoney::ROUND_HALF_UP);

        $fare = $tariff->base_fare->add($distanceFare, $durationFare);

        return $fare->max($fare, $tariff->minimum_fare);
    }
}
