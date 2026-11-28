<?php

namespace Modules\Shared\Support;

use InvalidArgumentException;

/**
 * A percentage from 0 to 100, stored as whole basis points (12.5% = 1250).
 */
final readonly class Percentage
{
    private const int MaxBasisPoints = 10000;

    private function __construct(public int $basisPoints) {}

    /**
     * @throws InvalidArgumentException when the basis points are outside 0 to 10000
     */
    public static function fromBasisPoints(int $basisPoints): self
    {
        if ($basisPoints < 0 || $basisPoints > self::MaxBasisPoints) {
            throw new InvalidArgumentException("A percentage must be from 0 to 10000 basis points, got {$basisPoints}.");
        }

        return new self($basisPoints);
    }

    /**
     * Builds from a percent number with up to two decimals, e.g. 12.5 or "12.25".
     *
     * @throws InvalidArgumentException when the percent is outside 0 to 100 or has more than two decimals
     */
    public static function fromPercent(int|float|string $percent): self
    {
        $percent = (string) $percent;

        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?\z/', $percent, $parts)) {
            throw new InvalidArgumentException("A percentage must be a number from 0 to 100 with up to two decimals, got {$percent}.");
        }

        return self::fromBasisPoints((int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0'));
    }

    /**
     * The percent number for output, e.g. 12.5 for 1250 basis points.
     */
    public function toPercent(): float
    {
        return $this->basisPoints / 100;
    }

    /**
     * The share of the given money, rounded half-up to whole minor units.
     */
    public function of(Money $money): Money
    {
        $ratio = sprintf('%d.%04d', intdiv($this->basisPoints, self::MaxBasisPoints), $this->basisPoints % self::MaxBasisPoints);

        return $money->multiplyByRatio($ratio);
    }
}
