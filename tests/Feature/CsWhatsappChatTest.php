<?php

namespace Tests\Feature;

use App\Models\CsDailyReport;
use App\Models\CsWaChatExport;
use App\Models\CsWaChatLead;
use App\Models\CsWhatsappSession;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CsWhatsappChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_cs_can_connect_qr_export_text_only_chats_and_analyze_with_9router_ai(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $sessionKey = 'cs-' . $csViona->id;

        $bridgeTxt = <<<TXT
# OMSETIN WA BUSINESS CHAT EXPORT (TEXT ONLY)
# CS_NAME: Viona
# CS_PHONE: 6281299990001
# DATE: 2026-12-01
# TOTAL_CHATS: 3
==================================================

=== CHAT #1 ===
CUSTOMER_PHONE: 6281311110001
CONTACT_NAME: 8900 Pak Andi
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:10] Customer: 8900
[09:10] Customer: Halo kak, saya mau pesan paket DVN 1 box
[09:11] CS: Siap Pak Andi, silakan isi form ya

=== CHAT #2 ===
CUSTOMER_PHONE: 6285722220002
CONTACT_NAME: Ibu Sari
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[10:05] Customer: ID: 8901 Halo admin, harga Coffiy berapa?
[10:06] Customer: <Media omitted>

=== CHAT #3 ===
CUSTOMER_PHONE: 6289633330003
CONTACT_NAME: Prospek Lama
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[11:30] Customer: Kak mau tanya ongkir resi kemarin dong
TXT;

        $aiJson = json_encode([
            'cs_phone' => '6281299990001',
            'items' => [
                [
                    'lead_code' => '8900',
                    'customer_phone' => '6281311110001',
                    'customer_name' => '8900 Pak Andi',
                    'cs_phone' => '6281299990001',
                    'first_message_time' => '09:10',
                    'top_snippet' => '8900 | Halo kak, saya mau pesan paket DVN 1 box',
                ],
                [
                    'lead_code' => '8901',
                    'customer_phone' => '6285722220002',
                    'customer_name' => 'Ibu Sari',
                    'cs_phone' => '6281299990001',
                    'first_message_time' => '10:05',
                    'top_snippet' => 'ID: 8901 Halo admin, harga Coffiy berapa?',
                ],
                [
                    'lead_code' => null,
                    'customer_phone' => '6289633330003',
                    'customer_name' => 'Prospek Lama',
                    'cs_phone' => '6281299990001',
                    'first_message_time' => '11:30',
                    'top_snippet' => 'Kak mau tanya ongkir resi kemarin dong',
                ],
            ],
        ]);

        Http::fake([
            "http://127.0.0.1:3100/sessions/{$sessionKey}/connect" => Http::response([
                'ok' => true,
                'session_key' => $sessionKey,
                'status' => 'qr',
                'qr_data_url' => 'data:image/png;base64,iVBORw0KGgo=',
                'cs_phone' => null,
                'message_count_today' => 0,
            ], 200),
            "http://127.0.0.1:3100/sessions/{$sessionKey}/status" => Http::response([
                'ok' => true,
                'session_key' => $sessionKey,
                'status' => 'connected',
                'qr_data_url' => null,
                'cs_phone' => '6281299990001',
                'cs_name' => 'Viona HerbalCare',
                'message_count_today' => 5,
            ], 200),
            "http://127.0.0.1:3100/sessions/{$sessionKey}/export-txt*" => Http::response([
                'ok' => true,
                'session_key' => $sessionKey,
                'status' => 'connected',
                'date' => '2026-12-01',
                'cs_phone' => '6281299990001',
                'cs_name' => 'Viona HerbalCare',
                'chat_count' => 3,
                'message_count' => 5,
                'txt_content' => $bridgeTxt,
            ], 200),
            'https://herbalcarebytasya.my.id/v1/chat/completions' => Http::response([
                'model' => 'ag/gemini-2.5-flash',
                'choices' => [
                    [
                        'message' => [
                            'content' => $aiJson,
                        ],
                    ],
                ],
            ], 200),
        ]);

        // 1. Connect QR (with force_qr flag)
        $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/connect', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'force_qr' => true,
            ])
            ->assertOk()
            ->assertJsonPath('session.status', 'qr')
            ->assertJsonPath('session.qr_data_url', 'data:image/png;base64,iVBORw0KGgo=');

        Http::assertSent(fn ($req) => str_ends_with($req->url(), "/sessions/{$sessionKey}/connect") && ($req->data()['force_qr'] ?? false) === true);

        // 2. Poll connected status -> captures CS phone number automatically
        $this->actingAs($csViona)
            ->getJson("/cs-activity/wa/status?team_id={$team->id}&cs_user_id={$csViona->id}")
            ->assertOk()
            ->assertJsonPath('session.status', 'connected')
            ->assertJsonPath('session.cs_phone', '6281299990001');

        $this->assertDatabaseHas('cs_whatsapp_sessions', [
            'cs_user_id' => $csViona->id,
            'cs_phone' => '6281299990001',
            'status' => 'connected',
        ]);

        // 3. Export today's text-only chats & analyze via 9Router AI
        $analyzeRes = $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-01',
                'source_type' => 'wa_bridge',
                'mode' => 'ai',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('cs_phone', '6281299990001')
            ->assertJsonPath('total_chats_in_txt', 3)
            ->assertJsonPath('matched_id_count', 2)
            ->assertJsonPath('unmatched_count', 1);

        $exportId = $analyzeRes->json('export_id');
        $export = CsWaChatExport::withoutGlobalScopes()->findOrFail($exportId);
        Storage::disk('local')->assertExists($export->txt_storage_path);
        $storedTxt = Storage::disk('local')->get($export->txt_storage_path);
        $expectedTxt = "8900,6281311110001,6281299990001\n8901,6285722220002,6281299990001";
        $this->assertSame($expectedTxt, $storedTxt);
        $this->assertStringNotContainsString('<Media omitted>', $storedTxt);
        $this->assertStringNotContainsString('Halo kak, saya mau pesan paket DVN 1 box', $storedTxt);

        // 4. Saved analyzed export returns ONLY ID, customer phone, CS WA phone; direct bridge download returns raw chat text without media
        $downloadRes = $this->actingAs($csViona)
            ->get("/cs-activity/wa/exports/{$exportId}/download-txt")
            ->assertOk();
        $this->assertSame($expectedTxt, $downloadRes->streamedContent());

        $previewDownloadRes = $this->actingAs($csViona)
            ->get("/cs-activity/wa/preview-txt?team_id={$team->id}&cs_user_id={$csViona->id}&export_date=2026-12-01&download=1&mode=local")
            ->assertOk();
        $this->assertSame('raw-text', $previewDownloadRes->headers->get('X-Omsetin-Export-Mode'));
        $rawBody = $previewDownloadRes->getContent();
        $this->assertNotSame($expectedTxt, $rawBody);
        $this->assertStringContainsString('Halo kak, saya mau pesan paket DVN 1 box', $rawBody);
        $this->assertStringContainsString('CUSTOMER_PHONE: 6281311110001', $rawBody);
        $this->assertStringNotContainsString('<Media omitted>', $rawBody);

        // 5. Verify collected leads in DB (2 with ID, 1 without ID)
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-01',
            'lead_code' => '8900',
            'has_lead_code' => true,
            'customer_phone' => '6281311110001',
            'cs_phone' => '6281299990001',
        ]);
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-01',
            'lead_code' => '8901',
            'has_lead_code' => true,
            'customer_phone' => '6285722220002',
            'cs_phone' => '6281299990001',
        ]);
        // Chat #3 has no tracking ID -> strictly ignored
        $this->assertDatabaseMissing('cs_wa_chat_leads', [
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'customer_phone' => '6289633330003',
        ]);

        // 6. Re-analyzing later on the same day updates without creating duplicate phone rows
        $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-01',
                'source_type' => 'wa_bridge',
                'mode' => 'ai',
            ])
            ->assertOk();

        $this->assertSame(
            2,
            CsWaChatLead::withoutGlobalScopes()
                ->where('cs_user_id', $csViona->id)
                ->whereDate('export_date', '2026-12-01')
                ->count()
        );
    }

    public function test_fetch_history_and_empty_date_returns_available_dates_guidance(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $sessionKey = 'cs-' . $csViona->id;

        Http::fake([
            "http://127.0.0.1:3100/sessions/{$sessionKey}/fetch-history" => Http::response([
                'ok' => true,
                'bridge_version' => 6,
                'session_key' => $sessionKey,
                'status' => 'connected',
                'cs_phone' => '6281299990001',
                'target_date' => '2026-11-02',
                'requested_chats' => 25,
                'messages_on_target_date' => 14,
                'chats_in_range' => 5,
                'available_dates' => [
                    ['date' => '2026-12-01', 'message_count' => 94],
                    ['date' => '2026-11-02', 'message_count' => 14],
                ],
            ], 200),
            "http://127.0.0.1:3100/sessions/{$sessionKey}/export-txt*" => Http::response([
                'ok' => true,
                'bridge_version' => 6,
                'session_key' => $sessionKey,
                'status' => 'connected',
                'date' => '2026-11-01',
                'cs_phone' => '6281299990001',
                'cs_name' => 'Viona',
                'chat_count' => 0,
                'message_count' => 0,
                'available_dates' => [
                    ['date' => '2026-12-01', 'message_count' => 94],
                    ['date' => '2026-11-18', 'message_count' => 6],
                ],
                'txt_content' => '',
            ], 200),
        ]);

        // 1. Trigger on-demand history fetch for older date
        $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/fetch-history', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'target_date' => '2026-11-02',
            ])
            ->assertOk()
            ->assertJsonPath('bridge_version', 6)
            ->assertJsonPath('requested_chats', 25)
            ->assertJsonPath('messages_on_target_date', 14)
            ->assertJsonPath('chats_in_range', 5)
            ->assertJsonPath('notice', 'Berhasil menemukan 14 pesan teks dari 5 chat customer pada periode 2026-11-02.')
            ->assertJsonPath('session.available_dates.1.date', '2026-11-02');

        // 2. Empty date error shows synced date range clearly
        $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-11-01',
                'source_type' => 'wa_bridge',
                'mode' => 'ai',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['wa_bridge']);
    }

    public function test_txt_file_upload_with_media_omitted_and_local_fallback_collects_ids_and_phones(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        // Simulate 9Router temporary failure to test resilient deterministic fallback
        Http::fake([
            'https://herbalcarebytasya.my.id/v1/chat/completions' => Http::response(['error' => 'Rate limited'], 503),
        ]);

        $rawTxtContent = <<<TXT
01/12/26, 09.15 - +62 813-5555-1111: 8900 Halo kak saya minat DVN
01/12/26, 09.16 - +62 813-5555-1111: Kode Pos : 74861
01/12/26, 09.17 - +62 813-5555-1111: <Media omitted>
===
CUSTOMER_PHONE: 085766662222
MESSAGES (TEXT ONLY):
[10:20] Customer: [8901] Kak mau order 2 box
[10:21] Customer: <Media tidak disertakan>
TXT;

        $file = UploadedFile::fake()->createWithContent('export-wa-viona.txt', $rawTxtContent);

        $res = $this->actingAs($csViona)
            ->post('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-01',
                'source_type' => 'txt_upload',
                'cs_phone' => '081299998877',
                'mode' => 'ai',
                'txt_file' => $file,
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('used_fallback', true)
            ->assertJsonPath('analysis_source', 'local_fallback')
            ->assertJsonPath('cs_phone', '6281299998877')
            ->assertJsonPath('matched_id_count', 2);

        $exportId = $res->json('export_id');
        $export = CsWaChatExport::withoutGlobalScopes()->findOrFail($exportId);
        $cleanTxt = Storage::disk('local')->get($export->txt_storage_path);
        $this->assertStringNotContainsString('<Media omitted>', $cleanTxt);
        $this->assertStringNotContainsString('<Media tidak disertakan>', $cleanTxt);

        // Ensures IDs 8900 and 8901 are collected while postal code 74861 is ignored
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'export_id' => $exportId,
            'lead_code' => '8900',
            'customer_phone' => '6281355551111',
            'cs_phone' => '6281299998877',
        ]);
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'export_id' => $exportId,
            'lead_code' => '8901',
            'customer_phone' => '6285766662222',
            'cs_phone' => '6281299998877',
        ]);
        $this->assertDatabaseMissing('cs_wa_chat_leads', [
            'lead_code' => '74861',
        ]);
    }

    public function test_sync_to_daily_report_spreadsheet_export_and_deferred_inertia_props(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $sampleTxt = <<<TXT
=== CHAT #1 ===
CUSTOMER_PHONE: 6281310000001
CS_PHONE: 6281288887777
MESSAGES (TEXT ONLY):
[09:00] Customer: 8900 Tanya harga

=== CHAT #2 ===
CUSTOMER_PHONE: 6281310000002
CS_PHONE: 6281288887777
MESSAGES (TEXT ONLY):
[09:05] Customer: 8901 Mau pesan sekarang

=== CHAT #3 ===
CUSTOMER_PHONE: 6281310000003
CS_PHONE: 6281288887777
MESSAGES (TEXT ONLY):
[09:10] Customer: Cek resi pengiriman saya
TXT;

        $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-01',
                'source_type' => 'txt_paste',
                'raw_text' => $sampleTxt,
                'mode' => 'local',
            ])
            ->assertOk()
            ->assertJsonPath('matched_id_count', 2)
            ->assertJsonPath('unmatched_count', 1);

        // 1. Sync matched_only -> incoming_chats = 2
        $this->actingAs($csViona)
            ->post('/cs-activity/wa/sync-report', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'report_date' => '2026-12-01',
                'count_mode' => 'matched_only',
            ])
            ->assertRedirect();

        $report = CsDailyReport::withoutGlobalScopes()
            ->where('cs_user_id', $csViona->id)
            ->whereDate('report_date', '2026-12-01')
            ->firstOrFail();
        $this->assertSame(2, $report->incoming_chats);

        // 2. Sync all_chats -> incoming_chats = 3
        $this->actingAs($csViona)
            ->post('/cs-activity/wa/sync-report', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'report_date' => '2026-12-01',
                'count_mode' => 'all_chats',
            ])
            ->assertRedirect();

        $this->assertSame(3, $report->fresh()->incoming_chats);

        // 3. Inertia deferred props load properly on /cs-activity?tab=whatsapp
        $this->actingAs($csViona)
            ->get('/cs-activity?start_date=2026-12-01&end_date=2026-12-01&tab=whatsapp')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cs/Activity')
                ->where('waFilters.tab', 'whatsapp')
                ->where('waSummary.withIdCount', 2)
                ->where('waSummary.withoutIdCount', 1)
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->has('waExports', 1)
                    ->has('waLeads.data', 2)
                )
            );

        // 4. Filter with_id works
        $this->actingAs($csViona)
            ->get('/cs-activity?start_date=2026-12-01&end_date=2026-12-01&tab=whatsapp&wa_id_status=with_id')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->has('waLeads.data', 2)
                )
            );

        // 5. Spreadsheet & .txt exports (.xlsx, .csv, .txt) succeed cleanly
        $xlsxRes = $this->actingAs($csViona)
            ->get('/cs-activity/wa/leads/export?start_date=2026-12-01&end_date=2026-12-01&format=xlsx')
            ->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $xlsxRes->headers->get('content-disposition'));

        $csvRes = $this->actingAs($csViona)
            ->get('/cs-activity/wa/leads/export?start_date=2026-12-01&end_date=2026-12-01&format=csv')
            ->assertOk();
        $this->assertStringContainsString('.csv', (string) $csvRes->headers->get('content-disposition'));

        $txtExportRes = $this->actingAs($csViona)
            ->get('/cs-activity/wa/leads/export?start_date=2026-12-01&end_date=2026-12-01&wa_id_status=with_id&format=txt')
            ->assertOk();
        $this->assertStringContainsString('.txt', (string) $txtExportRes->headers->get('content-disposition'));
        $txtFileContents = trim((string) file_get_contents($txtExportRes->getFile()->getPathname()));
        $this->assertSame(
            "8900,6281310000001,6281288887777\n8901,6281310000002,6281288887777",
            $txtFileContents
        );
    }

    public function test_wa_rbac_isolation_blocks_other_cs_jd_unassigned_and_ssrf(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csVia = User::where('email', 'cs-via@gmail.com')->firstOrFail();
        $jdMela = User::where('email', 'adv-mela@gmail.com')->firstOrFail();
        $unassigned = User::factory()->create(['global_role' => 'member']);

        $session = CsWhatsappSession::create([
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'session_key' => 'cs-' . $csVia->id,
            'cs_phone' => '6281100009999',
            'status' => 'connected',
        ]);

        $export = CsWaChatExport::create([
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'cs_whatsapp_session_id' => $session->id,
            'export_date' => '2026-12-01',
            'cs_phone' => '6281100009999',
            'source_type' => 'txt_paste',
            'txt_storage_path' => 'wa-exports/dummy.txt',
        ]);

        $lead = CsWaChatLead::create([
            'export_id' => $export->id,
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'export_date' => '2026-12-01',
            'lead_code' => '8905',
            'has_lead_code' => true,
            'customer_phone' => '6281399990000',
            'cs_phone' => '6281100009999',
        ]);

        // 1. CS Viona CANNOT access or mutate CS Via's WA session, export, or lead
        $this->actingAs($csViona)->postJson('/cs-activity/wa/connect', [
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
        ])->assertForbidden();

        $this->actingAs($csViona)->postJson('/cs-activity/wa/analyze', [
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'export_date' => '2026-12-01',
            'source_type' => 'txt_paste',
            'raw_text' => '8900 08123456789',
        ])->assertForbidden();

        $this->actingAs($csViona)->get("/cs-activity/wa/exports/{$export->id}/download-txt")->assertForbidden();
        $this->actingAs($csViona)->delete("/cs-activity/wa/leads/{$lead->id}")->assertForbidden();

        // 2. Non-CS JD and unassigned user CANNOT connect or analyze
        $this->actingAs($jdMela)->postJson('/cs-activity/wa/connect', [
            'team_id' => $team->id,
            'cs_user_id' => $jdMela->id,
        ])->assertForbidden();

        $this->actingAs($unassigned)->postJson('/cs-activity/wa/connect', [
            'team_id' => $team->id,
            'cs_user_id' => $unassigned->id,
        ])->assertForbidden();

        // 3. SSRF protection blocks internal metadata URLs in analyze base_url
        $this->actingAs($dealerAziz)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-01',
                'source_type' => 'txt_paste',
                'raw_text' => '8900 08123456789',
                'base_url' => 'http://169.254.169.254/latest/meta-data',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['base_url']);

        // 4. Manager (Dealer Aziz) CAN delete team CS lead cleanly
        $this->actingAs($dealerAziz)
            ->delete("/cs-activity/wa/leads/{$lead->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('cs_wa_chat_leads', ['id' => $lead->id]);
    }

    public function test_wa_analyzer_picks_latest_daily_id_and_ignores_invalid_tokens(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $strictTxt = <<<TXT
# CS_PHONE: 6281299990001
==================================================

=== CHAT #1 ===
CUSTOMER_PHONE: 6281311110001
CONTACT_NAME: Andi
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:00] Customer: 8900
[09:01] Customer: Mau pesan paket

=== CHAT #2 ===
CUSTOMER_PHONE: 6285722220002
CONTACT_NAME: Sari
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:05] Customer: Halo kak admin
[09:06] Customer: ID: 8901 boleh minta detail harga?
[09:07] CS: Boleh kak

=== CHAT #3 ===
CUSTOMER_PHONE: 6289633330003
CONTACT_NAME: Tanpa ID
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:10] Customer: Cek resi 77889900 pengiriman saya dong, Kode Pos 74861

=== CHAT #4 ===
CUSTOMER_PHONE: 6285111318618
CONTACT_NAME: +62 851-1131-8618
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:15] Customer: Hubungi nomor saya 0813-8900-1234 atau Rekening BCA 88123456
[09:16] CS: Nomor alternatif 812-3456-7890 dicatat ya

=== CHAT #5 ===
CUSTOMER_PHONE: 6287744440005
CONTACT_NAME: Rina Multi Ad
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:20] Customer: 8901 Halo admin iklan pertama
[09:21] CS: Iya kak ada yang bisa dibantu?
[12:15] Customer: 8902 Eh ini lihat promo kedua kak
[12:16] CS: Siap kak, ongkir Rp 25.000 ya
[16:40] Customer: ID: 9900222 Saya jadi order promo terbaru ini kak

=== CHAT #6 ===
CUSTOMER_PHONE: 6287855550006
CONTACT_NAME: 8903 Pak Budi
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:30] Customer: Pagi kak
[09:31] CS: Pagi, butuh produk apa? Total Rp 659.000 no rek 12345678
TXT;

        // AI returns phone segment 8900 (#4), older ID 8901 (#5), and CONTACT_NAME-only 8903 (#6) ->
        // sanitizer + latest-wins logic must upgrade #5 to 9900222 and drop #4 & #6
        $rogueAiJson = json_encode([
            'cs_phone' => '6281299990001',
            'items' => [
                ['lead_code' => '8900', 'customer_phone' => '6281311110001', 'cs_phone' => '6281299990001'],
                ['lead_code' => '8901', 'customer_phone' => '6285722220002', 'cs_phone' => '6281299990001'],
                ['lead_code' => null, 'customer_phone' => '6289633330003', 'cs_phone' => '6281299990001'],
                ['lead_code' => '8900', 'customer_phone' => '6285111318618', 'cs_phone' => '6281299990001'],
                ['lead_code' => '8901', 'customer_phone' => '6287744440005', 'cs_phone' => '6281299990001'],
                ['lead_code' => '8903', 'customer_phone' => '6287855550006', 'cs_phone' => '6281299990001'],
            ],
        ]);

        Http::fake([
            'https://herbalcarebytasya.my.id/v1/chat/completions' => Http::response([
                'model' => 'ag/gemini-2.5-flash',
                'choices' => [['message' => ['content' => $rogueAiJson]]],
            ], 200),
        ]);

        $aiRes = $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-02',
                'source_type' => 'txt_paste',
                'raw_text' => $strictTxt,
                'mode' => 'ai',
            ])
            ->assertOk()
            ->assertJsonPath('total_chats_in_txt', 6)
            ->assertJsonPath('matched_id_count', 3)
            ->assertJsonPath('unmatched_count', 3);

        $exportId = $aiRes->json('export_id');

        // Local parser also extracts 3 matched (#1=8900, #2=8901, #5=latest 9900222) and ignores 3 (#3,#4,#6)
        $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-02',
                'source_type' => 'txt_paste',
                'raw_text' => $strictTxt,
                'mode' => 'local',
            ])
            ->assertOk()
            ->assertJsonPath('total_chats_in_txt', 6)
            ->assertJsonPath('matched_id_count', 3)
            ->assertJsonPath('unmatched_count', 3);

        // Chat #5 has 3 IDs on the same day (8901, 8902, 9900222) -> only latest 9900222 is saved
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-02',
            'customer_phone' => '6287744440005',
            'lead_code' => '9900222',
        ]);

        // Ignored chats (#3 resi/postal, #4 phone/bank, #6 CONTACT_NAME-only) must NOT be in cs_wa_chat_leads
        foreach (['6289633330003', '6285111318618', '6287855550006'] as $ignoredPhone) {
            $this->assertDatabaseMissing('cs_wa_chat_leads', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-02',
                'customer_phone' => $ignoredPhone,
            ]);
        }

        $readDownload = static fn ($res): string => $res->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
            ? trim((string) file_get_contents($res->getFile()->getPathname()))
            : trim((string) $res->streamedContent());

        // .txt contains only 1 latest ID per customer per day
        $downloadRes = $this->actingAs($csViona)
            ->get("/cs-activity/wa/exports/{$exportId}/download-txt")
            ->assertOk();
        $this->assertSame(
            "8900,6281311110001,6281299990001\n8901,6285722220002,6281299990001\n9900222,6287744440005,6281299990001",
            $readDownload($downloadRes)
        );

        // Separate blocks for the SAME customer on the SAME day also collapse to the latest block's ID
        $multiBlockSameDay = <<<TXT
# CS_PHONE: 6281299990001
=== CHAT #1 ===
CHAT_DATE: 2026-12-03
CUSTOMER_PHONE: 6281377771111
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:00] Customer: 8001 chat pagi

=== CHAT #2 ===
CHAT_DATE: 2026-12-03
CUSTOMER_PHONE: 6281377771111
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[15:45] Customer: 8009 chat sore terbaru
TXT;

        $dedupRes = $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-03',
                'source_type' => 'txt_paste',
                'raw_text' => $multiBlockSameDay,
                'mode' => 'local',
            ])
            ->assertOk()
            ->assertJsonPath('matched_id_count', 1);

        $dedupDownload = $this->actingAs($csViona)
            ->get("/cs-activity/wa/exports/{$dedupRes->json('export_id')}/download-txt")
            ->assertOk();
        $this->assertSame('8009,6281377771111,6281299990001', $readDownload($dedupDownload));

        // When zero chats have any valid ID, .txt output must be strictly empty (never '-, phone, cs_phone')
        $zeroTxt = <<<TXT
# CS_PHONE: 6281299990001
=== CHAT #1 ===
CUSTOMER_PHONE: 6285111318618
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:00] Customer: Halo kak, ongkir Rp 25.000
[09:01] CS: Iya kak, ini rekening BCA 88123456
[09:02] Customer: Kode pos 40123 no hp 0812-3456-7890
TXT;
        $zeroRes = $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-04',
                'source_type' => 'txt_paste',
                'raw_text' => $zeroTxt,
                'mode' => 'local',
            ])
            ->assertOk()
            ->assertJsonPath('total_chats_in_txt', 1)
            ->assertJsonPath('matched_id_count', 0)
            ->assertJsonPath('unmatched_count', 1);

        $zeroExportId = $zeroRes->json('export_id');
        $zeroDownload = $this->actingAs($csViona)
            ->get("/cs-activity/wa/exports/{$zeroExportId}/download-txt")
            ->assertOk();
        $this->assertSame('', $readDownload($zeroDownload));
    }

    public function test_preview_bridge_txt_returns_422_when_empty_and_raw_fallback_when_zero_matched_ids(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $sessionKey = "team-{$team->id}-cs-{$csViona->id}";

        $rawNoIdTxt = <<<TXT
# CS_PHONE: 6281299990001
# PERIODE: 2026-12-01 s/d 2026-12-02
==================================================

=== CHAT #1 ===
CHAT_DATE: 2026-12-01
CUSTOMER_PHONE: 6281377778888
CONTACT_NAME: Rini
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:10] Customer: Halo kak mau tanya harga produknya dong
[09:11] CS: Baik kak silakan isi data
[09:12] Customer: <Media omitted>
TXT;

        CsWhatsappSession::create([
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'session_key' => $sessionKey,
            'cs_phone' => '6281299990001',
            'status' => 'connected',
        ]);

        Http::fake(function (\Illuminate\Http\Client\Request $request) use ($sessionKey, $rawNoIdTxt) {
            if (str_contains($request->url(), 'start_date=2026-12-02')) {
                return Http::response([
                    'ok' => true,
                    'session_key' => $sessionKey,
                    'cs_phone' => '6281299990001',
                    'chat_count' => 0,
                    'message_count' => 0,
                    'txt_content' => '',
                    'available_dates' => [
                        ['date' => '2026-12-01', 'chats' => 3, 'messages' => 9],
                    ],
                ], 200);
            }

            return Http::response([
                'ok' => true,
                'session_key' => $sessionKey,
                'cs_phone' => '6281299990001',
                'chat_count' => 1,
                'message_count' => 3,
                'txt_content' => $rawNoIdTxt,
                'available_dates' => [
                    ['date' => '2026-12-01', 'chats' => 1, 'messages' => 3],
                ],
            ], 200);
        });

        // 1. Empty range on bridge must return HTTP 422 JSON (never a 0-byte .txt file) with available_dates hint
        $emptyRes = $this->actingAs($csViona)
            ->getJson("/cs-activity/wa/preview-txt?team_id={$team->id}&cs_user_id={$csViona->id}&start_date=2026-12-02&end_date=2026-12-03&download=1&mode=local")
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('chat_count', 0)
            ->assertJsonPath('available_dates.0.date', '2026-12-01');

        $this->assertStringContainsString('2026-12-01', (string) $emptyRes->json('error'));
        $this->assertStringContainsString('2026-12-02 s/d 2026-12-03', (string) $emptyRes->json('error'));

        // 2. Non-empty bridge archive downloads as sanitized raw text (.txt non-empty) distinct from analyzed ID CSV-lines
        $fallbackRes = $this->actingAs($csViona)
            ->get("/cs-activity/wa/preview-txt?team_id={$team->id}&cs_user_id={$csViona->id}&start_date=2026-12-01&end_date=2026-12-02&download=1&mode=local")
            ->assertOk();

        $this->assertSame('raw-text', $fallbackRes->headers->get('X-Omsetin-Export-Mode'));
        $body = $fallbackRes->getContent();
        $this->assertStringContainsString('CUSTOMER_PHONE: 6281377778888', $body);
        $this->assertStringContainsString('Halo kak mau tanya harga produknya dong', $body);
        $this->assertStringNotContainsString('<Media omitted>', $body);
    }

    public function test_date_range_fetch_history_preview_and_multi_day_lead_persistence(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $sessionKey = "team-{$team->id}-cs-{$csViona->id}";

        CsWhatsappSession::create([
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'session_key' => $sessionKey,
            'cs_phone' => '6281299990001',
            'status' => 'connected',
        ]);

        $rangeTxt = <<<TXT
# CS_PHONE: 6281299990001
# PERIODE: 2026-12-01 s/d 2026-12-03
==================================================

=== CHAT #1 ===
CHAT_DATE: 2026-12-01
CUSTOMER_PHONE: 6281311110001
CONTACT_NAME: Andi
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:00] Customer: 8900 Tanya harga dong

=== CHAT #2 ===
CHAT_DATE: 2026-12-03
CUSTOMER_PHONE: 6285722220002
CONTACT_NAME: Sari
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[14:00] Customer: 8901 Mau order kak
TXT;

        Http::fake(function (\Illuminate\Http\Client\Request $request) use ($sessionKey, $rangeTxt) {
            if (str_contains($request->url(), '/fetch-history')) {
                $payload = $request->data();
                $this->assertSame('2026-12-01', $payload['start_date'] ?? null);
                $this->assertSame('2026-12-03', $payload['end_date'] ?? null);

                return Http::response([
                    'ok' => true,
                    'status' => 'connected',
                    'cs_phone' => '6281299990001',
                    'start_date' => '2026-12-01',
                    'end_date' => '2026-12-03',
                    'requested_chats' => 2,
                    'requested_messages' => 2,
                    'captured_before' => 2,
                    'captured_after' => 2,
                    'captured_added' => 0,
                    'messages_in_range' => 2,
                    'messages_on_target_date' => 2,
                    'available_dates' => [
                        ['date' => '2026-12-01', 'chats' => 1, 'messages' => 1],
                        ['date' => '2026-12-03', 'chats' => 1, 'messages' => 1],
                    ],
                ], 200);
            }

            if (str_contains($request->url(), '/export-txt')) {
                $this->assertStringContainsString('start_date=2026-12-01', $request->url());
                $this->assertStringContainsString('end_date=2026-12-03', $request->url());

                return Http::response([
                    'ok' => true,
                    'session_key' => $sessionKey,
                    'cs_phone' => '6281299990001',
                    'chat_count' => 2,
                    'message_count' => 2,
                    'txt_content' => $rangeTxt,
                    'available_dates' => [
                        ['date' => '2026-12-01', 'chats' => 1, 'messages' => 1],
                        ['date' => '2026-12-03', 'chats' => 1, 'messages' => 1],
                    ],
                ], 200);
            }

            return Http::response(['ok' => true], 200);
        });

        $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/fetch-history', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-03',
            ])
            ->assertOk()
            ->assertJsonPath('start_date', '2026-12-01')
            ->assertJsonPath('end_date', '2026-12-03')
            ->assertJsonPath('messages_in_range', 2);

        $previewRes = $this->actingAs($csViona)
            ->get("/cs-activity/wa/preview-txt?team_id={$team->id}&cs_user_id={$csViona->id}&start_date=2026-12-01&end_date=2026-12-03&download=1&mode=local")
            ->assertOk();

        $this->assertSame('raw-text', $previewRes->headers->get('X-Omsetin-Export-Mode'));
        $this->assertStringContainsString('8900 Tanya harga dong', $previewRes->getContent());
        $this->assertStringContainsString('8901 Mau order kak', $previewRes->getContent());

        // Non-download preview still returns analyzed ID,customer,cs JSON payload
        $this->actingAs($csViona)
            ->getJson("/cs-activity/wa/preview-txt?team_id={$team->id}&cs_user_id={$csViona->id}&start_date=2026-12-01&end_date=2026-12-03&mode=local")
            ->assertOk()
            ->assertJsonPath('txt_content', "8900,6281311110001,6281299990001\n8901,6285722220002,6281299990001");

        $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-03',
                'source_type' => 'wa_bridge',
                'mode' => 'local',
            ])
            ->assertOk()
            ->assertJsonPath('total_chats_in_txt', 2)
            ->assertJsonPath('matched_id_count', 2);

        // Each matched chat is stored under its own CHAT_DATE inside the selected range
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'lead_code' => '8900',
            'customer_phone' => '6281311110001',
            'export_date' => '2026-12-01',
        ]);
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'lead_code' => '8901',
            'customer_phone' => '6285722220002',
            'export_date' => '2026-12-03',
        ]);
    }

    public function test_lead_code_supports_4_to_10_digits_including_9900110_and_rejects_out_of_range_or_phones(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $sampleTxt = <<<TXT
# CS_PHONE: 6281299990001
==================================================

=== CHAT #1 ===
CUSTOMER_PHONE: 6281311110001
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:00] Customer: 9900110
[09:01] Customer: Mau tanya produk kak

=== CHAT #2 ===
CUSTOMER_PHONE: 6281311110002
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:05] Customer: Halo kak ID: 9900110 mau pesan harga 659000

=== CHAT #3 ===
CUSTOMER_PHONE: 6281311110003
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:10] Customer: 89001234 Saya mau order paket DVN

=== CHAT #4 ===
CUSTOMER_PHONE: 6281311110004
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:15] Customer: [1234567890] Info promo dong kak

=== CHAT #5 ===
CUSTOMER_PHONE: 6281311110005
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:20] Customer: 123 Halo kak (< 4 digit harus diabaikan)

=== CHAT #6 ===
CUSTOMER_PHONE: 6281311110006
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:25] Customer: ID: 12345678901 (> 10 digit harus diabaikan)

=== CHAT #7 ===
CUSTOMER_PHONE: 6281311110007
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:30] Customer: Hubungi nomor 8123456789 atau harga 1500000
[09:31] CS: Baik Rp 1.500.000 sudah termasuk ongkir
TXT;

        // Verify local parser extracts only valid 4-10 digit IDs (#1..#4) and ignores #5..#7
        $localRes = $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-03',
                'source_type' => 'txt_paste',
                'raw_text' => $sampleTxt,
                'mode' => 'local',
            ])
            ->assertOk()
            ->assertJsonPath('total_chats_in_txt', 7)
            ->assertJsonPath('matched_id_count', 4)
            ->assertJsonPath('unmatched_count', 3);

        $exportId = $localRes->json('export_id');

        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'export_id' => $exportId,
            'customer_phone' => '6281311110001',
            'lead_code' => '9900110',
        ]);
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'export_id' => $exportId,
            'customer_phone' => '6281311110002',
            'lead_code' => '9900110',
        ]);
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'export_id' => $exportId,
            'customer_phone' => '6281311110003',
            'lead_code' => '89001234',
        ]);
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'export_id' => $exportId,
            'customer_phone' => '6281311110004',
            'lead_code' => '1234567890',
        ]);

        foreach (['6281311110005', '6281311110006', '6281311110007'] as $ignoredPhone) {
            $this->assertDatabaseMissing('cs_wa_chat_leads', [
                'export_id' => $exportId,
                'customer_phone' => $ignoredPhone,
            ]);
        }

        // Also verify AI mode accepts 7-10 digit codes while filtering AI-hallucinated <4 / >10 / phone digits
        $aiJson = json_encode([
            'cs_phone' => '6281299990001',
            'items' => [
                ['lead_code' => '9900110', 'customer_phone' => '6281311110001', 'cs_phone' => '6281299990001'],
                ['lead_code' => '9900110', 'customer_phone' => '6281311110002', 'cs_phone' => '6281299990001'],
                ['lead_code' => '89001234', 'customer_phone' => '6281311110003', 'cs_phone' => '6281299990001'],
                ['lead_code' => '1234567890', 'customer_phone' => '6281311110004', 'cs_phone' => '6281299990001'],
                ['lead_code' => '123', 'customer_phone' => '6281311110005', 'cs_phone' => '6281299990001'],
                ['lead_code' => '12345678901', 'customer_phone' => '6281311110006', 'cs_phone' => '6281299990001'],
                ['lead_code' => '8123456789', 'customer_phone' => '6281311110007', 'cs_phone' => '6281299990001'],
            ],
        ]);

        Http::fake([
            'https://herbalcarebytasya.my.id/v1/chat/completions' => Http::response([
                'model' => 'ag/gemini-2.5-flash',
                'choices' => [['message' => ['content' => $aiJson]]],
            ], 200),
        ]);

        $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-03',
                'source_type' => 'txt_paste',
                'raw_text' => $sampleTxt,
                'mode' => 'ai',
            ])
            ->assertOk()
            ->assertJsonPath('total_chats_in_txt', 7)
            ->assertJsonPath('matched_id_count', 4)
            ->assertJsonPath('unmatched_count', 3);
    }

    public function test_per_cs_phone_isolation_prevents_overwriting_and_filters_txt_downloads(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $txtPhoneA = <<<TXT
# CS_PHONE: 6281111111111
=== CHAT #1 ===
CUSTOMER_PHONE: 6281399998888
CS_PHONE: 6281111111111
MESSAGES (TEXT ONLY):
[09:00] Customer: 8001 Mau order dari nomor WA 1
TXT;

        $txtPhoneB = <<<TXT
# CS_PHONE: 6282222222222
=== CHAT #1 ===
CUSTOMER_PHONE: 6281399998888
CS_PHONE: 6282222222222
MESSAGES (TEXT ONLY):
[10:00] Customer: 9002 Mau order dari nomor WA 2
TXT;

        $resA = $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-03',
                'source_type' => 'txt_paste',
                'cs_phone' => '6281111111111',
                'raw_text' => $txtPhoneA,
                'mode' => 'local',
            ])
            ->assertOk()
            ->assertJsonPath('cs_phone', '6281111111111')
            ->assertJsonPath('database_file', 'phone-6281111111111.sqlite');

        $resB = $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-03',
                'source_type' => 'txt_paste',
                'cs_phone' => '6282222222222',
                'raw_text' => $txtPhoneB,
                'mode' => 'local',
            ])
            ->assertOk()
            ->assertJsonPath('cs_phone', '6282222222222')
            ->assertJsonPath('database_file', 'phone-6282222222222.sqlite');

        $expA = CsWaChatExport::withoutGlobalScopes()->findOrFail($resA->json('export_id'));
        $expB = CsWaChatExport::withoutGlobalScopes()->findOrFail($resB->json('export_id'));
        $this->assertStringContainsString('/phone-6281111111111/', $expA->txt_storage_path);
        $this->assertStringContainsString('/phone-6282222222222/', $expB->txt_storage_path);

        // Same customer phone on the same date under two different CS WA numbers stays isolated (no overwrite)
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'cs_user_id' => $csViona->id,
            'cs_phone' => '6281111111111',
            'customer_phone' => '6281399998888',
            'lead_code' => '8001',
        ]);
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'cs_user_id' => $csViona->id,
            'cs_phone' => '6282222222222',
            'customer_phone' => '6281399998888',
            'lead_code' => '9002',
        ]);

        // Filtered .txt download for Phone A vs Phone B returns distinct content & distinct filenames
        $dlPhoneA = $this->actingAs($csViona)
            ->get('/cs-activity/wa/leads/export?start_date=2026-12-03&end_date=2026-12-03&wa_cs_phone=6281111111111&format=txt')
            ->assertOk();
        $this->assertStringContainsString('phone-6281111111111', (string) $dlPhoneA->headers->get('content-disposition'));
        $this->assertSame('8001,6281399998888,6281111111111', trim((string) file_get_contents($dlPhoneA->getFile()->getPathname())));

        $dlPhoneB = $this->actingAs($csViona)
            ->get('/cs-activity/wa/leads/export?start_date=2026-12-03&end_date=2026-12-03&wa_cs_phone=6282222222222&format=txt')
            ->assertOk();
        $this->assertStringContainsString('phone-6282222222222', (string) $dlPhoneB->headers->get('content-disposition'));
        $this->assertSame('9002,6281399998888,6282222222222', trim((string) file_get_contents($dlPhoneB->getFile()->getPathname())));

        // Inertia workspace props include both phones and filter by wa_cs_phone cleanly
        $this->actingAs($csViona)
            ->get('/cs-activity?start_date=2026-12-03&end_date=2026-12-03&tab=whatsapp&wa_cs_phone=6282222222222')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('waFilters.cs_phone', '6282222222222')
                ->has('waCsPhones', 2)
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->has('waLeads.data', 1)
                    ->where('waLeads.data.0.lead_code', '9002')
                    ->where('waLeads.data.0.cs_phone', '6282222222222')
                )
            );
    }

    public function test_international_non_indonesian_customer_and_cs_phone_numbers_are_preserved(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        // Direct Customer::normalizePhone assertions across Indonesian & foreign formats
        $this->assertSame('628123456789', \App\Models\Customer::normalizePhone('0812-3456-789'));
        $this->assertSame('628123456789', \App\Models\Customer::normalizePhone('+62 812-3456-789'));
        $this->assertSame('628123456789', \App\Models\Customer::normalizePhone('8123456789'));
        $this->assertSame('60123456789', \App\Models\Customer::normalizePhone('+60 12-345-6789'));
        $this->assertSame('60123456789', \App\Models\Customer::normalizePhone('60123456789'));
        $this->assertSame('60123456789', \App\Models\Customer::normalizePhone('0060123456789'));
        $this->assertSame('6581234567', \App\Models\Customer::normalizePhone('+65 8123 4567'));
        $this->assertSame('6581234567', \App\Models\Customer::normalizePhone('6581234567'));
        $this->assertSame('886912345678', \App\Models\Customer::normalizePhone('+886 912-345-678'));
        $this->assertSame('886912345678', \App\Models\Customer::normalizePhone('886912345678', true));
        $this->assertSame('85291234567', \App\Models\Customer::normalizePhone('+852 9123 4567'));
        $this->assertSame('819012345678', \App\Models\Customer::normalizePhone('+81 90-1234-5678'));
        $this->assertSame('14155551234', \App\Models\Customer::normalizePhone('+1 415 555 1234'));

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        // Mixed raw WA exports: Malaysian CS number + SG, TW, MY, JP customers (no fake "62" prefixing!)
        $intlTxt = <<<TXT
# CS_PHONE: +60 12-999-8888
==================================================

=== CHAT #1 ===
CUSTOMER_PHONE: 6581234567
CONTACT_NAME: Siti SG
CS_PHONE: 60129998888
MESSAGES (TEXT ONLY):
[09:00] Customer: 8005 Order DVN kirim ke Singapore

=== CHAT #2 ===
CUSTOMER_PHONE: 886912345678
CONTACT_NAME: Chen TW
CS_PHONE: 60129998888
MESSAGES (TEXT ONLY):
[10:00] Customer: 8006 Mau promo Taiwan kak

=== CHAT #3 ===
CUSTOMER_PHONE: +60 19-888-7766
CONTACT_NAME: Ali MY
CS_PHONE: +60 12-999-8888
MESSAGES (TEXT ONLY):
[11:00] Customer: Call my number +65 8123 4567 or 60198887766 (no tracking ID here)
TXT;

        $res = $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-03',
                'source_type' => 'txt_paste',
                'cs_phone' => '+60 12-999-8888',
                'raw_text' => $intlTxt,
                'mode' => 'local',
            ])
            ->assertOk()
            ->assertJsonPath('cs_phone', '60129998888')
            ->assertJsonPath('database_file', 'phone-60129998888.sqlite')
            ->assertJsonPath('total_chats_in_txt', 3)
            ->assertJsonPath('matched_id_count', 2)
            ->assertJsonPath('unmatched_count', 1);

        $dlRes = $this->actingAs($csViona)
            ->get("/cs-activity/wa/exports/{$res->json('export_id')}/download-txt")
            ->assertOk();

        $this->assertSame(
            "8005,6581234567,60129998888\n8006,886912345678,60129998888",
            trim((string) $dlRes->streamedContent())
        );

        // Chat #3 only contained foreign phone numbers without an ID -> strictly ignored
        $this->assertDatabaseMissing('cs_wa_chat_leads', [
            'cs_user_id' => $csViona->id,
            'customer_phone' => '60198887766',
        ]);

        // Raw WA export line with foreign +60 sender also detected without prepending 62
        $rawSenderTxt = "03/12/26, 09.15 - +60 17-222-3344: 7788 Hello saya dari Malaysia";
        $rawRes = $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-03',
                'source_type' => 'txt_paste',
                'cs_phone' => '+60 12-999-8888',
                'raw_text' => $rawSenderTxt,
                'mode' => 'local',
            ])
            ->assertOk()
            ->assertJsonPath('matched_id_count', 1);

        $rawDl = $this->actingAs($csViona)
            ->get("/cs-activity/wa/exports/{$rawRes->json('export_id')}/download-txt")
            ->assertOk();
        $this->assertSame('7788,60172223344,60129998888', trim((string) $rawDl->streamedContent()));
    }

    public function test_wa_leads_filtering_by_date_source_search_sort_and_exports(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csVia = User::where('email', 'cs-via@gmail.com')->firstOrFail();

        $exportDay1 = CsWaChatExport::create([
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-01',
            'cs_phone' => '6281111111111',
            'source_type' => 'wa_bridge',
            'analysis_source' => 'ai',
        ]);

        $exportDay2 = CsWaChatExport::create([
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'export_date' => '2026-12-02',
            'cs_phone' => '6282222222222',
            'source_type' => 'txt_paste',
            'analysis_source' => 'local_fallback',
        ]);

        // Phone 6285280901234 contains "8090" so wa_search=8090 matches both ID 8090 and phone containing 8090
        CsWaChatLead::create([
            'export_id' => $exportDay1->id,
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-01',
            'lead_code' => '8090',
            'has_lead_code' => true,
            'customer_phone' => '6281355550001',
            'customer_name' => 'Andi Alpha',
            'cs_phone' => '6281111111111',
            'extraction_source' => 'ai',
        ]);

        CsWaChatLead::create([
            'export_id' => $exportDay2->id,
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'export_date' => '2026-12-02',
            'lead_code' => '8900',
            'has_lead_code' => true,
            'customer_phone' => '6285280901234',
            'customer_name' => 'Budi Beta',
            'cs_phone' => '6282222222222',
            'extraction_source' => 'local',
        ]);

        CsWaChatLead::create([
            'export_id' => $exportDay2->id,
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-02',
            'lead_code' => '9100',
            'has_lead_code' => true,
            'customer_phone' => '6281977778888',
            'customer_name' => 'Citra Gamma',
            'cs_phone' => '6281111111111',
            'extraction_source' => 'ai',
        ]);

        // 1. "Semua ID Chat" filter dropdown/prop is removed; wa_search still matches IDs and phones
        $this->actingAs($dealerAziz)
            ->get('/cs-activity?start_date=2026-12-01&end_date=2026-12-31&tab=whatsapp&wa_search=8090')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->missing('waLeadCodes')
                ->missing('waFilters.lead_code')
                ->where('waFilters.search', '8090')
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->has('waLeads.data', 2)
                )
            );

        // 2. Scoped .txt export respects cs_phone filter cleanly
        $phoneTxt = $this->actingAs($dealerAziz)
            ->get('/cs-activity/wa/leads/export?start_date=2026-12-01&end_date=2026-12-31&wa_cs_phone=6281111111111&format=txt')
            ->assertOk();
        $this->assertStringContainsString('phone-6281111111111', (string) $phoneTxt->headers->get('content-disposition'));
        $lines = explode("\n", trim((string) file_get_contents($phoneTxt->getFile()->getPathname())));
        sort($lines);
        $this->assertSame([
            '8090,6281355550001,6281111111111',
            '9100,6281977778888,6281111111111',
        ], $lines);

        // 3. Filter by wa_date_from & wa_date_to + wa_source=local + wa_per_page=50
        $this->actingAs($dealerAziz)
            ->get('/cs-activity?start_date=2026-12-01&end_date=2026-12-31&tab=whatsapp&wa_date_from=2026-12-02&wa_date_to=2026-12-02&wa_source=local&wa_per_page=50')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('waFilters.date_from', '2026-12-02')
                ->where('waFilters.date_to', '2026-12-02')
                ->where('waFilters.source', 'local')
                ->where('waFilters.per_page', 50)
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->where('waLeads.per_page', 50)
                    ->has('waLeads.data', 1)
                    ->where('waLeads.data.0.lead_code', '8900')
                )
            );

        // 4. Searching local 08... format matches stored 628... number
        $this->actingAs($dealerAziz)
            ->get('/cs-activity?start_date=2026-12-01&end_date=2026-12-31&tab=whatsapp&wa_search=0813-5555-0001')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->has('waLeads.data', 1)
                    ->where('waLeads.data.0.lead_code', '8090')
                )
            );

        // 5. Sort by customer_phone ASC + wa_sort_dir=asc
        $this->actingAs($dealerAziz)
            ->get('/cs-activity?start_date=2026-12-01&end_date=2026-12-31&tab=whatsapp&wa_sort_by=customer_phone&wa_sort_dir=asc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('waFilters.sort_by', 'customer_phone')
                ->where('waFilters.sort_dir', 'asc')
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->has('waLeads.data', 3)
                    ->where('waLeads.data.0.customer_phone', '6281355550001')
                    ->where('waLeads.data.2.customer_phone', '6285280901234')
                )
            );
    }

    public function test_wa_status_refresh_flag_forwards_to_bridge_and_exposes_last_message_time(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $sessionKey = 'cs-' . $csViona->id;

        Http::fake([
            "http://127.0.0.1:3100/sessions/{$sessionKey}/status*" => Http::response([
                'ok' => true,
                'bridge_version' => 6,
                'session_key' => $sessionKey,
                'status' => 'connected',
                'socket_open' => true,
                'cs_phone' => '6281299990001',
                'cs_name' => 'Viona',
                'database_file' => 'phone-6281299990001.sqlite',
                'message_count_today' => 14,
                'last_message_time_today' => '11:48',
                'last_checked_at' => '2026-12-04T04:48:00.000Z',
            ], 200),
        ]);

        $this->actingAs($csViona)
            ->getJson("/cs-activity/wa/status?team_id={$team->id}&cs_user_id={$csViona->id}&refresh=1")
            ->assertOk()
            ->assertJsonPath('session.status', 'connected')
            ->assertJsonPath('session.socket_open', true)
            ->assertJsonPath('session.message_count_today', 14)
            ->assertJsonPath('session.last_message_time_today', '11:48');

        Http::assertSent(fn ($req) => str_contains($req->url(), "/sessions/{$sessionKey}/status") && ($req['refresh'] ?? null) == 1);
    }

    public function test_wa_leads_bulk_destroy_and_rbac_enforcement(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csVia = User::where('email', 'cs-via@gmail.com')->firstOrFail();

        $expViona = CsWaChatExport::create([
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-04',
            'cs_phone' => '6281111111111',
            'source_type' => 'txt_paste',
        ]);
        $expVia = CsWaChatExport::create([
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'export_date' => '2026-12-04',
            'cs_phone' => '6282222222222',
            'source_type' => 'txt_paste',
        ]);

        $vionaLead1 = CsWaChatLead::create([
            'export_id' => $expViona->id,
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-04',
            'lead_code' => '8101',
            'has_lead_code' => true,
            'customer_phone' => '6281300001001',
            'cs_phone' => '6281111111111',
        ]);
        $vionaLead2 = CsWaChatLead::create([
            'export_id' => $expViona->id,
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-04',
            'lead_code' => '8102',
            'has_lead_code' => true,
            'customer_phone' => '6281300001002',
            'cs_phone' => '6281111111111',
        ]);
        $viaLead = CsWaChatLead::create([
            'export_id' => $expVia->id,
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'export_date' => '2026-12-04',
            'lead_code' => '8201',
            'has_lead_code' => true,
            'customer_phone' => '6281300002001',
            'cs_phone' => '6282222222222',
        ]);

        // Viona cannot batch-delete a selection containing Via's lead
        $this->actingAs($csViona)
            ->post('/cs-activity/wa/leads/bulk-destroy', [
                'lead_ids' => [$vionaLead1->id, $viaLead->id],
            ])
            ->assertForbidden();
        $this->assertDatabaseHas('cs_wa_chat_leads', ['id' => $vionaLead1->id]);
        $this->assertDatabaseHas('cs_wa_chat_leads', ['id' => $viaLead->id]);

        // Viona can batch-delete her own leads
        $this->actingAs($csViona)
            ->post('/cs-activity/wa/leads/bulk-destroy', [
                'lead_ids' => [$vionaLead1->id, $vionaLead2->id],
            ])
            ->assertRedirect();
        $this->assertDatabaseMissing('cs_wa_chat_leads', ['id' => $vionaLead1->id]);
        $this->assertDatabaseMissing('cs_wa_chat_leads', ['id' => $vionaLead2->id]);
        $this->assertDatabaseHas('cs_wa_chat_leads', ['id' => $viaLead->id]);

        // Manager can batch-delete remaining team lead cleanly
        $this->actingAs($dealerAziz)
            ->post('/cs-activity/wa/leads/bulk-destroy', [
                'lead_ids' => [$viaLead->id],
            ])
            ->assertRedirect();
        $this->assertDatabaseMissing('cs_wa_chat_leads', ['id' => $viaLead->id]);
    }

    public function test_purge_disconnected_cs_phone_cleans_records_while_blocking_connected_phone(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csVia = User::where('email', 'cs-via@gmail.com')->firstOrFail();

        // Active connected phone on Viona
        $activeSession = CsWhatsappSession::create([
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'session_key' => 'cs-' . $csViona->id,
            'cs_phone' => '6281111111111',
            'status' => 'connected',
        ]);

        // Disconnected old phone on Via
        $staleSession = CsWhatsappSession::create([
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'session_key' => 'cs-' . $csVia->id,
            'cs_phone' => '6289999999999',
            'status' => 'disconnected',
        ]);

        Storage::disk('local')->put('wa-exports/old-stale.txt', "8900,6281300001111,6289999999999\n");

        $staleExport = CsWaChatExport::create([
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'cs_whatsapp_session_id' => $staleSession->id,
            'export_date' => '2026-12-04',
            'cs_phone' => '6289999999999',
            'source_type' => 'wa_bridge',
            'txt_storage_path' => 'wa-exports/old-stale.txt',
        ]);

        $staleLead = CsWaChatLead::create([
            'export_id' => $staleExport->id,
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'export_date' => '2026-12-04',
            'lead_code' => '8900',
            'has_lead_code' => true,
            'customer_phone' => '6281300001111',
            'cs_phone' => '6289999999999',
        ]);

        Http::fake([
            'http://127.0.0.1:3100/health' => Http::response([
                'ok' => true,
                'sessions' => [
                    ['session_key' => $activeSession->session_key, 'status' => 'connected', 'cs_phone' => '6281111111111'],
                ],
            ], 200),
            'http://127.0.0.1:3100/phones/6289999999999/purge' => Http::response([
                'ok' => true,
                'cs_phone' => '6289999999999',
                'removed_db' => true,
            ], 200),
        ]);

        // 1. Connected phone cannot be purged
        $this->actingAs($csViona)
            ->post('/cs-activity/wa/cs-phones/purge', [
                'cs_phone' => '6281111111111',
            ])
            ->assertSessionHasErrors(['cs_phone']);

        // 2. Disconnected phone can be purged cleanly (DB rows, txt file, session phone, and WA bridge DB)
        $this->actingAs($csVia)
            ->post('/cs-activity/wa/cs-phones/purge', [
                'cs_phones' => ['6289999999999'],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('cs_wa_chat_leads', ['id' => $staleLead->id]);
        $this->assertDatabaseMissing('cs_wa_chat_exports', ['id' => $staleExport->id]);
        Storage::disk('local')->assertMissing('wa-exports/old-stale.txt');
        $this->assertNull($staleSession->fresh()->cs_phone);
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/phones/6289999999999/purge'));
    }

    public function test_wa_leads_block_duplicate_rows_in_db_table_summary_and_exports(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csVia = User::where('email', 'cs-via@gmail.com')->firstOrFail();

        $exportDay1 = CsWaChatExport::create([
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-01',
            'cs_phone' => '6281111111111',
            'source_type' => 'txt_paste',
            'analysis_source' => 'local_fallback',
        ]);

        // 1. Simulate legacy same-day duplicate (including null cs_phone + repeated row) plus cross-day identical lead
        CsWaChatLead::create([
            'export_id' => $exportDay1->id,
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-01',
            'lead_code' => '8090',
            'has_lead_code' => true,
            'customer_phone' => '6281355550001',
            'customer_name' => 'Legacy Null Phone',
            'cs_phone' => null,
            'extraction_source' => 'local',
        ]);

        CsWaChatLead::create([
            'export_id' => $exportDay1->id,
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-01',
            'lead_code' => '8090',
            'has_lead_code' => true,
            'customer_phone' => '6281355550001',
            'customer_name' => 'Stale Day1 First',
            'cs_phone' => '6281111111111',
            'extraction_source' => 'local',
        ]);

        CsWaChatLead::create([
            'export_id' => $exportDay1->id,
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-01',
            'lead_code' => '8090',
            'has_lead_code' => true,
            'customer_phone' => '6281355550001',
            'customer_name' => 'Stale Day1 Second',
            'cs_phone' => '6281111111111',
            'extraction_source' => 'local',
        ]);

        // Same-day duplicate with null customer_phone (same lead_code + cs_phone)
        CsWaChatLead::create([
            'export_id' => $exportDay1->id,
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-01',
            'lead_code' => '7777',
            'has_lead_code' => true,
            'customer_phone' => null,
            'cs_phone' => '6281111111111',
            'extraction_source' => 'local',
        ]);

        // Re-run local analysis for Day 1 with repeated same-customer chats inside one payload
        $dupTxt = <<<'TXT'
=== CHAT #1 ===
CUSTOMER_PHONE: 6281355550001
CONTACT_NAME: Andi Pertama
CS_PHONE: 6281111111111
MESSAGES (TEXT ONLY):
[09:00] Customer: 8090 Kak mau tanya

=== CHAT #2 ===
CUSTOMER_PHONE: 0813-5555-0001
CONTACT_NAME: Andi Ulang
CS_PHONE: 6281111111111
MESSAGES (TEXT ONLY):
[09:15] Customer: 8090 Jadinya pesan ini ya

=== CHAT #3 ===
CUSTOMER_PHONE: -
CONTACT_NAME: Tanpa Nomor
CS_PHONE: 6281111111111
MESSAGES (TEXT ONLY):
[10:00] Customer: 7777 Kak order
TXT;

        $analyzeRes = $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-01',
                'source_type' => 'txt_paste',
                'cs_phone' => '6281111111111',
                'raw_text' => $dupTxt,
                'mode' => 'local',
            ])
            ->assertOk()
            ->assertJsonPath('matched_id_count', 2);

        $txtPreviewLines = explode("\n", trim((string) $analyzeRes->json('clean_txt_preview')));
        $this->assertSame([
            '8090,6281355550001,6281111111111',
            '7777,-,6281111111111',
        ], $txtPreviewLines);

        // Stale duplicates on 2026-12-01 must have been collapsed to exactly 1 row each in DB
        $this->assertSame(
            1,
            CsWaChatLead::withoutGlobalScopes()
                ->where('team_id', $team->id)
                ->where('export_date', '2026-12-01')
                ->where('customer_phone', '6281355550001')
                ->count()
        );
        $this->assertSame(
            1,
            CsWaChatLead::withoutGlobalScopes()
                ->where('team_id', $team->id)
                ->where('export_date', '2026-12-01')
                ->where('lead_code', '7777')
                ->count()
        );

        // 2. Same identical (8090, 6281355550001, 6281111111111) appears again on 2026-12-02,
        // PLUS a different WA Business CS phone (6282222222222) handles the same customer + ID (must NOT be blocked!)
        $exportDay2 = CsWaChatExport::create([
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-02',
            'cs_phone' => '6281111111111',
            'source_type' => 'txt_paste',
            'analysis_source' => 'local_fallback',
        ]);

        CsWaChatLead::create([
            'export_id' => $exportDay2->id,
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-02',
            'lead_code' => '8090',
            'has_lead_code' => true,
            'customer_phone' => '6281355550001',
            'customer_name' => 'Andi Hari Kedua',
            'cs_phone' => '6281111111111',
            'extraction_source' => 'local',
        ]);

        CsWaChatLead::create([
            'export_id' => $exportDay2->id,
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'export_date' => '2026-12-02',
            'lead_code' => '8090',
            'has_lead_code' => true,
            'customer_phone' => '6281355550001',
            'customer_name' => 'Andi Via WA CS Lain',
            'cs_phone' => '6282222222222',
            'extraction_source' => 'local',
        ]);

        // Over full period 2026-12-01..2026-12-31, table & summary & export show 3 unique rows (1 for 8090@1111 newest Dec2, 1 for 7777@1111, 1 for 8090@2222)
        $this->actingAs($dealerAziz)
            ->get('/cs-activity?start_date=2026-12-01&end_date=2026-12-31&tab=whatsapp')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('waSummary.totalLeads', 3)
                ->where('waSummary.withIdCount', 3)
                ->where('waSummary.uniqueIdCount', 2)
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->where('waLeads.total', 3)
                    ->has('waLeads.data', 3)
                )
            );

        $exportAllTxt = $this->actingAs($dealerAziz)
            ->get('/cs-activity/wa/leads/export?start_date=2026-12-01&end_date=2026-12-31&format=txt')
            ->assertOk();
        $exportAllLines = explode("\n", trim((string) file_get_contents($exportAllTxt->getFile()->getPathname())));
        sort($exportAllLines);
        $this->assertSame([
            '7777,-,6281111111111',
            '8090,6281355550001,6281111111111',
            '8090,6281355550001,6282222222222',
        ], $exportAllLines);

        // Single-day filter for 2026-12-01 still displays Day 1's 8090 row (since Day 2 is outside that filter scope)
        $this->actingAs($dealerAziz)
            ->get('/cs-activity?start_date=2026-12-01&end_date=2026-12-31&tab=whatsapp&wa_date_from=2026-12-01&wa_date_to=2026-12-01')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->where('waLeads.total', 2)
                )
            );

        // Per-day report sync keeps accurate counts for both 2026-12-01 (2 leads) and 2026-12-02 (1 lead for csViona)
        $this->actingAs($dealerAziz)
            ->post('/cs-activity/wa/sync-report', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'report_date' => '2026-12-01',
                'count_mode' => 'matched_only',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $syncedReport = CsDailyReport::withoutGlobalScopes()
            ->where('team_id', $team->id)
            ->where('cs_user_id', $csViona->id)
            ->whereDate('report_date', '2026-12-01')
            ->firstOrFail();
        $this->assertSame(2, $syncedReport->incoming_chats);
    }

    public function test_wib_timezone_bridge_timestamp_sync_and_summary_filter_parity(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $sessionKey = 'cs-' . $csViona->id;

        // 1. Bridge UTC ISO timestamps (e.g. 2026-12-03T18:05:00Z) must convert to 2026-12-04 01:05:00+07:00 WIB
        Http::fake([
            "http://127.0.0.1:3100/sessions/{$sessionKey}/status*" => Http::response([
                'ok' => true,
                'bridge_version' => 6,
                'session_key' => $sessionKey,
                'status' => 'connected',
                'socket_open' => true,
                'syncing_history' => true,
                'cs_phone' => '6281111111111',
                'cs_name' => 'Viona',
                'last_connected_at' => '2026-12-03T18:05:00.000Z',
                'last_synced_at' => '2026-12-04T09:15:30+07:00',
                'last_history_sync_at' => '2026-12-04T09:15:45+07:00',
                'message_count_today' => 3,
                'last_message_time_today' => '09:15',
            ], 200),
        ]);

        $this->actingAs($csViona)
            ->getJson("/cs-activity/wa/status?team_id={$team->id}&cs_user_id={$csViona->id}")
            ->assertOk()
            ->assertJsonPath('session.syncing_history', true)
            ->assertJsonPath('session.last_connected_at', '2026-12-04T01:05:00+07:00')
            ->assertJsonPath('session.last_synced_at', '2026-12-04T09:15:30+07:00')
            ->assertJsonPath('session.last_history_sync_at', '2026-12-04T09:15:45+07:00');

        // 2. Multi-day AI batch where SAME customer chats on two distinct dates preserves both dates + 24h WIB time normalization
        $multiDayRaw = <<<'TXT'
# CS_PHONE: 6281111111111
=== CHAT #1 ===
CHAT_DATE: 2026-12-01
CUSTOMER_PHONE: 6281355550001
CS_PHONE: 6281111111111
MESSAGES (TEXT ONLY):
[9:05 PM] Customer: 8001 Order tanggal satu

=== CHAT #2 ===
CHAT_DATE: 2026-12-02
CUSTOMER_PHONE: 6281355550001
CS_PHONE: 6281111111111
MESSAGES (TEXT ONLY):
[08:30] Customer: 8002 Order baru tanggal dua
TXT;

        $aiJson = json_encode([
            'cs_phone' => '6281111111111',
            'items' => [
                ['lead_code' => '8001', 'customer_phone' => '6281355550001', 'cs_phone' => '6281111111111'],
                ['lead_code' => '8002', 'customer_phone' => '6281355550001', 'cs_phone' => '6281111111111'],
            ],
        ]);

        Http::fake([
            'https://herbalcarebytasya.my.id/v1/chat/completions' => Http::response([
                'model' => 'ag/gemini-2.5-flash',
                'choices' => [['message' => ['content' => $aiJson]]],
            ], 200),
        ]);

        $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
                'export_date' => '2026-12-02',
                'source_type' => 'txt_paste',
                'cs_phone' => '6281111111111',
                'raw_text' => $multiDayRaw,
                'mode' => 'ai',
            ])
            ->assertOk()
            ->assertJsonPath('matched_id_count', 2);

        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'team_id' => $team->id,
            'export_date' => '2026-12-01',
            'lead_code' => '8001',
            'first_message_time' => '21:05',
        ]);
        $this->assertDatabaseHas('cs_wa_chat_leads', [
            'team_id' => $team->id,
            'export_date' => '2026-12-02',
            'lead_code' => '8002',
            'first_message_time' => '08:30',
        ]);

        // 3. Filtering sub-date & wa_source updates waSummary synchronously to match waLeads table
        $this->actingAs($dealerAziz)
            ->get('/cs-activity?start_date=2026-12-01&end_date=2026-12-31&tab=whatsapp&wa_date_from=2026-12-01&wa_date_to=2026-12-01&wa_search=8001')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('waSummary.withIdCount', 1)
                ->where('waSummary.withoutIdCount', 0)
                ->where('waSummary.uniqueIdCount', 1)
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->where('waLeads.total', 1)
                    ->where('waLeads.data.0.lead_code', '8001')
                )
            );
    }

    public function test_ignored_chats_record_reasons_for_ui_while_repeat_customer_new_id_is_kept(): void
    {
        Storage::fake('local');
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        // Suppose 4 chats entered: 2 valid IDs, 1 bank-account-only ignored by AI/parser, 1 CS-only reply ignored
        $rawTxt = <<<'TXT'
# CS_PHONE: 6281111111111
=== CHAT #1 ===
CHAT_DATE: 2026-12-04
CUSTOMER_PHONE: 6281355550001
CONTACT_NAME: Andi Valid
CS_PHONE: 6281111111111
MESSAGES (TEXT ONLY):
[09:10] Customer: 8900 Halo kak mau order

=== CHAT #2 ===
CHAT_DATE: 2026-12-04
CUSTOMER_PHONE: 6285722220002
CONTACT_NAME: Pak Bank
CS_PHONE: 6281111111111
MESSAGES (TEXT ONLY):
[09:20] Customer: Transfer BCA rekening 5220304050

=== CHAT #3 ===
CHAT_DATE: 2026-12-04
CUSTOMER_PHONE: 6289633330003
CONTACT_NAME: Followup CS
CS_PHONE: 6281111111111
MESSAGES (TEXT ONLY):
[09:30] CS: Halo kak, ini CS Viona follow up ya

=== CHAT #4 ===
CHAT_DATE: 2026-12-04
CUSTOMER_PHONE: 6287744440004
CONTACT_NAME: Ibu Sari Valid
CS_PHONE: 6281111111111
MESSAGES (TEXT ONLY):
[10:00] Customer: 9900110 Mau pesan lagi ya
TXT;

        $aiJson = json_encode([
            'cs_phone' => '6281111111111',
            'items' => [
                ['lead_code' => '8900', 'customer_phone' => '6281355550001', 'cs_phone' => '6281111111111', 'chat_date' => '2026-12-04'],
                // AI tries hallucinating bank number as lead_code -> must be rejected with clear reason
                ['lead_code' => '5220304050', 'customer_phone' => '6285722220002', 'cs_phone' => '6281111111111', 'chat_date' => '2026-12-04'],
                ['lead_code' => '9900110', 'customer_phone' => '6287744440004', 'cs_phone' => '6281111111111', 'chat_date' => '2026-12-04'],
            ],
        ]);

        Http::fake([
            'https://herbalcarebytasya.my.id/v1/chat/completions' => Http::response([
                'model' => 'ag/gemini-2.5-flash',
                'choices' => [['message' => ['content' => $aiJson]]],
            ], 200),
        ]);

        $res = $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-04',
                'source_type' => 'txt_paste',
                'cs_phone' => '6281111111111',
                'raw_text' => $rawTxt,
                'mode' => 'ai',
            ])
            ->assertOk()
            ->assertJsonPath('total_chats_in_txt', 4)
            ->assertJsonPath('matched_id_count', 2)
            ->assertJsonPath('unmatched_count', 2);

        $ignoredList = $res->json('ignored_chats');
        $this->assertCount(2, $ignoredList);

        $export = CsWaChatExport::findOrFail($res->json('export_id'));
        $this->assertCount(2, $export->ignored_chats_json);

        // UI /cs-activity?tab=whatsapp loads waIgnoredLeads with clear Indonesian ignore_reason
        $this->actingAs($dealerAziz)
            ->get('/cs-activity?start_date=2026-12-01&end_date=2026-12-31&tab=whatsapp')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('waSummary.withIdCount', 2)
                ->where('waSummary.withoutIdCount', 2)
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->has('waLeads.data', 2)
                    ->has('waIgnoredLeads', 2)
                    ->where('waIgnoredLeads.0.is_ignored', true)
                )
            );

        // Searching a customer phone in wa_search surfaces why they were ignored
        $this->actingAs($dealerAziz)
            ->get('/cs-activity?start_date=2026-12-01&end_date=2026-12-31&tab=whatsapp&wa_search=085722220002')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('waSummary.withoutIdCount', 1)
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->has('waIgnoredLeads', 1)
                    ->where('waIgnoredLeads.0.customer_phone', '6285722220002')
                )
            );

        // When repeat customer Andi (6281355550001) sends a NEW ID on a new date (or Pak Bank later sends valid ID),
        // repeat customer with new ID is kept separately AND Pak Bank leaves ignored list cleanly
        $day2Txt = <<<'TXT'
# CS_PHONE: 6281111111111
=== CHAT #1 ===
CHAT_DATE: 2026-12-05
CUSTOMER_PHONE: 6281355550001
CONTACT_NAME: Andi Repeat New ID
CS_PHONE: 6281111111111
MESSAGES (TEXT ONLY):
[11:00] Customer: 9500 Order repeat paket baru

=== CHAT #2 ===
CHAT_DATE: 2026-12-04
CUSTOMER_PHONE: 6285722220002
CONTACT_NAME: Pak Bank Belakangan Kirim ID
CS_PHONE: 6281111111111
MESSAGES (TEXT ONLY):
[14:15] Customer: 9600 Ini ID saya kak
TXT;

        $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'start_date' => '2026-12-04',
                'end_date' => '2026-12-05',
                'export_date' => '2026-12-05',
                'source_type' => 'txt_paste',
                'cs_phone' => '6281111111111',
                'raw_text' => $day2Txt,
                'mode' => 'local',
            ])
            ->assertOk()
            ->assertJsonPath('matched_id_count', 2);

        $this->actingAs($dealerAziz)
            ->get('/cs-activity?start_date=2026-12-01&end_date=2026-12-31&tab=whatsapp')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('waSummary.withIdCount', 4)
                ->loadDeferredProps('wa', fn (Assert $deferred) => $deferred
                    ->has('waLeads.data', 4)
                    ->has('waIgnoredLeads', 1)
                    ->where('waIgnoredLeads.0.customer_phone', '6289633330003')
                )
            );
    }

    public function test_destroy_all_leads_respects_active_filters_and_user_scope(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csVia = User::where('email', 'cs-via@gmail.com')->firstOrFail();

        $expViona = CsWaChatExport::create([
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-04',
            'cs_phone' => '6281111111111',
            'source_type' => 'txt_paste',
            'analysis_source' => 'ai',
            'unmatched_count' => 1,
            'ignored_chats_json' => [
                [
                    'chat_date' => '2026-12-04',
                    'customer_phone' => '6289900001111',
                    'cs_phone' => '6281111111111',
                    'ignore_reason' => 'Chat hanya berisi nomor HP.',
                ],
            ],
        ]);

        $expVia = CsWaChatExport::create([
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'export_date' => '2026-12-04',
            'cs_phone' => '6282222222222',
            'source_type' => 'txt_paste',
            'analysis_source' => 'local_fallback',
        ]);

        $vionaLead1 = CsWaChatLead::create([
            'export_id' => $expViona->id,
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-04',
            'lead_code' => '8001',
            'has_lead_code' => true,
            'customer_phone' => '6281300001001',
            'cs_phone' => '6281111111111',
            'extraction_source' => 'ai',
        ]);
        $vionaLead2 = CsWaChatLead::create([
            'export_id' => $expViona->id,
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => '2026-12-04',
            'lead_code' => '8002',
            'has_lead_code' => true,
            'customer_phone' => '6281300001002',
            'cs_phone' => '6281111111111',
            'extraction_source' => 'ai',
        ]);
        $viaLead = CsWaChatLead::create([
            'export_id' => $expVia->id,
            'team_id' => $team->id,
            'cs_user_id' => $csVia->id,
            'export_date' => '2026-12-04',
            'lead_code' => '9001',
            'has_lead_code' => true,
            'customer_phone' => '6281300002001',
            'cs_phone' => '6282222222222',
            'extraction_source' => 'local',
        ]);

        // 1. CS Viona calling destroy-all CANNOT touch CS Via's data (even if trying to pass Via's cs_id!)
        $this->actingAs($csViona)
            ->post('/cs-activity/wa/leads/destroy-all', [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'cs_id' => (string) $csVia->id,
                'include_ignored' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('cs_wa_chat_leads', ['id' => $vionaLead1->id]);
        $this->assertDatabaseMissing('cs_wa_chat_leads', ['id' => $vionaLead2->id]);
        $this->assertDatabaseHas('cs_wa_chat_leads', ['id' => $viaLead->id]);
        $this->assertSame(0, $expViona->fresh()->unmatched_count);
        $this->assertNull($expViona->fresh()->ignored_chats_json);

        // 2. Manager (dealerAziz) deleting remaining filtered data removes Via's lead too
        $this->actingAs($dealerAziz)
            ->post('/cs-activity/wa/leads/destroy-all', [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'wa_cs_phone' => '6282222222222',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('cs_wa_chat_leads', ['id' => $viaLead->id]);
    }
}

