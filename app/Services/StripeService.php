<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Notifications\OrderStatusChanged;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * On-site card payments with Stripe PaymentIntents + the Payment Element.
 * Talks to the Stripe REST API directly (no SDK), like PayPalService.
 */
class StripeService
{
    private const API = 'https://api.stripe.com/v1';

    public function configured(): bool
    {
        return filled(config('services.stripe.key')) && filled(config('services.stripe.secret'));
    }

    public function publishableKey(): ?string
    {
        return config('services.stripe.key');
    }

    public function canPay(Order $order): bool
    {
        return $this->configured()
            && $order->sales_channel === 'wholesale'
            && $order->status === 'quoted'
            && $order->payment_status === 'unpaid'
            && (float) $order->total > 0;
    }

    /**
     * Return the client secret of an open PaymentIntent for this order,
     * reusing one created earlier for the same amount.
     */
    public function clientSecretFor(Order $order): string
    {
        $existing = $order->payments()
            ->where('provider', 'stripe')
            ->where('status', 'created')
            ->where('amount', $order->total)
            ->where('currency', $order->currency)
            ->latest()
            ->first();

        if ($existing) {
            $intent = $this->retrieveIntent($existing->provider_order_id);
            if (in_array($intent['status'] ?? null, ['requires_payment_method', 'requires_confirmation', 'requires_action'], true)
                && (int) ($intent['amount'] ?? 0) === $this->cents($order->total)) {
                return (string) $intent['client_secret'];
            }
        }

        $intent = $this->client()
            ->withHeaders(['Idempotency-Key' => 'igi-pi-'.$order->id.'-'.$this->cents($order->total).'-'.$order->payments()->where('provider', 'stripe')->count()])
            ->asForm()
            ->post(self::API.'/payment_intents', [
                'amount' => $this->cents($order->total),
                'currency' => strtolower($order->currency),
                'automatic_payment_methods' => ['enabled' => 'true'],
                'description' => "IGI Canada order {$order->order_number}",
                'receipt_email' => $order->user?->email,
                'metadata' => [
                    'order_id' => (string) $order->id,
                    'order_number' => $order->order_number,
                ],
            ])
            ->throw()
            ->json();

        if (! isset($intent['id'], $intent['client_secret'])) {
            throw new RuntimeException('Stripe did not return a PaymentIntent.');
        }

        $order->payments()->firstOrCreate(
            ['provider_order_id' => $intent['id']],
            [
                'provider' => 'stripe',
                'amount' => $order->total,
                'currency' => $order->currency,
                'status' => 'created',
            ],
        );

        return (string) $intent['client_secret'];
    }

    public function retrieveIntent(string $intentId): array
    {
        return $this->client()
            ->get(self::API.'/payment_intents/'.rawurlencode($intentId))
            ->throw()
            ->json();
    }

    /**
     * Apply a PaymentIntent's state to our payment/order. Safe to call more than
     * once (return page and webhook both call it). Returns the payment status.
     */
    public function sync(Payment $payment, array $intent, string $source): string
    {
        $status = $intent['status'] ?? null;

        if ($status === 'succeeded') {
            if ((int) ($intent['amount_received'] ?? $intent['amount'] ?? 0) !== $this->cents($payment->amount)
                || strtoupper((string) ($intent['currency'] ?? '')) !== $payment->currency) {
                throw new RuntimeException('Stripe amount does not match the invoice.');
            }

            $completedNow = DB::transaction(function () use ($payment, $intent, $source): bool {
                $locked = Payment::lockForUpdate()->findOrFail($payment->id);
                if ($locked->status === 'completed') {
                    return false;
                }

                $chargeId = $intent['latest_charge'] ?? null;
                $chargeId = is_array($chargeId) ? ($chargeId['id'] ?? null) : $chargeId;

                $locked->update([
                    'provider_capture_id' => $chargeId,
                    'status' => 'completed',
                    'payer_email' => $intent['receipt_email'] ?? null,
                    'provider_metadata' => ['intent_status' => 'succeeded', 'source' => $source],
                    'completed_at' => now(),
                ]);
                $locked->order()->update([
                    'payment_status' => 'paid',
                    'payment_method' => 'stripe',
                    'payment_reference' => $intent['id'],
                    'paid_at' => now(),
                    'status' => 'processing',
                ]);

                return true;
            });

            if ($completedNow) {
                try {
                    $order = $payment->order()->first();
                    $order?->user?->notify(new OrderStatusChanged($order));
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            return 'completed';
        }

        if ($status === 'processing') {
            return 'processing';
        }

        if ($status === 'canceled' && $payment->status === 'created') {
            $payment->update(['status' => 'cancelled']);
        }

        return $payment->fresh()->status;
    }

    /** Verify a Stripe-Signature header (v1 HMAC-SHA256, 5 minute tolerance). */
    public function verifyWebhook(string $payload, ?string $header): bool
    {
        $secret = (string) config('services.stripe.webhook_secret');
        if ($secret === '') {
            throw new RuntimeException('Stripe webhook secret is not configured.');
        }
        if (! $header) {
            return false;
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamp = $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if (! ctype_digit((string) $timestamp) || $signatures === [] || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    private function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function client(): PendingRequest
    {
        if (! $this->configured()) {
            throw new RuntimeException('Stripe is not configured.');
        }

        return Http::withToken((string) config('services.stripe.secret'))
            ->acceptJson()
            ->timeout(20)
            ->retry(2, 250, throw: false);
    }
}
