<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

/**
 * Opening an order in the admin shows the customer invoice (the same PDF the
 * customer gets), ready to print or save, instead of the edit form.
 */
class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected string $view = 'filament.orders.view-invoice';

    public function getTitle(): string
    {
        return 'Invoice '.$this->record->order_number;
    }

    public function invoiceUrl(): string
    {
        return route('orders.invoice', ['order' => $this->record, 'print' => 1]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('printInvoice')
                ->label('Print / Save as PDF')
                ->icon('heroicon-o-printer')
                ->color('primary')
                ->url(fn (): string => $this->invoiceUrl())
                ->openUrlInNewTab(),
            Action::make('downloadInvoice')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->url(fn (): string => route('orders.invoice', $this->record)),
            Action::make('edit')
                ->label('Edit order')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->url(fn (): string => OrderResource::getUrl('edit', ['record' => $this->record])),
        ];
    }
}
