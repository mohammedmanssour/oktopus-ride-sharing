<?php

namespace Modules\Users\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Users\Actions\GrantRole;
use Modules\Users\Enums\Role;
use Modules\Users\Models\User;

#[Signature('users:grant-admin {email : The email of an existing user}')]
#[Description('Grant the admin role to an existing user. Safe to run again.')]
class GrantAdminCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = $this->argument('email');
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->error("No user has the email {$email}.");

            return self::FAILURE;
        }

        if ($user->hasRole(Role::Admin)) {
            $this->info("{$email} is already an admin.");

            return self::SUCCESS;
        }

        GrantRole::make()->handle($user, Role::Admin);

        $this->info("{$email} is now an admin.");

        return self::SUCCESS;
    }
}
