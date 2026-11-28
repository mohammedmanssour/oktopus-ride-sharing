<?php

namespace Modules\Shared\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Support\Money as SupportMoney;
use Money\Currency;
use Money\Money as PHPMoney;

class Money implements CastsAttributes
{
    public bool $withoutObjectCaching = true;

    public Currency $currency;

    public function __construct(
        ?string $currency = null
    ) {
        if (is_null($currency)) {
            $currency = config('app.currency');
        }

        $this->currency = new Currency($currency);
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): ?SupportMoney
    {
        if (! $value) {
            return SupportMoney::zero($this->currency);
        }

        return SupportMoney::fromInt($value, $this->currency);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes)
    {
        if (is_null($value)) {
            return null;
        }

        if (($value instanceof SupportMoney) || ($value instanceof PHPMoney)) {
            return $value->getAmount();
        }

        return SupportMoney::fromDecimal($value)->getAmount();
    }
}
