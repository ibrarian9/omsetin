<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'sku',
    'name',
    'type',
    'box_equivalent',
    'pv',
    'base_selling_price',
    'base_cogs_price',
    'junior_dealer_cogs',
    'entry_dealer_cogs',
    'current_stock',
    'min_stock_alert',
    'is_active',
])]
class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'box_equivalent' => 'decimal:2',
            'pv' => 'integer',
            'base_selling_price' => 'decimal:2',
            'base_cogs_price' => 'decimal:2',
            'junior_dealer_cogs' => 'decimal:2',
            'entry_dealer_cogs' => 'decimal:2',
            'current_stock' => 'integer',
            'min_stock_alert' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function bundles(): BelongsToMany
    {
        return $this->belongsToMany(ProductBundle::class, 'product_bundle_items')
            ->withPivot('qty')
            ->withTimestamps();
    }

    public function bundleItems(): HasMany
    {
        return $this->hasMany(ProductBundleItem::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function bonusShipments(): HasMany
    {
        return $this->hasMany(BonusShipment::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}

