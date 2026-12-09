<?php

namespace Modules\Billing\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Billing\Actions\PayUnpaidTrip;
use Modules\Billing\Events\TripPaid;
use Modules\Billing\Http\Requests\StoreTripPaymentRequest;
use Modules\Billing\Models\PaymentMethod;
use Modules\Trips\Models\Trip;

class TripPaymentsController extends Controller
{
    /**
     * The rider pays what their completed trip still owes with one of their payment methods, and gets the
     * trip, fully paid, with its payments. Another user gets the same 404 as a missing trip; a trip with
     * nothing to pay gives 409; a refused payment method gives 422. TripPaid follows only a payment that
     * made the trip fully paid.
     */
    public function store(StoreTripPaymentRequest $request, int $tripId): JsonResponse
    {
        $trip = PayUnpaidTrip::make()->handle(
            $request->user(),
            Trip::query()->findOrFail($tripId),
            PaymentMethod::query()->findOrFail($request->validated('payment_method_id')),
        );
        event(new TripPaid($trip));

        return fractal()
            ->item($trip)
            ->transformWith(Trip::transformer())
            ->parseIncludes('payments')
            ->respond(201);
    }
}
