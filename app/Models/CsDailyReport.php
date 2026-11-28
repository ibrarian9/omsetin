<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'team_id',
    'report_date',
    'cs_user_id',
    'incoming_chats',
    'followup_chats',
    'notes',
    'input_by_user_id',
    'updated_by_user_id',
])]
class CsDailyReport extends Model
{
    use HasFactory, BelongsToTeam;

    protected function casts(): array
    {
        return [
            'report_date' => 'date:Y-m-d',
            'incoming_chats' => 'integer',
            'followup_chats' => 'integer',
        ];
    }

    public function cs(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cs_user_id');
    }

    public function inputBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}

