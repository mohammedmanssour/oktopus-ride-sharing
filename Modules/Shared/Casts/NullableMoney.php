<?php

namespace Modules\Shared\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\Shared\Support\Money as SupportMoney;
use Money\Money as PHPMoney;

/**
 * Casts minor units to Money, for a money that is not known yet, such as a trip's final fare before
 * completion: a null value reads as null, not as zero. Every other value goes through the Money cast,
 * with the same currency column argument, e.g. NullableMoney::class.':currency'.
 *
 * @implements CastsAttributes<?SupportMoney, SupportMoney|PHPMoney|int|string|null>
 */
class NullableMoney implements CastsAttributes
{
    public bool $withoutObjectCaching = true;

    private Money $money;

    public function __construct(?string $currencyColumn = null)
    {
        $this->money = new Money($currencyColumn);
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): ?SupportMoney
    {
        if (is_null($value)) {
            return null;
        }

        return $this->money->get($model, $key, $value, $attributes);
    }

    /**
     * @throws InvalidArgumentException when the money's currency differs from the row's currency column
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $this->money->set($model, $key, $value, $attributes);
    }
}
