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
     * Normalize Indonesian (08xxx / unprefixed 8xxx -> 628xxx) or international (+60 / 0060 / 60... / 886...) phone number to E.164 digits without '+'.
     */
    public static function normalizePhone(?string $phone, bool $assumeInternational = false): string
    {
        $rawTrimmed = trim((string) $phone);
        if ($rawTrimmed === '') {
            return '';
        }

        $hasPlus = str_starts_with($rawTrimmed, '+');
        $clean = preg_replace('/[^0-9]/', '', $rawTrimmed) ?? '';
        if ($clean === '') {
            return '';
        }

        // International dialing prefix "00..." -> strip "00" (e.g. 0060... -> 60..., 0062... -> 62...)
        if (!$hasPlus && str_starts_with($clean, '00') && strlen($clean) >= 9) {
            return substr(substr($clean, 2), 0, 50);
        }

        // Indonesian national trunk "0..." -> "62..."
        if (str_starts_with($clean, '0')) {
            return substr('62' . substr($clean, 1), 0, 50);
        }

        // Preserve any explicit '+' number, pre-normalized JID/header E.164 number, or already-62 number as-is
        if ($hasPlus || $assumeInternational || str_starts_with($clean, '62')) {
            return substr($clean, 0, 50);
        }

        // Unprefixed bare Indonesian mobile typed without '0'/'62' (e.g. 8123456789), avoiding 852/853/855/856/880/886 country codes
        if (
            preg_match('/^8[1235789][0-9]{6,10}$/', $clean)
            && !preg_match('/^(?:852\d{8}|853\d{8}|855\d{8,9}|856\d{8,10}|886\d{8,9}|880\d{10})$/', $clean)
        ) {
            return substr('62' . $clean, 0, 50);
        }

        // Non-Indonesian country codes (60..., 65..., 61..., 673..., 1..., 44..., 966..., etc.) remain untouched
        return substr($clean, 0, 50);
    }

    /**
     * Normalize an optional phone string, returning null when missing or shorter than 8 digits.
     */
    public static function normalizeOptionalPhone(?string $raw, bool $assumeInternational = false, int $maxLength = 30): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '' || $trimmed === '-') {
            return null;
        }

        $digitsOnly = preg_replace('/[^0-9]/', '', $trimmed) ?? '';
        if (strlen($digitsOnly) < 8 || strlen($digitsOnly) > 16) {
            return null;
        }

        $norm = static::normalizePhone($trimmed, $assumeInternational);
        if (strlen($norm) < 8 || strlen($norm) > 16) {
            return null;
        }

        return substr($norm, 0, $maxLength);
    }
}

