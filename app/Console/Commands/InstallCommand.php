<?php

namespace App\Console\Commands;

use Database\Seeders\InstallSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:install')]
#[Description('Seed the setup data the app needs, such as roles. Safe to run again.')]
class InstallCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        return $this->call('db:seed', [
            '--class' => InstallSeeder::class,
            '--force' => true,
        ]);
    }
}
