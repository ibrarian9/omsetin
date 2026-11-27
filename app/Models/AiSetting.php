<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'provider',
    'base_url',
    'api_key',
    'default_model',
    'updated_by_user_id',
])]
class AiSetting extends Model
{
    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    /**
     * Resolve effective 9Router configuration (DB setting overrides .env fallback).
     */
    public static function resolvedConfig(): array
    {
        $record = static::query()->latest('id')->first();
        $envConfig = config('services.nine_router', []);

        $baseUrl = $record?->base_url ?: ($envConfig['base_url'] ?? 'https://herbalcarebytasya.my.id/v1');
        $apiKey = $record?->api_key ?: ($envConfig['api_key'] ?? '');
        $defaultModel = $record?->default_model ?: ($envConfig['model'] ?? 'ag/gemini-2.5-flash');

        return [
            'provider' => $record?->provider ?: '9router',
            'base_url' => $baseUrl,
            'api_key' => $apiKey,
            'has_api_key' => !empty($apiKey),
            'masked_api_key' => static::maskKey($apiKey),
            'default_model' => $defaultModel,
            'timeout' => (int) ($envConfig['timeout'] ?? 45),
        ];
    }

    public static function maskKey(?string $key): string
    {
        if (!$key) {
            return '';
        }

        $len = strlen($key);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }

        return substr($key, 0, 5) . str_repeat('*', max(4, $len - 9)) . substr($key, -4);
    }
}

