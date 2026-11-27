<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\WebhookEvent;
use App\Services\StripeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeService $stripe): JsonResponse
    {
        $payload = $request->getContent();

        try {
            if (! $stripe->verifyWebhook($payload, $request->header('Stripe-Signature'))) {
                return response()->json(['message' => 'Invalid signature'], 400);
            }
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Verification unavailable'], 503);
        }

        $event = json_decode($payload, true);
        $eventId = (string) ($event['id'] ?? '');
        $eventType = (string) ($event['type'] ?? '');
        if ($eventId === '' || $eventType === '') {
            return response()->json(['message' => 'Invalid event'], 400);
        }

        $record = WebhookEvent::firstOrCreate(
            ['provider' => 'stripe', 'provider_event_id' => $eventId],
            ['event_type' => $eventType, 'payload_hash' => hash('sha256', $payload)],
        );
        if ($record->processed_at) {
            return response()->json(['received' => true]);
        }

        if (in_array($eventType, ['payment_intent.succeeded', 'payment_intent.payment_failed', 'payment_intent.canceled'], true)) {
            $intent = $event['data']['object'] ?? [];
            $payment = Payment::where('provider', 'stripe')->where('provider_order_id', $intent['id'] ?? '')->first();

            // Not one of ours (e.g. another site on the same Stripe account): acknowledge and ignore.
            if ($payment) {
                try {
                    if ($eventType === 'payment_intent.payment_failed') {
                        $payment->update(['provider_metadata' => [
                            'intent_status' => $intent['status'] ?? 'requires_payment_method',
                            'last_error' => $intent['last_payment_error']['message'] ?? null,
                        ]]);
                    } else {
                        $stripe->sync($payment, $intent, 'webhook');
                    }
                } catch (Throwable $exception) {
                    report($exception);

                    return response()->json(['message' => 'Could not apply event'], 422);
                }
            }
        }

        $record->update(['processed_at' => now()]);

        return response()->json(['received' => true]);
    }
}
