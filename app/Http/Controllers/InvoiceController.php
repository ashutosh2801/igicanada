<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends Controller
{
    public function __invoke(Request $request, Order $order): Response
    {
        $user = $request->user('web') ?? $request->user('admin');
        $isAdmin = $user->account_type === 'admin' && $user->approval_status === 'approved';
        abort_unless($order->user_id === $user->id || $isAdmin, 404);
        $order->loadMissing('user.resellerProfile', 'items');

        $pdf = Pdf::loadView('pdf.invoice', [
            'order' => $order,
            'company' => config('commerce.company'),
        ])->setPaper('letter');
        $filename = "IGI-Canada-{$order->order_number}.pdf";

        // ?print=1 opens the PDF in the browser (inline) so staff can print it directly.
        return $request->boolean('print') ? $pdf->stream($filename) : $pdf->download($filename);
    }
}
