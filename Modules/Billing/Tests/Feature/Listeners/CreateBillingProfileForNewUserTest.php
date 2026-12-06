<?php

namespace Modules\Billing\Tests\Feature\Listeners;

use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Billing\Listeners\CreateBillingProfileForNewUser;
use Modules\Billing\Models\BillingProfile;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CreateBillingProfileForNewUserTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_registration_gives_the_new_user_a_billing_profile(): void
    {
        $this->post(route('register'), $this->registration())->assertCreated();

        $user = User::query()->where('email', 'new.rider@example.com')->sole();
        $this->assertSame($user->id, BillingProfile::query()->sole()->user_id);
    }

    #[Test]
    public function the_billing_profile_is_made_on_the_queue_so_the_registration_does_not_wait_for_the_provider(): void
    {
        Queue::fake([CallQueuedListener::class]);

        $this->post(route('register'), $this->registration())->assertCreated();

        Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === CreateBillingProfileForNewUser::class);
        $this->assertSame(0, BillingProfile::query()->count());
    }

    /**
     * @return array<string, string>
     */
    private function registration(): array
    {
        return [
            'name' => 'New Rider',
            'email' => 'new.rider@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'timezone' => 'Asia/Dubai',
        ];
    }
}
