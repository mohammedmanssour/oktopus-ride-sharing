<?php

namespace Modules\Audit\Tests\Unit\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use LogicException;
use Modules\Audit\Models\AuditEntry;
use Modules\Audit\Support\AuditAdminAction;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Role;
use Modules\Users\Events\AdminGranted;
use Modules\Users\Models\User;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class AuditAdminActionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function make_returns_a_new_instance_each_time(): void
    {
        $this->assertNotSame(AuditAdminAction::make(), AuditAdminAction::make());
    }

    #[Test]
    public function the_listener_runs_inside_the_transaction(): void
    {
        $levelOutside = DB::transactionLevel();
        $levelInListener = null;
        Event::listen(AdminGranted::class, function () use (&$levelInListener): void {
            $levelInListener = DB::transactionLevel();
        });
        $user = User::factory()->create();

        $this->grantAdmin($user)->watch(fn () => GrantRole::make()->handle($user, Role::Admin));

        $this->assertGreaterThan($levelOutside, $levelInListener);
        $this->assertSame(1, AuditEntry::query()->count());
    }

    #[Test]
    public function an_action_that_writes_a_row_and_then_throws_leaves_no_row_and_no_entry_and_the_exception_goes_up(): void
    {
        $user = User::factory()->create();

        $this->assertThrows(
            fn () => $this->grantAdmin($user)->watch(function () use ($user): void {
                GrantRole::make()->handle($user, Role::Admin);

                throw new RuntimeException('The action failed.');
            }),
            RuntimeException::class,
            'The action failed.',
        );

        $this->assertFalse($user->hasRole(Role::Admin));
        $this->assertSame(0, AuditEntry::query()->count());
    }

    #[Test]
    public function a_throw_after_the_entry_is_written_rolls_back_the_change_and_the_entry_and_goes_up(): void
    {
        $entriesWhenThrown = null;
        Event::listen(AdminGranted::class, function () use (&$entriesWhenThrown): void {
            $entriesWhenThrown = AuditEntry::query()->count();

            throw new RuntimeException('A later listener failed.');
        });
        $user = User::factory()->create();

        $this->assertThrows(
            fn () => $this->grantAdmin($user)->watch(fn (): User => GrantRole::make()->handle($user, Role::Admin)),
            RuntimeException::class,
            'A later listener failed.',
        );

        $this->assertSame(1, $entriesWhenThrown);
        $this->assertFalse($user->hasRole(Role::Admin));
        $this->assertSame(0, AuditEntry::query()->count());
    }

    #[Test]
    public function an_event_closure_that_returns_no_admin_action_throws_and_rolls_the_change_back(): void
    {
        $user = User::factory()->create();

        $this->assertThrows(
            fn () => $this->grantAdmin($user)
                ->makeEventUsing(fn (User $result): mixed => $result)
                ->watch(fn (): User => GrantRole::make()->handle($user, Role::Admin)),
            LogicException::class,
        );

        $this->assertFalse($user->hasRole(Role::Admin));
        $this->assertSame(0, AuditEntry::query()->count());
    }

    #[Test]
    public function a_throw_while_reading_the_values_after_rolls_the_change_back_and_goes_up(): void
    {
        $user = User::factory()->create();

        $this->assertThrows(
            fn () => $this->grantAdmin($user)
                ->setChangesUsing(fn (): never => throw new RuntimeException('The values after cannot be read.'))
                ->watch(fn () => GrantRole::make()->handle($user, Role::Admin)),
            RuntimeException::class,
            'The values after cannot be read.',
        );

        $this->assertFalse($user->hasRole(Role::Admin));
        $this->assertSame(0, AuditEntry::query()->count());
    }

    #[Test]
    public function a_throw_while_reading_the_values_before_runs_no_change_and_goes_up(): void
    {
        $user = User::factory()->create();

        $this->assertThrows(
            fn () => $this->grantAdmin($user)
                ->setOriginalUsing(fn (): never => throw new RuntimeException('The values before cannot be read.'))
                ->watch(fn () => GrantRole::make()->handle($user, Role::Admin)),
            RuntimeException::class,
            'The values before cannot be read.',
        );

        $this->assertFalse($user->hasRole(Role::Admin));
        $this->assertSame(0, AuditEntry::query()->count());
    }

    #[Test]
    public function watch_without_changes_using_throws_and_runs_nothing(): void
    {
        $this->assertThrows(
            fn () => AuditAdminAction::make()
                ->makeEventUsing(fn (): never => $this->fail('The event was built.'))
                ->watch(fn (): User => User::factory()->create()),
            LogicException::class,
        );

        $this->assertSame(0, User::query()->count());
    }

    #[Test]
    public function watch_without_dispatch_using_throws_and_runs_nothing(): void
    {
        $this->assertThrows(
            fn () => AuditAdminAction::make()
                ->setChangesUsing(fn (): array => [])
                ->watch(fn (): User => User::factory()->create()),
            LogicException::class,
        );

        $this->assertSame(0, User::query()->count());
    }

    /**
     * A wrapper set up as the admin panel's grant sets it up: the before and after values are the user's roles.
     */
    private function grantAdmin(User $user): AuditAdminAction
    {
        $admin = User::factory()->create();

        return AuditAdminAction::make()
            ->lock($user)
            ->setOriginalUsing(fn (): array => $user->toAuditableArray())
            ->setChangesUsing(fn (User $result): array => $result->toAuditableArray())
            ->makeEventUsing(fn (User $result, array $changes, array $original): AdminGranted => new AdminGranted($admin, $result, $changes, $original));
    }
}
