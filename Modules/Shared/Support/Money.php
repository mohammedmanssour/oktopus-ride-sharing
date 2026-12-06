<?php

namespace Modules\Shared\Support;

use Illuminate\Support\Traits\ForwardsCalls;
use Money\Currencies\ISOCurrencies;
use Money\Currency;
use Money\Formatter\DecimalMoneyFormatter;
use Money\Formatter\IntlMoneyFormatter;
use Money\Money as PHPMoney;
use Money\Parser\DecimalMoneyParser;
use NumberFormatter;

/**
 * A forwarded call takes a shared Money where the library takes its own money, and gives back a shared Money
 * where the library gives back its own money.
 *
 * @mixin PHPMoney
 *
 * @method static add(PHPMoney|self ...$addends)
 * @method static subtract(PHPMoney|self ...$subtrahends)
 * @method bool equals(PHPMoney|self $other)
 * @method bool lessThan(PHPMoney|self $other)
 * @method bool greaterThan(PHPMoney|self $other)
 * @method static max(PHPMoney|self $first, PHPMoney|self ...$collection) static in the library: pass every value
 * @method static min(PHPMoney|self $first, PHPMoney|self ...$collection) static in the library: pass every value
 */
class Money
{
    use ForwardsCalls;

    private PHPMoney $money;

    public function __construct(int|string $amount, ?Currency $currency = null)
    {
        if (is_null($currency)) {
            $currency = new Currency(config('app.currency'));
        }

        $this->money = new PHPMoney($amount, $currency);
    }

    public static function fromMoney(PHPMoney $money): static
    {
        return new static($money->getAmount(), $money->getCurrency());
    }

    /**
     * create money instance from integer
     */
    public static function fromInt(int|string $amount, ?Currency $currency = null): static
    {
        return new static($amount, $currency);
    }

    public static function zero(?Currency $currency = null): static
    {
        return Money::fromInt(0, $currency);
    }

    /**
     * Converts Decimal values to int money values
     * useful for when to save values in the database.
     * $1 to 100
     * $1.5 to 150
     *
     * @param  int|string  $amount
     */
    public static function fromDecimal(float|string $amount, ?Currency $currency = null): static
    {
        $currencies = new ISOCurrencies;
        $moneyParser = new DecimalMoneyParser($currencies);

        if (is_null($currency)) {
            $currency = new Currency(config('app.currency'));
        }

        return static::fromMoney(
            $moneyParser->parse($amount, $currency)
        );
    }

    /**
     * convert int to decimals
     * useful for when to convert values to real life format
     * 100 to 1.00
     * 150 to 1.50
     *
     * @return int
     */
    public function toDecimal(): float
    {
        $currencies = new ISOCurrencies;
        $moneyFormatter = new DecimalMoneyFormatter($currencies);

        return (float) $moneyFormatter->format($this->money);
    }

    /**
     * Convert money to human readable format
     */
    public function format(string $locale = 'en_US'): string
    {
        $currencies = new ISOCurrencies;
        $numberFormatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);
        $moneyFormatter = new IntlMoneyFormatter($numberFormatter, $currencies);

        return $moneyFormatter->format($this->money);
    }

    public function transform(string $locale = 'en_US'): array
    {
        return [
            'raw' => $this->getAmount(),
            'decimal' => $this->toDecimal(),
            'currency' => $this->getCurrency()->getCode(),
            'formatted' => $this->format($locale),
        ];
    }

    /**
     * Multiplies by a ratio, rounded half-up to whole minor units.
     *
     * @param  int|numeric-string  $ratio  a numeric string keeps the ratio exact, e.g. "0.125"
     */
    public function multiplyByRatio(int|string $ratio): static
    {
        return static::fromMoney(
            $this->money->multiply((string) $ratio, PHPMoney::ROUND_HALF_UP)
        );
    }

    /**
     * Forwards the call to the wrapped money. A shared Money argument is passed as the money it wraps,
     * and a money result comes back as a shared Money, so `$fare->add($otherFare)` is a shared Money.
     */
    public function __call($method, $args)
    {
        $args = array_map(fn (mixed $arg): mixed => $arg instanceof self ? $arg->money : $arg, $args);

        $result = $this->forwardCallTo($this->money, $method, $args);

        return $result instanceof PHPMoney ? static::fromMoney($result) : $result;
    }
}
