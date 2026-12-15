<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'team_id',
    'cs_user_id',
    'connected_by_user_id',
    'google_sub',
    'google_email',
    'google_name',
    'google_avatar',
    'access_token',
    'refresh_token',
    'token_expires_at',
    'scopes_json',
    'auto_sync_enabled',
    'auto_sync_interval_minutes',
    'only_promo_leads',
    'reset_per_day',
    'name_prefix',
    'name_template',
    'start_counter',
    'ignore_phones_json',
    'last_synced_at',
    'last_sync_status',
    'last_sync_summary',
    'last_sync_saved_count',
    'total_saved_contacts',
    'last_error',
])]
#[Hidden([
    'access_token',
    'refresh_token',
])]
class CsGoogleContactAccount extends Model
{
    use HasFactory;

    /**
     * Supported auto-sync intervals in minutes:
     * 5m, 15m, 30m, 1h (60), 24h (1440), 48h (2880), 1 week (10080).
     *
     * @var array<int, int>
     */
    public const ALLOWED_INTERVAL_MINUTES = [5, 15, 30, 60, 1440, 2880, 10080];

    protected $attributes = [
        'auto_sync_enabled' => false,
        'auto_sync_interval_minutes' => 1440,
        'only_promo_leads' => true,
        'reset_per_day' => true,
        'name_prefix' => 'A',
        'name_template' => '{PREFIX}{NO}-{D}{MMM}{YY}',
        'start_counter' => 1,
        'last_sync_saved_count' => 0,
        'total_saved_contacts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'scopes_json' => 'array',
            'auto_sync_enabled' => 'boolean',
            'auto_sync_interval_minutes' => 'integer',
            'only_promo_leads' => 'boolean',
            'reset_per_day' => 'boolean',
            'start_counter' => 'integer',
            'ignore_phones_json' => 'array',
            'last_synced_at' => 'datetime',
            'last_sync_saved_count' => 'integer',
            'total_saved_contacts' => 'integer',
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

    public function connectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by_user_id');
    }

    public function syncItems(): HasMany
    {
        return $this->hasMany(CsGoogleContactSyncItem::class, 'cs_google_contact_account_id');
    }

    public function hasRefreshToken(): bool
    {
        return filled($this->refresh_token);
    }

    public function isDueForAutoSync(): bool
    {
        if (! $this->auto_sync_enabled) {
            return false;
        }

        if ($this->last_synced_at === null) {
            return true;
        }

        $interval = max(5, (int) $this->auto_sync_interval_minutes);

        return $this->last_synced_at->lte(now()->subMinutes($interval));
    }

    /**
     * Format safe frontend payload without exposing OAuth tokens.
     *
     * @return array<string, mixed>
     */
    public function toFrontendArray(): array
    {
        return [
            'id' => $this->id,
            'team_id' => $this->team_id,
            'cs_user_id' => $this->cs_user_id,
            'google_email' => $this->google_email,
            'google_name' => $this->google_name,
            'google_avatar' => $this->google_avatar,
            'has_refresh_token' => $this->hasRefreshToken(),
            'token_expires_at' => $this->token_expires_at?->toIso8601String(),
            'auto_sync_enabled' => (bool) $this->auto_sync_enabled,
            'auto_sync_interval_minutes' => (int) $this->auto_sync_interval_minutes,
            'only_promo_leads' => (bool) $this->only_promo_leads,
            'reset_per_day' => (bool) $this->reset_per_day,
            'name_prefix' => (string) ($this->name_prefix ?: 'A'),
            'name_template' => (string) ($this->name_template ?: '{PREFIX}{NO}-{D}{MMM}{YY}'),
            'start_counter' => (int) ($this->start_counter ?: 1),
            'ignore_phones' => array_values((array) ($this->ignore_phones_json ?? [])),
            'last_synced_at' => $this->last_synced_at?->toIso8601String(),
            'last_sync_status' => $this->last_sync_status,
            'last_sync_summary' => $this->last_sync_summary,
            'last_sync_saved_count' => (int) $this->last_sync_saved_count,
            'total_saved_contacts' => (int) $this->total_saved_contacts,
            'last_error' => $this->last_error,
        ];
    }
}

