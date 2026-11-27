<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminOrderInvoiceViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_an_order_shows_its_printable_invoice(): void
    {
        $this->actingAs(User::factory()->create([
            'account_type' => 'admin',
            'approval_status' => 'approved',
            'admin_sales_channel' => 'all',
        ]), 'admin');
        Filament::setCurrentPanel('admin');

        $customer = User::factory()->create(['account_type' => 'wholesale', 'approval_status' => 'approved']);
        $order = Order::create([
            'order_number' => 'IGI-VIEW-1',
            'sales_channel' => 'wholesale',
            'user_id' => $customer->id,
            'shipping_address' => ['name' => $customer->name],
            'currency' => 'CAD',
            'status' => 'processing',
            'payment_status' => 'paid',
            'payment_method' => 'stripe',
            'subtotal' => 100,
            'total' => 113,
            'placed_at' => now(),
        ]);

        $invoiceUrl = route('orders.invoice', ['order' => $order, 'print' => 1]);

        // Clicking a row in the orders list goes to the invoice view, not the edit form.
        $this->assertSame(
            OrderResource::getUrl('view', ['record' => $order]),
            Livewire::test(ListOrders::class)->instance()->getTable()->getRecordUrl($order),
        );

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertOk()
            ->assertSee('Invoice IGI-VIEW-1')
            ->assertSeeHtml('<iframe')
            ->assertSeeHtml(e($invoiceUrl))
            ->assertActionExists('printInvoice')
            ->assertActionExists('downloadInvoice')
            ->assertActionExists('edit');

        $this->get($invoiceUrl)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename=IGI-Canada-IGI-VIEW-1.pdf');
    }
}
