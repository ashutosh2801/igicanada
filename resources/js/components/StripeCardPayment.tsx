import { Elements, PaymentElement, useElements, useStripe } from '@stripe/react-stripe-js';
import { loadStripe, type Stripe } from '@stripe/stripe-js';
import { FormEvent, useEffect, useState } from 'react';

const stripePromises = new Map<string, Promise<Stripe | null>>();

function stripeFor(key: string) {
    if (!stripePromises.has(key)) stripePromises.set(key, loadStripe(key));
    return stripePromises.get(key)!;
}

/**
 * On-site card payment with the Stripe Payment Element. Card details go straight
 * from the browser to Stripe; our server only creates the PaymentIntent and
 * verifies the result on the return URL (and via webhook).
 */
export default function StripeCardPayment({ orderId, publishableKey, total }: { orderId: number; publishableKey: string; total: string }) {
    const [clientSecret, setClientSecret] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        let active = true;
        const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || '';
        fetch(`/orders/${orderId}/stripe/intent`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        })
            .then(async (response) => {
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(payload.message || 'Card payment is temporarily unavailable.');
                if (active) setClientSecret(payload.clientSecret);
            })
            .catch((reason) => active && setError(reason instanceof Error ? reason.message : 'Card payment is temporarily unavailable.'));

        return () => {
            active = false;
        };
    }, [orderId]);

    if (error) return <p className="mt-4 rounded-xl bg-red-50 p-3 text-sm text-red-800">{error}</p>;
    if (!clientSecret) return <p className="mt-4 text-sm text-white/70">Loading secure card form…</p>;

    return (
        <Elements stripe={stripeFor(publishableKey)} options={{ clientSecret, appearance: { theme: 'stripe', variables: { colorPrimary: '#dc2626', borderRadius: '10px' } } }}>
            <CardForm total={total} />
        </Elements>
    );
}

function CardForm({ total }: { total: string }) {
    const stripe = useStripe();
    const elements = useElements();
    const [submitting, setSubmitting] = useState(false);
    const [message, setMessage] = useState<string | null>(null);

    async function submit(event: FormEvent) {
        event.preventDefault();
        if (!stripe || !elements) return;

        setSubmitting(true);
        setMessage(null);

        const returnUrl = new URL('/payments/stripe/return', window.location.origin).toString();
        const { error, paymentIntent } = await stripe.confirmPayment({
            elements,
            confirmParams: { return_url: returnUrl },
            redirect: 'if_required',
        });

        if (error) {
            setMessage(error.message || 'Your card could not be charged. Please check the details and try again.');
            setSubmitting(false);
            return;
        }

        // Paid without a redirect (most cards): let the server verify and record it.
        window.location.assign(`${returnUrl}?payment_intent=${encodeURIComponent(paymentIntent.id)}`);
    }

    return (
        <form onSubmit={submit} className="mt-4 rounded-xl bg-white p-4 text-stone-900">
            <PaymentElement options={{ layout: 'tabs' }} />
            {message && <p className="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-800">{message}</p>}
            <button type="submit" disabled={!stripe || submitting} className="mt-4 w-full rounded-xl bg-red-600 px-5 py-3 font-bold text-white disabled:opacity-60">
                {submitting ? 'Processing…' : `Pay $${total} CAD`}
            </button>
            <p className="mt-3 text-center text-xs text-stone-500">Payments are processed securely by Stripe. Card details never touch our servers.</p>
        </form>
    );
}
