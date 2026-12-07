<?php

namespace Modules\Trips\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Modules\Billing\Actions\ChargeTrip;
use Modules\Drivers\Actions\ChangeDriverStatus;
use Modules\Drivers\Enums\DriverStatus;
use Modules\Drivers\Exceptions\DriverBusyException;
use Modules\Drivers\Exceptions\DriverOfflineException;
use Modules\Drivers\Exceptions\ParallelStatusChangeException;
use Modules\Trips\Enums\TripStatus;
use Modules\Trips\Exceptions\TripMoveNotAllowedException;
use Modules\Trips\Models\Trip;
use Modules\Trips\Support\TripMoveGuard;
use Modules\Users\Models\User;

/**
 * The rider gets out: a trip in progress becomes completed with completed_at and its final fare, and the
 * driver goes back online, in one transaction.
 *
 * The final fare uses the trip's own tariff from the request, not the city's current tariff; the trip's distance
 * from the request, also the straight-line distance of an approximate estimate, with no new measure; and the whole
 * seconds from pickup to completion.
 *
 * The rider pays the final fare (ADR 0010). ChargeTrip writes the pending payment in the same transaction, so a
 * completed trip always has its payment in the ledger. It calls the payment provider after the commit, and
 * the completion never depends on its answer: a declined card, a timeout or an error leaves the trip completed
 * and the driver online.
 *
 * A user who is not the trip's driver gets the same not-found error as a missing trip. A trip that is not in
 * progress gives TripMoveNotAllowedException. When a parallel completion wins, this call's driver release
 * rolls back with it.
 */
class CompleteTrip
{
    use AsFake,
        AsObject;

    /**
     * @throws ModelNotFoundException<Trip>
     * @throws TripMoveNotAllowedException
     * @throws DriverOfflineException
     * @throws DriverBusyException
     * @throws ParallelStatusChangeException
     */
    public function handle(User $driver, Trip $trip): Trip
    {
        TripMoveGuard::ensureTripDriver($trip, $driver);
        $trip->setRelation('driver', $driver);
        TripMoveGuard::ensureCanMoveTo($trip, TripStatus::Completed);

        DB::transaction(function () use ($driver, $trip): void {
            ChangeDriverStatus::make()->handle($driver, DriverStatus::Online);

            $this->writeTheCompletion($trip);

            ChargeTrip::make()->handle($trip);
        });

        return $trip;
    }

    /**
     * One conditional update on the status "in progress". It runs after the driver release, as the match does,
     * so a parallel completion waits only until this transaction ends. Only the payment's ledger entry comes
     * after it: the entry needs the final fare, and the call that loses a parallel completion writes none.
     *
     * The stored times have whole seconds, so the completion time drops its fraction before the count.
     *
     * @throws TripMoveNotAllowedException
     */
    private function writeTheCompletion(Trip $trip): void
    {
        $completedAt = now()->startOfSecond();
        $seconds = (int) $trip->picked_up_at->diffInSeconds($completedAt);

        $completed = $trip->moveTo(TripStatus::Completed, [
            'completed_at' => $completedAt,
            'final_fare' => CalculateFare::make()->handle($trip->tariff, $trip->distance_metres, $seconds),
        ]);

        if (! $completed) {
            throw new TripMoveNotAllowedException(TripStatus::Completed);
        }
    }
}
