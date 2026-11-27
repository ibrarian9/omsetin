<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'name',
    'tracking_url_template',
    'default_return_shipping_multiplier',
    'is_active',
])]
class Courier extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'default_return_shipping_multiplier' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function getTrackingUrl(?string $trackingNumber): ?string
    {
        if (!$trackingNumber || !$this->tracking_url_template) {
            return null;
        }

        return str_replace('{tracking_number}', urlencode($trackingNumber), $this->tracking_url_template);
    }
}

