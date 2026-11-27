<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'name',
    'default_tax_percent',
    'is_active',
])]
class AdPlatform extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'default_tax_percent' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function dailyMetrics(): HasMany
    {
        return $this->hasMany(AdDailyMetric::class);
    }
}

