<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\StripeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class StripeController extends Controller
{
    /** Create (or reuse) a PaymentIntent and hand its client secret to the card form. */
    public function intent(Request $request, Order $order, StripeService $stripe): JsonResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        if (! $stripe->canPay($order)) {
            return response()->json(['message' => 'This order is not ready for card payment.'], 422);
        }

        try {
            return response()->json([
                'clientSecret' => $stripe->clientSecretFor($order),
                'publishableKey' => $stripe->publishableKey(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Card payment is temporarily unavailable. Please try again.'], 503);
        }
    }

    /** Stripe sends the customer back here after confirming the payment. */
    public function return(Request $request, StripeService $stripe): RedirectResponse
    {
        $intentId = trim((string) $request->query('payment_intent'));
        $payment = Payment::where('provider', 'stripe')->where('provider_order_id', $intentId)->with('order')->firstOrFail();
        abort_unless($payment->order->user_id === $request->user()->id, 404);

        $redirect = redirect()->route('orders.show', $payment->order);

        try {
            $status = $stripe->sync($payment, $stripe->retrieveIntent($intentId), 'return');
        } catch (Throwable $exception) {
            report($exception);

            return $redirect->withErrors(['payment' => 'We could not confirm your card payment. If you were charged, it will be confirmed shortly.']);
        }

        return match ($status) {
            'completed' => $redirect->with('status', 'Card payment completed. Thank you!'),
            'processing' => $redirect->with('status', 'Your payment is processing. We will email you when it is confirmed.'),
            default => $redirect->withErrors(['payment' => 'The card payment was not completed. Please try again.']),
        };
    }
}
