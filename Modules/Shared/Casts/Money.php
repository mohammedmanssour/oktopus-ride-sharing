<?php

namespace Modules\Shared\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\Shared\Support\Money as SupportMoney;
use Money\Currency;
use Money\Money as PHPMoney;

/**
 * Casts minor units to Money. The argument names the column that holds the
 * ISO currency code, e.g. Money::class.':currency'. A row without that
 * column or value uses config('app.currency').
 */
class Money implements CastsAttributes
{
    public bool $withoutObjectCaching = true;

    public function __construct(
        public ?string $currencyColumn = null
    ) {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?SupportMoney
    {
        $currency = $this->currencyOf($attributes);

        if (! $value) {
            return SupportMoney::zero($currency);
        }

        return SupportMoney::fromInt($value, $currency);
    }

    /**
     * @throws InvalidArgumentException when the money's currency differs from the row's currency column
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if (is_null($value)) {
            return null;
        }

        if (($value instanceof SupportMoney) || ($value instanceof PHPMoney)) {
            $rowCurrencyCode = $this->rowCurrencyCode($attributes);

            if ($rowCurrencyCode && strtoupper($rowCurrencyCode) !== $value->getCurrency()->getCode()) {
                throw new InvalidArgumentException("Cannot store {$value->getCurrency()->getCode()} money in [{$key}] of a {$rowCurrencyCode} row.");
            }

            return $value->getAmount();
        }

        return SupportMoney::fromDecimal($value, $this->currencyOf($attributes))->getAmount();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function currencyOf(array $attributes): Currency
    {
        return new Currency($this->rowCurrencyCode($attributes) ?: config('app.currency'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function rowCurrencyCode(array $attributes): ?string
    {
        if (! $this->currencyColumn) {
            return null;
        }

        return $attributes[$this->currencyColumn] ?? null;
    }
}
