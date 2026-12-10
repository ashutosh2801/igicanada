<?php

namespace App\Http\Controllers\Retail;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\PayPalService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function show(Request $request, Order $order, PayPalService $paypal): Response
    {
        $user = $request->user();
        $sessionOrders = $request->session()->get('retail_order_ids', []);
        $allowed = $order->sales_channel === 'retail'
            && (($user && $order->user_id === $user->id)
                // Guest order placed with the same email as the signed-in customer.
                || ($user && $order->user_id === null && filled($order->customer_email)
                    && strcasecmp((string) $order->customer_email, (string) $user->email) === 0)
                || in_array($order->id, $sessionOrders, true)
                // Signed "View order" link from the order emails.
                || $request->hasValidSignature());
        abort_unless($allowed, 404);

        // Remember it so PayPal pay/return works in this browser too.
        if (! in_array($order->id, $sessionOrders, true)) {
            $request->session()->put('retail_order_ids', [...$sessionOrders, $order->id]);
        }
        $order->load('items');

        return Inertia::render('Account/OrderShow', [
            'order' => [
                'id' => $order->id,
                'number' => $order->order_number,
                'status' => $order->status,
                'paymentStatus' => $order->payment_status,
                'subtotal' => $order->subtotal,
                'shippingTotal' => $order->shipping_total,
                'shippingService' => $order->shipping_service,
                'taxTotal' => $order->tax_total,
                'taxLabel' => data_get($order->tax_breakdown, 'label', 'Tax'),
                'taxComponents' => collect(data_get($order->tax_breakdown, 'components', []))->map(fn (array $c): array => [
                    'label' => $c['label'],
                    'rate' => $c['rate'],
                    'amount' => number_format((float) $c['amount'], 2, '.', ''),
                ])->values(),
                'total' => $order->total,
                'currency' => $order->currency,
                'address' => $order->shipping_address,
                'items' => $order->items->map->only(['product_name', 'option', 'quantity', 'unit_price', 'line_total']),
            ],
            'payment' => [
                'paypalEnabled' => $paypal->configured(),
                'canPay' => $paypal->configured()
                    && $order->status === 'quoted'
                    && $order->payment_status === 'unpaid'
                    && (float) $order->total > 0,
            ],
        ]);
    }
}
