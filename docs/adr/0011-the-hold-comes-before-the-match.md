# The hold comes before the match, and it belongs to the trip

A match must never exist without a successful hold, and ADR 0010 forbids a provider call inside a transaction. So `MatchTrip` asks Billing for the hold after its checks and before the match transaction. Billing writes the pending hold entry and commits it, calls the payment provider with no transaction open, and only a succeeded hold lets the match transaction start.

The hold belongs to the trip, not to the driver who accepts. Every accept of the same trip uses the same ledger entry and the same idempotency key (`trip-{id}-hold-{n}`), so the provider makes one hold. The conditional update on the trip status still picks the one winner, and the driver who loses leaves nothing to clean. A hold that succeeded for a match that then failed is used again by the next accept.

At completion the app captures the smaller of the final fare and the hold, and takes the difference, when there is one, as a payment from the card of the hold. A trip is paid when its succeeded captures and payments add up to the final fare. This replaces "the trip's latest payment" of ADR 0010 as the answer to "is this trip paid?".

## Considered Options

- **Match first, then hold, and undo the match on a refusal.** Rejected: a match exists for a moment without a hold, the rider and the driver can see it, and the undo is a second state change that can fail.
- **The provider call inside the match transaction.** Rejected for the reasons in ADR 0010: database locks for the length of a network call, and a rollback cannot undo a hold.
- **One hold for each driver who accepts.** Rejected: each loser of the race leaves a hold that the app must release, and a failed release keeps the rider's money reserved twice.
- **A lock in the app while a hold is in flight.** Rejected: the provider already refuses a second request with a key that is in use. The second driver gets 503 and can accept again.
- **A new hold attempt on every accept after a refusal.** Rejected: many nearby drivers give many attempts on one refused card in a few minutes. A new attempt needs a different default payment method.
- **Cancel the trip on a refused hold.** Rejected: the trip stays requested, so the rider can change the card and the next accept can succeed.
- **A release entry written inside the cancellation transaction.** Rejected: Trips cancels with no knowledge of Billing. A listener on `TripCancelled` releases the hold.
- **"Paid" as the status of the latest ledger entry.** Rejected: a trip can have a capture and a payment, and later a retry of each. Only the sum against the final fare is right in every case.

## Consequences

- The accept request can wait up to the provider timeout (5 seconds). This call stays in the request also after captures and releases move to the background.
- A hold can exist for a trip that is still requested: the hold succeeded and the match failed. The cancellation of a requested trip must also release.
- A crash between the cancellation commit and the listener leaves a hold with no release entry. The provider drops a hold by itself after about 7 days.
- A cancellation can find a pending hold, which has no provider reference. The release sends the hold again with the same key to get its result, and then releases it. `MatchTrip` releases a hold that succeeded after the trip was cancelled.
- A capture of a hold that the provider already dropped is refused. The trip is then an unpaid trip.
- A trip can be partly paid: one of the capture and the payment succeeded, and the other did not. It is an unpaid trip.
- To answer "is this trip paid?", Billing reads the final fare of the trip, not only the ledger.
