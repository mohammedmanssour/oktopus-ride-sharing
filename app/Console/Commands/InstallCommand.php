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
     * The Stripe events the app handles. Cashier's own handlers for the other events, such as subscription
     * events and `customer.deleted`, read a subscriptions table that does not exist, so they must stay off.
     *
     * @var list<string>
     */
    public const array StripeWebhookEvents = ['payment_method.attached', 'payment_method.detached'];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $result = $this->call('db:seed', [
            '--class' => InstallSeeder::class,
            '--force' => true,
        ]);

        $this->explainStripeWebhook();

        return $result;
    }

    /**
     * The webhook is set up in the Stripe dashboard, not by the app. Without STRIPE_WEBHOOK_SECRET, Cashier
     * does not check the signature.
     */
    private function explainStripeWebhook(): void
    {
        $this->components->info('Set up the Stripe webhook in the Stripe dashboard, under Developers > Webhooks.');
        $this->components->twoColumnDetail('Endpoint URL', route('cashier.webhook'));
        $this->components->twoColumnDetail('Signing secret', 'STRIPE_WEBHOOK_SECRET');
        $this->components->info('Enable only these events:');
        $this->components->bulletList(self::StripeWebhookEvents);
    }
}
