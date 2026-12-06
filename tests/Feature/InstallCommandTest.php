<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InstallCommandTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_creates_the_rider_driver_and_admin_roles(): void
    {
        DB::table('roles')->delete();

        $this->artisan('app:install')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['rider', 'driver', 'admin'], DB::table('roles')->pluck('name')->all());
    }

    #[Test]
    public function running_it_again_adds_no_duplicate_roles(): void
    {
        DB::table('roles')->delete();

        $this->artisan('app:install')->assertSuccessful();
        $this->artisan('app:install')->assertSuccessful();

        $this->assertSame(3, DB::table('roles')->count());
    }

    #[Test]
    public function it_tells_the_operator_which_stripe_webhook_url_and_events_to_enable(): void
    {
        $this->assertSame(0, Artisan::call('app:install'));

        $output = Artisan::output();
        $this->assertStringContainsString(route('cashier.webhook'), $output);
        $this->assertStringContainsString('payment_method.attached', $output);
        $this->assertStringContainsString('payment_method.detached', $output);
        $this->assertStringContainsString('STRIPE_WEBHOOK_SECRET', $output);
    }
}
