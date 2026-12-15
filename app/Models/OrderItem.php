<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id',
    'product_id',
    'product_bundle_id',
    'item_label',
    'qty',
    'box_qty',
    'unit_pv',
    'subtotal_pv',
    'unit_selling_price',
    'unit_cogs_price',
    'subtotal_revenue',
    'subtotal_cogs',
])]
class OrderItem extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'box_qty' => 'decimal:2',
            'unit_pv' => 'integer',
            'subtotal_pv' => 'integer',
            'unit_selling_price' => 'decimal:2',
            'unit_cogs_price' => 'decimal:2',
            'subtotal_revenue' => 'decimal:2',
            'subtotal_cogs' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(ProductBundle::class, 'product_bundle_id');
    }
}

