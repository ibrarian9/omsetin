<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use App\Concerns\TeamScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'team_id',
    'user_id',
    'scope_key',
    'flat_salary',
    'commission_per_box',
    'bonus_amount',
    'bonus_box_step',
    'box_basis',
    'allow_negative_box',
    'custom_adjustment',
    'notes',
    'updated_by_user_id',
])]
class CsSalaryConfig extends Model
{
    use HasFactory, BelongsToTeam;

    public const DEFAULT_FLAT_SALARY = 1500000.0;

    public const DEFAULT_COMMISSION_PER_BOX = 15000.0;

    public const DEFAULT_BONUS_AMOUNT = 500000.0;

    public const DEFAULT_BONUS_BOX_STEP = 50.0;

    public const DEFAULT_BOX_BASIS = 'active_minus_prev_return';

    /**
     * Pilihan basis perhitungan box yang didukung.
     *
     * @var array<string, string>
     */
    public const BOX_BASIS_LABELS = [
        'active_minus_prev_return' => 'Proses & Terkirim bulan ini - Return bulan lalu',
        'active_only' => 'Proses & Terkirim bulan ini saja',
        'delivered_minus_prev_return' => 'Terkirim bulan ini - Return bulan lalu',
        'delivered_only' => 'Terkirim bulan ini saja',
        'all_current' => 'Semua Box bulan ini (termasuk return)',
    ];

    protected function casts(): array
    {
        return [
            'flat_salary' => 'decimal:2',
            'commission_per_box' => 'decimal:2',
            'bonus_amount' => 'decimal:2',
            'bonus_box_step' => 'decimal:2',
            'allow_negative_box' => 'boolean',
            'custom_adjustment' => 'decimal:2',
        ];
    }

    public static function scopeKeyFor(?int $userId): string
    {
        return $userId === null ? 'team_default' : 'user:'.$userId;
    }

    /**
     * @return array<string, mixed>
     */
    public static function systemDefaults(): array
    {
        return [
            'flat_salary' => self::DEFAULT_FLAT_SALARY,
            'commission_per_box' => self::DEFAULT_COMMISSION_PER_BOX,
            'bonus_amount' => self::DEFAULT_BONUS_AMOUNT,
            'bonus_box_step' => self::DEFAULT_BONUS_BOX_STEP,
            'box_basis' => self::DEFAULT_BOX_BASIS,
            'allow_negative_box' => false,
            'custom_adjustment' => 0.0,
            'notes' => null,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return static::withoutGlobalScope(TeamScope::class)
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->firstOrFail();
    }
}

