<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'team_id',
    'cs_user_id',
    'session_key',
    'cs_phone',
    'cs_wa_name',
    'status',
    'last_connected_at',
    'last_synced_at',
    'last_error',
])]
class CsWhatsappSession extends Model
{
    use HasFactory;

    protected $attributes = [
        'status' => 'disconnected',
    ];

    protected function casts(): array
    {
        return [
            'last_connected_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function cs(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cs_user_id');
    }

    public function exports(): HasMany
    {
        return $this->hasMany(CsWaChatExport::class, 'cs_whatsapp_session_id');
    }
}

