<?php

namespace Modules\Billing\Tests\Unit\Actions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Actions\CreateBillingProfile;
use Modules\Billing\Exceptions\PaymentProviderUnavailableException;
use Modules\Billing\Models\BillingProfile;
use Modules\Billing\Tests\Support\FakesPaymentProvider;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CreateBillingProfileTest extends TestCase
{
    use FakesPaymentProvider,
        RefreshDatabase;

    #[Test]
    public function it_gives_the_user_one_billing_profile(): void
    {
        $user = User::factory()->create();

        $profile = CreateBillingProfile::make()->handle($user);

        $this->assertModelIs($profile, BillingProfile::query()->sole());
        $this->assertSame($user->id, $profile->user_id);
    }

    #[Test]
    public function running_it_again_keeps_one_billing_profile(): void
    {
        $user = User::factory()->create();

        $first = CreateBillingProfile::make()->handle($user);
        $second = CreateBillingProfile::make()->handle($user);

        $this->assertModelIs($first, $second);
        $this->assertSame(1, BillingProfile::query()->count());
    }

    #[Test]
    public function a_provider_failure_is_thrown_and_the_profile_stays_for_the_next_try(): void
    {
        $user = User::factory()->create();
        $this->fakePaymentProvider()->customers()->fails();

        try {
            CreateBillingProfile::make()->handle($user);
            $this->fail('The provider failure was not thrown.');
        } catch (PaymentProviderUnavailableException) {
            $this->assertSame($user->id, BillingProfile::query()->sole()->user_id);
        }
    }
}
