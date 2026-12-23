<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'code',
    'name',
    'selling_price',
    'cogs_price',
    'junior_dealer_cogs',
    'entry_dealer_cogs',
    'total_box',
    'pv',
    'default_promo_cost',
    'eligible_bonus_product_id',
    'is_active',
])]
class ProductBundle extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'selling_price' => 'decimal:2',
            'cogs_price' => 'decimal:2',
            'junior_dealer_cogs' => 'decimal:2',
            'entry_dealer_cogs' => 'decimal:2',
            'total_box' => 'decimal:2',
            'pv' => 'integer',
            'default_promo_cost' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function bonusProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'eligible_bonus_product_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProductBundleItem::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'product_bundle_id');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_bundle_items')
            ->withPivot('qty')
            ->withTimestamps();
    }
}

