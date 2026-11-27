<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'phone_normalized',
    'secondary_phone',
    'age',
    'address_detail',
    'subdistrict',
    'city',
    'province',
    'postal_code',
    'first_lead_source',
    'owned_by_team_id',
    'total_orders_count',
])]
class Customer extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'age' => 'integer',
            'total_orders_count' => 'integer',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'owned_by_team_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function bonusShipments(): HasMany
    {
        return $this->hasMany(BonusShipment::class);
    }

    /**
     * Normalize Indonesian phone/WhatsApp number to 62xxx format.
     */
    public static function normalizePhone(?string $phone): string
    {
        $clean = preg_replace('/[^0-9]/', '', (string) $phone);
        if ($clean === '') {
            return '';
        }

        if (str_starts_with($clean, '0')) {
            $clean = '62' . substr($clean, 1);
        } elseif (!str_starts_with($clean, '62')) {
            $clean = '62' . $clean;
        }

        return substr($clean, 0, 50);
    }
}

