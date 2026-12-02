<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'export_id',
    'team_id',
    'cs_user_id',
    'export_date',
    'lead_code',
    'has_lead_code',
    'customer_phone',
    'customer_phone_raw',
    'customer_name',
    'cs_phone',
    'first_message_time',
    'top_snippet',
    'extraction_source',
])]
class CsWaChatLead extends Model
{
    use HasFactory, BelongsToTeam;

    protected $attributes = [
        'has_lead_code' => false,
        'extraction_source' => 'ai',
    ];

    protected function casts(): array
    {
        return [
            'export_date' => 'date:Y-m-d',
            'has_lead_code' => 'boolean',
        ];
    }

    public function export(): BelongsTo
    {
        return $this->belongsTo(CsWaChatExport::class, 'export_id');
    }

    public function cs(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cs_user_id');
    }

    #[Scope]
    protected function withLeadCodeOnly(Builder $query): void
    {
        $query->where('has_lead_code', true);
    }

    #[Scope]
    protected function withoutLeadCodeOnly(Builder $query): void
    {
        $query->where('has_lead_code', false);
    }
}

