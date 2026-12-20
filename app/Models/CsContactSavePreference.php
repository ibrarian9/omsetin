<?php

namespace App\Models;

use App\Services\WaUnsavedContactParserService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'team_id',
    'cs_user_id',
    'auto_sync_enabled',
    'auto_sync_interval_minutes',
    'only_promo_leads',
    'reset_per_day',
    'name_prefix',
    'name_template',
    'start_counter',
    'ignore_phones_json',
    'updated_by_user_id',
])]
class CsContactSavePreference extends Model
{
    use HasFactory;

    protected $attributes = [
        'auto_sync_enabled' => false,
        'auto_sync_interval_minutes' => 1440,
        'only_promo_leads' => true,
        'reset_per_day' => true,
        'name_prefix' => 'A',
        'name_template' => WaUnsavedContactParserService::DEFAULT_NAME_TEMPLATE,
        'start_counter' => 1,
    ];

    protected function casts(): array
    {
        return [
            'auto_sync_enabled' => 'boolean',
            'auto_sync_interval_minutes' => 'integer',
            'only_promo_leads' => 'boolean',
            'reset_per_day' => 'boolean',
            'start_counter' => 'integer',
            'ignore_phones_json' => 'array',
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

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    /**
     * Save persistent rules for a CS account and mirror them immediately onto any connected
     * CsGoogleContactAccount so OAuth disconnect/reconnect and manual sync never reset rules.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function saveForCs(int $teamId, int $csUserId, array $attributes, ?int $actorId = null): self
    {
        return DB::transaction(function () use ($teamId, $csUserId, $attributes, $actorId): self {
            $existingPref = self::where('cs_user_id', $csUserId)->first();
            $existingAccount = CsGoogleContactAccount::where('cs_user_id', $csUserId)->first();
            $base = $existingPref ?? $existingAccount;

            $ruleFields = [
                'auto_sync_enabled' => array_key_exists('auto_sync_enabled', $attributes)
                    ? (bool) $attributes['auto_sync_enabled']
                    : (bool) ($base?->auto_sync_enabled ?? false),
                'auto_sync_interval_minutes' => array_key_exists('auto_sync_interval_minutes', $attributes)
                    ? (int) $attributes['auto_sync_interval_minutes']
                    : (int) ($base?->auto_sync_interval_minutes ?? 1440),
                'only_promo_leads' => array_key_exists('only_promo_leads', $attributes)
                    ? (bool) $attributes['only_promo_leads']
                    : (bool) ($base?->only_promo_leads ?? true),
                'reset_per_day' => array_key_exists('reset_per_day', $attributes)
                    ? (bool) $attributes['reset_per_day']
                    : (bool) ($base?->reset_per_day ?? true),
                'name_prefix' => array_key_exists('name_prefix', $attributes)
                    ? (string) $attributes['name_prefix']
                    : (string) ($base?->name_prefix ?: 'A'),
                'name_template' => array_key_exists('name_template', $attributes)
                    ? (string) $attributes['name_template']
                    : (string) ($base?->name_template ?: WaUnsavedContactParserService::DEFAULT_NAME_TEMPLATE),
                'start_counter' => array_key_exists('start_counter', $attributes)
                    ? max(1, (int) $attributes['start_counter'])
                    : max(1, (int) ($base?->start_counter ?? 1)),
                'ignore_phones_json' => array_key_exists('ignore_phones_json', $attributes)
                    ? array_values((array) $attributes['ignore_phones_json'])
                    : array_values((array) ($base?->ignore_phones_json ?? [])),
            ];

            $pref = self::updateOrCreate(
                ['cs_user_id' => $csUserId],
                array_merge($ruleFields, [
                    'team_id' => $teamId,
                    'updated_by_user_id' => $actorId,
                ])
            );

            if ($existingAccount) {
                $existingAccount->update($ruleFields);
            }

            return $pref->fresh();
        });
    }

    /**
     * Extract only rule columns for mirroring into CsGoogleContactAccount.
     *
     * @return array<string, mixed>
     */
    public function toRuleColumns(): array
    {
        return [
            'auto_sync_enabled' => (bool) $this->auto_sync_enabled,
            'auto_sync_interval_minutes' => (int) ($this->auto_sync_interval_minutes ?: 1440),
            'only_promo_leads' => (bool) $this->only_promo_leads,
            'reset_per_day' => (bool) $this->reset_per_day,
            'name_prefix' => (string) ($this->name_prefix ?: 'A'),
            'name_template' => (string) ($this->name_template ?: WaUnsavedContactParserService::DEFAULT_NAME_TEMPLATE),
            'start_counter' => max(1, (int) ($this->start_counter ?: 1)),
            'ignore_phones_json' => array_values((array) ($this->ignore_phones_json ?? [])),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toFrontendArray(): array
    {
        return [
            'id' => $this->id,
            'team_id' => $this->team_id,
            'cs_user_id' => $this->cs_user_id,
            'auto_sync_enabled' => (bool) $this->auto_sync_enabled,
            'auto_sync_interval_minutes' => (int) ($this->auto_sync_interval_minutes ?: 1440),
            'only_promo_leads' => (bool) $this->only_promo_leads,
            'reset_per_day' => (bool) $this->reset_per_day,
            'name_prefix' => (string) ($this->name_prefix ?: 'A'),
            'name_template' => (string) ($this->name_template ?: WaUnsavedContactParserService::DEFAULT_NAME_TEMPLATE),
            'start_counter' => max(1, (int) ($this->start_counter ?: 1)),
            'ignore_phones' => array_values((array) ($this->ignore_phones_json ?? [])),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

