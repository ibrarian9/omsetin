<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'team_id',
    'cs_user_id',
    'cs_whatsapp_session_id',
    'export_date',
    'cs_phone',
    'source_type',
    'original_filename',
    'txt_storage_path',
    'total_chats_in_txt',
    'matched_id_count',
    'unmatched_count',
    'ignored_chats_json',
    'analysis_source',
    'ai_model_used',
    'ai_error',
    'analyzed_at',
    'created_by_user_id',
])]
class CsWaChatExport extends Model
{
    use HasFactory, BelongsToTeam;

    protected $attributes = [
        'source_type' => 'wa_bridge',
        'total_chats_in_txt' => 0,
        'matched_id_count' => 0,
        'unmatched_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'export_date' => 'date:Y-m-d',
            'total_chats_in_txt' => 'integer',
            'matched_id_count' => 'integer',
            'unmatched_count' => 'integer',
            'ignored_chats_json' => 'array',
            'analyzed_at' => 'datetime',
        ];
    }

    public function cs(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cs_user_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(CsWhatsappSession::class, 'cs_whatsapp_session_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(CsWaChatLead::class, 'export_id');
    }
}

