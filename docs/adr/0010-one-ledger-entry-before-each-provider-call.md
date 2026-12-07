# One ledger, and an entry before each provider call

Every money movement is one row in one append-only table, `ledger_entries`: a payment now, and a hold, a capture, a release and a refund in later steps. Billing writes the entry as pending, with its idempotency key under a unique index, before it calls the payment provider. For the payment at completion, the entry is written inside the completion transaction and the provider call runs after the commit. The completion never depends on the result: a declined card, a timeout or a provider failure leaves the trip completed and the driver online. A completed trip with no succeeded payment is an unpaid trip, and its rider cannot request a trip.

One case breaks this rule, and we accept it: a rider with no billing profile at completion. Billing then creates the profile and its customer at the provider inside the completion transaction, and a provider failure at that moment fails the completion. A rider needs a default payment method to request a trip, so a rider has a profile at completion in practice.

An entry is failed only on a clear refusal by the provider, or when the rider has no default payment method: that entry is written as failed, with no provider call. A timeout, a connection error or a 5xx answer leaves it pending, because the app does not know if the money moved. A retry of a pending entry calls the provider again with the same key, so the provider moves money once; a retry of a succeeded or failed entry calls nothing. The key is built from the trip, the type and the attempt number (`trip-{id}-payment-1`), so a retry builds the same key with no lookup.

The trip stores no payment status. The status a rider sees is the status of the trip's latest payment in the ledger.

## Considered Options

- **A `payments` table apart from the ledger.** Rejected: two records of the same money can disagree. A payment is a ledger entry of type `payment`.
- **The provider call inside the completion transaction.** Rejected: it holds database locks for the length of a network call, and a rollback cannot undo money that moved.
- **The provider call before the transaction, with the entry written after it.** Rejected: a crash between the two leaves money moved with no record and no key to retry with.
- **A completion that fails when the payment fails.** Rejected: the driver did the work, and a trip that cannot complete leaves the driver busy.
- **A payment status column on the trip.** Rejected: a stored copy can disagree with the ledger.
- **A random idempotency key.** Rejected: a retry must first find the key. A key built from the trip is the same on every attempt of the same request.
- **A pending payment that does not block the rider.** Rejected: the rider could request trips while the app does not know if the last one is paid.

## Consequences

- A row is never removed. Only its status, provider reference, failure code and settle time change.
- "Has this rider an unpaid trip?" is answered from the rider's trips and their ledger entries. A trip completed before the ledger existed has no entry and does not count as unpaid.
- The driver can wait up to the provider timeout (5 seconds) on a completion, until the provider call moves to the background.
- A rider with a failed payment stays blocked until the route that pays an unpaid trip exists.
- A pending entry stays pending until something retries it: the retry Action, and later the background worker and the provider's webhooks.
