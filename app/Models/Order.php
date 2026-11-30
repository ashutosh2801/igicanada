<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'shipping_address' => 'array',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'shipping_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'tax_breakdown' => 'array',
            'total' => 'decimal:2',
            'placed_at' => 'datetime',
            'quoted_at' => 'datetime',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'inventory_released_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        // Deleted customers are soft-deleted; keep them attached to their order history.
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'customer_address_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Link a customer can open to view this order. Retail orders get a signed
     * link (valid 60 days) so guests can open it from any browser or device;
     * it points at the retail site of the current request when there is one.
     */
    public function customerUrl(): string
    {
        if ($this->sales_channel === 'retail') {
            return URL::temporarySignedRoute('retail.orders.show', now()->addDays(60), ['order' => $this->getKey()]);
        }

        return route('orders.show', $this);
    }
}
