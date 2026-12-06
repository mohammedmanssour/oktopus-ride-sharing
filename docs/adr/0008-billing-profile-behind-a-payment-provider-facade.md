# Cashier bills a Billing profile, behind a payment provider facade

Billing uses Laravel Cashier for Stripe, but Cashier's billable model is `Modules\Billing\Models\BillingProfile` (`billing_profiles`, one row per rider), set with `Cashier::useCustomerModel()`, not `User`: the Users module carries no billing columns and no Cashier trait. Code reaches the payment provider through the `Modules\Billing\Facades\Billing` facade, which forwards to the `Modules\Billing\Contracts\PaymentProvider` interface; the service provider binds it to `StripePaymentProvider` or `FakePaymentProvider` from `billing.payments.provider`. Each call takes the billing profile as an argument, so the bound object holds no rider and nothing leaks between requests under Octane. A rider adds a card through a Stripe SetupIntent: the card goes from the user app straight to Stripe, and the local payment method row is written by the `payment_method.attached` webhook, so no route of the app ever takes card data.

## Considered Options

- **Cashier's `Billable` on `User`.** Rejected: it puts Stripe columns on a table the Users module owns.
- **Injecting the interface, as Trips injects `MapsProvider`.** Rejected for Billing: the facade, with sub-services such as `Billing::paymentMethods()`, follows the shape used on an earlier project, and the payments steps add more sub-services.
- **A stateful `customer($user)` call on the facade**, as on that earlier project. Rejected: state on a shared object can leak between requests under Octane.
- **The client sends a `pm_...` token and the server attaches it.** Rejected: the SetupIntent runs 3-D Secure at save time and keeps every card field off the server.
- **`hotmeteor/receiver` for webhooks.** Not used now: Cashier's `/stripe/webhook` route already checks the signature. Keep it in mind when webhooks from other providers arrive.

## Consequences

- The default payment method lives in two places: at Stripe (`invoice_settings.default_payment_method`, with Cashier's `pm_type` and `pm_last_four` on the profile) and in `billing_profiles.default_payment_method_id`. The app sets Stripe first; when they disagree, the app's column wins.
- A card shows in the rider's list only after its webhook arrives, a few seconds after the app finishes the SetupIntent.
- `FakePaymentProvider` has no webhook: when it starts a setup it saves a test card at once, through the same Billing Action the webhook handler uses, so local development and feature tests need no Stripe account.
