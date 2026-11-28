<?php

namespace Tests\Feature;

use App\Models\AdDailyMetric;
use App\Models\AdPlatform;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiAdSpendImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_deterministic_paste_chat_parses_aziz_multi_day_report_and_saves_batch(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $metaPlatform = AdPlatform::where('code', 'meta_ads')->firstOrFail();

        $rawText = <<<TEXT
Report iklan dan chat Aziz 

Tanggal : 1November 2026
Total spend iklan  :  1.477.480
Total chat : 15

Tanggal : 2 November 2026
Total spend iklan  :  2.341.189
Total chat : 21
TEXT;

        $response = $this->actingAs($financeAmel)->postJson('/ads/daily-analysis/parse', [
            'raw_text' => $rawText,
            'mode' => 'local',
            'team_id' => $team->id,
            'default_ad_platform_id' => $metaPlatform->id,
            'default_tax_percent' => 1,
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('source', 'local_parser')
            ->assertJsonCount(2, 'entries')
            ->assertJsonPath('entries.0.advertiser_user_id', $dealerAziz->id)
            ->assertJsonPath('entries.0.metric_date', '2026-11-01')
            ->assertJsonPath('entries.0.spend_before_tax', 1477480)
            ->assertJsonPath('entries.0.total_chats', 15)
            ->assertJsonPath('entries.1.advertiser_user_id', $dealerAziz->id)
            ->assertJsonPath('entries.1.metric_date', '2026-11-02')
            ->assertJsonPath('entries.1.spend_before_tax', 2341189)
            ->assertJsonPath('entries.1.total_chats', 21);

        $entries = $response->json('entries');

        $this->actingAs($financeAmel)->post('/ads/daily-analysis/batch', [
            'entries' => $entries,
        ])->assertRedirect();

        $this->assertDatabaseHas('ad_daily_metrics', [
            'team_id' => $team->id,
            'advertiser_user_id' => $dealerAziz->id,
            'metric_date' => '2026-11-01',
            'spend_before_tax' => 1477480.00,
            'total_chats' => 15,
        ]);

        $this->assertDatabaseHas('ad_daily_metrics', [
            'team_id' => $team->id,
            'advertiser_user_id' => $dealerAziz->id,
            'metric_date' => '2026-11-02',
            'spend_before_tax' => 2341189.00,
            'total_chats' => 21,
        ]);
    }

    public function test_ai_mode_uses_9router_and_falls_back_gracefully_on_http_error(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();
        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $metaPlatform = AdPlatform::where('code', 'meta_ads')->firstOrFail();

        Http::fake([
            '*/chat/completions' => Http::sequence()
                ->push([
                    'model' => 'ag/gemini-2.5-flash',
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'entries' => [
                                    [
                                        'advertiser_hint' => 'Ibra',
                                        'advertiser_user_id' => $advIbra->id,
                                        'metric_date' => '2026-11-05',
                                        'ad_platform_id' => $metaPlatform->id,
                                        'spend_before_tax' => 950000,
                                        'tax_percent' => 1,
                                        'total_chats' => 19,
                                    ],
                                ],
                            ]),
                        ],
                    ]],
                ], 200)
                ->push('Service Unavailable', 503),
        ]);

        // 1. Successful 9Router AI response
        $this->actingAs($financeAmel)->postJson('/ads/daily-analysis/parse', [
            'raw_text' => 'Ibra tanggal 5 november 2026 abis 950rb dapat 19 chat',
            'mode' => 'ai',
            'team_id' => $team->id,
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('source', '9router_ai')
            ->assertJsonPath('entries.0.advertiser_user_id', $advIbra->id)
            ->assertJsonPath('entries.0.spend_before_tax', 950000)
            ->assertJsonPath('entries.0.total_chats', 19);

        // 2. Fallback to deterministic parser when 9Router fails
        $this->actingAs($financeAmel)->postJson('/ads/daily-analysis/parse', [
            'raw_text' => "Report iklan Aziz\nTanggal : 6 November 2026\nTotal spend iklan : 1.200.000\nTotal chat : 12",
            'mode' => 'ai',
            'team_id' => $team->id,
        ])
            ->assertOk()
            ->assertJsonPath('used_fallback', true)
            ->assertJsonPath('source', 'local_fallback')
            ->assertJsonPath('entries.0.advertiser_user_id', $dealerAziz->id)
            ->assertJsonPath('entries.0.metric_date', '2026-11-06')
            ->assertJsonPath('entries.0.spend_before_tax', 1200000);
    }

    public function test_role_boundaries_enforce_own_advertiser_clamp_and_block_cs_from_spend_parse(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $metaPlatform = AdPlatform::where('code', 'meta_ads')->firstOrFail();

        // 1. CS CANNOT call spend AI parse endpoint
        $this->actingAs($csViona)->postJson('/ads/daily-analysis/parse', [
            'raw_text' => "Tanggal : 1 November 2026\nSpend : 500.000\nChat : 5",
            'mode' => 'local',
        ])->assertForbidden();

        // Seed existing metric for Ibra on 2026-11-01 to verify already_exists flag
        AdDailyMetric::create([
            'team_id' => $team->id,
            'metric_date' => '2026-11-01',
            'ad_platform_id' => $metaPlatform->id,
            'advertiser_user_id' => $advIbra->id,
            'campaign_name' => 'ALL',
            'spend_before_tax' => 500000,
            'tax_percent' => 1,
            'tax_amount' => 5000,
            'total_spend_with_tax' => 505000,
            'total_chats' => 10,
            'cost_per_chat' => 50500,
            'input_by_user_id' => $advIbra->id,
        ]);

        // 2. Adv Ibra pasting text mentioning "Aziz" gets clamped strictly to Ibra's ID
        $this->actingAs($advIbra)->postJson('/ads/daily-analysis/parse', [
            'raw_text' => "Report iklan dan chat Aziz\nTanggal : 1 November 2026\nTotal spend iklan : 1.000.000\nTotal chat : 10\n\nTanggal : 2 November 2026\nTotal spend iklan : 1.250.000\nTotal chat : 14",
            'mode' => 'local',
            'team_id' => $team->id,
            'default_ad_platform_id' => $metaPlatform->id,
        ])
            ->assertOk()
            ->assertJsonPath('entries.0.advertiser_user_id', $advIbra->id)
            ->assertJsonPath('entries.0.already_exists', true)
            ->assertJsonPath('entries.1.advertiser_user_id', $advIbra->id)
            ->assertJsonPath('entries.1.already_exists', false);
    }
}

