<?php

namespace Modules\Billing\Tests\Unit\Http\Requests;

use Modules\Billing\Data\RefundData;
use Modules\Billing\Http\Requests\StorePaymentRefundRequest;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StorePaymentRefundRequestTest extends TestCase
{
    use TestsFormRequests;

    #[Test]
    public function an_amount_and_a_reason_pass_validation_and_map_to_the_data_object(): void
    {
        $data = $this->formRequest(StorePaymentRefundRequest::class)
            ->post(['amount' => 1, 'reason' => '  The driver took a wrong road.  ', 'other' => 'x'])
            ->assertAuthorized()
            ->assertValidationPassed()
            ->assertValidationData(['amount', 'reason'])
            ->assertValidationDataMissing(['other'])
            ->formRequest()
            ->toDTO();

        $this->assertInstanceOf(RefundData::class, $data);
        $this->assertSame(1, $data->amount);
        $this->assertSame('The driver took a wrong road.', $data->reason);
    }

    #[Test]
    public function a_reason_of_1000_characters_passes_validation(): void
    {
        $this->formRequest(StorePaymentRefundRequest::class)
            ->post(['amount' => 500, 'reason' => str_repeat('a', 1000)])
            ->assertValidationPassed();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $errors
     */
    #[Test]
    #[DataProvider('invalidRefundsProvider')]
    public function an_invalid_refund_fails_validation(array $payload, array $errors): void
    {
        $this->formRequest(StorePaymentRefundRequest::class)
            ->post($payload)
            ->assertValidationFailed()
            ->assertValidationErrors($errors);
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidRefundsProvider(): array
    {
        return [
            'nothing' => [[], ['amount', 'reason']],
            'a zero amount' => [['amount' => 0, 'reason' => 'Why'], ['amount']],
            'a negative amount' => [['amount' => -5, 'reason' => 'Why'], ['amount']],
            'an amount with decimals' => [['amount' => 12.5, 'reason' => 'Why'], ['amount']],
            'an amount that is not a number' => [['amount' => 'all', 'reason' => 'Why'], ['amount']],
            'no reason' => [['amount' => 500], ['reason']],
            'a reason of spaces' => [['amount' => 500, 'reason' => '   '], ['reason']],
            'a reason of 1001 characters' => [['amount' => 500, 'reason' => str_repeat('a', 1001)], ['reason']],
        ];
    }
}
