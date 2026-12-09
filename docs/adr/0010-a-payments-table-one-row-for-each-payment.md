# A payments table, one row for each payment, with a status and no type

Billing keeps money in two tables: `payments` (one row for each payment of a trip) and `refunds` (one row for each refund of a payment). A payment has a status and no type: `pending`, `authorized`, `succeeded`, `released`, `failed` or `cancelled`. The trip's own sequence says what a payment is: the accept authorizes, the completion takes the money, the cancellation gives an authorization back. A trip is fully paid when its succeeded payments cover its final fare; the trip stores no payment status of its own.

The app writes the payment row first, as pending, and then asks the payment provider, outside any database transaction. Every request carries the idempotency key `payment-{id}-{request}` (`authorize`, `pay` or `release`), so a retry of the same payment moves money once. A clear refusal makes the payment failed. A timeout of a payment, or any answer that is not final, leaves it pending: the app does not know the result. A timeout of an authorization makes the payment cancelled: the match fails, and a pending payment must not stay on a trip that another driver can still accept. The completion of a trip never depends on the payment result.

## Considered Options

- **One append-only ledger with a row for each money movement** (hold, capture, release, refund, credit, debit, payout). Tried first and removed: an authorization, its capture and its release are one object at the provider, so three rows described one thing, and every question ("is this trip paid?") needed a rule to read them together.
- **A `type` column on the payment** (hold or direct). Rejected: the status and the trip's sequence already say it. `Billing::payments()->pay()` captures an authorized payment and charges the card for any other payment.
- **A payment status column on the trip.** Rejected: it is a second copy of what the payments say, and the two can disagree.

## Consequences

- A trip can have more than one payment. When the final fare is above the authorized amount, the app takes the authorized amount and makes a second payment for the rest, because the provider never captures more than it authorized. A payment's amount only changes downwards: when the final fare is below the authorized amount.
- A cancelled payment sends nothing more to the provider. When the provider did reserve the money, the app does not release it; the provider drops an authorization that nobody captures.
- After a failed payment, the next charge of the trip is a new payment with a new key. A pending payment is sent again as the same payment.
- A rider with a completed trip that is not fully paid may not request a new trip.
- A payment keeps no reason for a failure. Add a column when a rider must read it.
- A webhook event has no row and no stored id: no webhook adds a money row, and each handler is safe to run twice.
- A refund has no status. A refund with no provider's id has no answer yet; a refund the provider refused is deleted.
- Steps 25 to 27 in `ROADMAP.md` were written for the ledger. Each one gets its wording and its design for this model when it starts.
