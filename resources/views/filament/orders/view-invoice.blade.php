<x-filament-panels::page>
    <div style="border-radius: 0.75rem; overflow: hidden; box-shadow: 0 0 0 1px rgb(0 0 0 / 0.08); background: #f4f4f5;">
        <iframe
            src="{{ $this->invoiceUrl() }}#view=FitH"
            title="Invoice {{ $this->record->order_number }}"
            style="display: block; width: 100%; height: calc(100vh - 13rem); min-height: 36rem; border: 0;"
        ></iframe>
    </div>
    <p style="font-size: 0.8rem; color: rgb(107 114 128);">
        Invoice not showing? <a href="{{ $this->invoiceUrl() }}" target="_blank" rel="noopener" style="color: rgb(185 28 28); font-weight: 600;">Open it in a new tab</a> to print or save it.
    </p>
</x-filament-panels::page>
