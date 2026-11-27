<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'team_id',
    'user_id',
    'team_role',
    'is_advertiser',
    'is_junior_dealer',
    'is_cs',
    'is_finance',
    'daily_order_target',
    'daily_box_target',
    'handling_mode',
    'joined_at',
    'left_at',
    'is_active',
])]
class TeamUser extends Model
{
    use HasFactory;

    protected $table = 'team_user';

    protected function casts(): array
    {
        return [
            'is_advertiser' => 'boolean',
            'is_junior_dealer' => 'boolean',
            'is_cs' => 'boolean',
            'is_finance' => 'boolean',
            'daily_order_target' => 'integer',
            'daily_box_target' => 'decimal:2',
            'joined_at' => 'date',
            'left_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

