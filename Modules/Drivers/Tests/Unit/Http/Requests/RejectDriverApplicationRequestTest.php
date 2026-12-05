<?php

namespace Modules\Drivers\Tests\Unit\Http\Requests;

use Modules\Drivers\Http\Requests\RejectDriverApplicationRequest;
use MohammedManssour\FormRequestTester\TestsFormRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RejectDriverApplicationRequestTest extends TestCase
{
    use TestsFormRequests;

    #[Test]
    public function a_reason_passes_validation(): void
    {
        $this->formRequest(RejectDriverApplicationRequest::class)
            ->post(['rejection_reason' => 'The licence image is blurred.'])
            ->assertAuthorized()
            ->assertValidationPassed()
            ->assertValidationData(['rejection_reason']);
    }

    #[Test]
    public function a_reason_of_1000_characters_after_trimming_passes_validation(): void
    {
        $this->formRequest(RejectDriverApplicationRequest::class)
            ->post(['rejection_reason' => '  '.str_repeat('a', 1000).'  '])
            ->assertValidationPassed();
    }

    #[Test]
    #[DataProvider('invalidReasonProvider')]
    public function an_invalid_reason_fails_validation(mixed $reason): void
    {
        $this->formRequest(RejectDriverApplicationRequest::class)
            ->post(['rejection_reason' => $reason])
            ->assertValidationFailed()
            ->assertValidationErrors(['rejection_reason']);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidReasonProvider(): array
    {
        return [
            'a missing reason' => [null],
            'an empty reason' => [''],
            'a reason of only spaces' => ['   '],
            'a reason over 1000 characters' => [str_repeat('a', 1001)],
            'a reason that is not a string' => [['blurred']],
        ];
    }

    #[Test]
    public function the_validated_reason_is_trimmed(): void
    {
        $reason = $this->formRequest(RejectDriverApplicationRequest::class)
            ->post(['rejection_reason' => '  The licence image is blurred.  '])
            ->assertValidationPassed()
            ->formRequest()
            ->validated('rejection_reason');

        $this->assertSame('The licence image is blurred.', $reason);
    }
}
