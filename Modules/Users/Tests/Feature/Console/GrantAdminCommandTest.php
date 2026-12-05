<?php

namespace Modules\Users\Tests\Feature\Console;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Audit\Models\AuditEntry;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GrantAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_makes_the_user_with_the_given_email_an_admin_and_leaves_no_audit_entry(): void
    {
        $user = User::factory()->create(['email' => 'first@example.com']);

        $this->artisan('users:grant-admin', ['email' => 'first@example.com'])
            ->expectsOutputToContain('first@example.com is now an admin.')
            ->assertSuccessful();

        $this->assertTrue($user->hasRole('admin'));
        $this->assertSame(0, AuditEntry::query()->count());
    }

    #[Test]
    public function it_grants_admin_even_when_another_admin_already_exists(): void
    {
        User::factory()->create(['email' => 'first@example.com']);
        $second = User::factory()->create(['email' => 'second@example.com']);
        $this->artisan('users:grant-admin', ['email' => 'first@example.com'])->assertSuccessful();

        $this->artisan('users:grant-admin', ['email' => 'second@example.com'])->assertSuccessful();

        $this->assertTrue($second->hasRole('admin'));
    }

    #[Test]
    public function granting_an_existing_admin_again_says_so_and_leaves_one_admin_role(): void
    {
        $user = User::factory()->create(['email' => 'first@example.com']);
        $this->artisan('users:grant-admin', ['email' => 'first@example.com'])->assertSuccessful();

        $this->artisan('users:grant-admin', ['email' => 'first@example.com'])
            ->expectsOutputToContain('first@example.com is already an admin.')
            ->assertSuccessful();

        $this->assertSame(1, $user->roles()->where('name', 'admin')->count());
    }

    #[Test]
    public function an_unknown_email_fails_and_creates_no_user(): void
    {
        $this->artisan('users:grant-admin', ['email' => 'nobody@example.com'])
            ->expectsOutputToContain('No user has the email nobody@example.com.')
            ->assertFailed();

        $this->assertSame(0, User::query()->count());
    }
}
