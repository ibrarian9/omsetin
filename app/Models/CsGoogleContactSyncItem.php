<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'cs_google_contact_account_id',
    'team_id',
    'cs_user_id',
    'cs_phone',
    'chat_date',
    'customer_phone',
    'assigned_name',
    'original_wa_name',
    'google_resource_name',
    'trigger_source',
    'status',
    'error_message',
    'synced_at',
])]
class CsGoogleContactSyncItem extends Model
{
    use HasFactory;

    protected $attributes = [
        'trigger_source' => 'manual',
        'status' => 'saved',
    ];

    protected function casts(): array
    {
        return [
            'chat_date' => 'date',
            'synced_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CsGoogleContactAccount::class, 'cs_google_contact_account_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function cs(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cs_user_id');
    }
}

