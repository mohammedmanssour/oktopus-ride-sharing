<?php

namespace Modules\Billing\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Billing\Actions\MakeDefaultPaymentMethod;
use Modules\Billing\Actions\RemovePaymentMethod;
use Modules\Billing\Actions\StartPaymentMethodSetup;
use Modules\Billing\Models\PaymentMethod;
use Modules\Users\Models\User;

/**
 * A rider's saved cards. No route takes card data: the card goes from the user app straight to the payment
 * provider. Another rider's card, a removed card and a missing card give the same 404.
 */
class PaymentMethodsController extends Controller
{
    /**
     * The rider's cards that are not removed, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        $paymentMethods = $request->user()->billingProfile?->paymentMethods->sortByDesc('id')->values() ?? [];

        return fractal()
            ->collection($paymentMethods)
            ->transformWith(PaymentMethod::transformer())
            ->respond();
    }

    /**
     * Starts adding a card. The answer holds the client secret the provider's SDK needs; the card shows in
     * the list once the provider says it is attached.
     */
    public function store(Request $request): JsonResponse
    {
        $setup = StartPaymentMethodSetup::make()->handle($request->user());

        return response()->json(['data' => $setup->toArray()], 201);
    }

    /**
     * Makes the card the rider's default. The request has no body.
     */
    public function update(Request $request, int $paymentMethodId): JsonResponse
    {
        $paymentMethod = MakeDefaultPaymentMethod::make()->handle($this->ridersPaymentMethod($request->user(), $paymentMethodId));

        return fractal()
            ->item($paymentMethod)
            ->transformWith(PaymentMethod::transformer())
            ->respond();
    }

    /**
     * Removes a card that is not the default.
     */
    public function destroy(Request $request, int $paymentMethodId): Response
    {
        RemovePaymentMethod::make()->handle($this->ridersPaymentMethod($request->user(), $paymentMethodId));

        return response()->noContent();
    }

    private function ridersPaymentMethod(User $rider, int $paymentMethodId): PaymentMethod
    {
        return PaymentMethod::query()
            ->whereRelation('billingProfile', 'user_id', $rider->id)
            ->with('billingProfile')
            ->findOrFail($paymentMethodId);
    }
}
