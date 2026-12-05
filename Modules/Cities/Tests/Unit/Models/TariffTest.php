<?php

namespace Modules\Cities\Tests\Unit\Models;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cities\Exceptions\TariffImmutableException;
use Modules\Cities\Models\Tariff;
use Modules\Shared\Support\Money;
use Money\Currency;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TariffTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_saved_tariff_refuses_an_update(): void
    {
        $tariff = Tariff::factory()->create(['currency' => 'AED', 'base_fare' => Money::fromInt(500, new Currency('AED'))]);

        try {
            $tariff->update(['base_fare' => Money::fromInt(900, new Currency('AED'))]);
            $this->fail('A tariff update was not refused.');
        } catch (TariffImmutableException) {
        }

        $this->assertSame('500', $tariff->fresh()->base_fare->getAmount());
    }

    #[Test]
    public function a_saved_tariff_refuses_an_update_with_model_events_off(): void
    {
        $tariff = Tariff::factory()->create(['currency' => 'AED', 'base_fare' => Money::fromInt(500, new Currency('AED'))]);

        $this->expectException(TariffImmutableException::class);

        Tariff::withoutEvents(fn () => $tariff->update(['base_fare' => Money::fromInt(900, new Currency('AED'))]));
    }
}
