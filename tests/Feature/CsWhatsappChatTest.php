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
        $expectedTxt = "8900, 6281311110001, 6281299990001\n8901, 6285722220002, 6281299990001";
        $this->assertSame($expectedTxt, $storedTxt);
        $this->assertStringNotContainsString('<Media omitted>', $storedTxt);
        $this->assertStringNotContainsString('Halo kak, saya mau pesan paket DVN 1 box', $storedTxt);

        // 4. Download saved .txt & direct bridge download return ONLY ID, customer phone, CS WA phone
        $downloadRes = $this->actingAs($csViona)
            ->get("/cs-activity/wa/exports/{$exportId}/download-txt")
            ->assertOk();
        $this->assertSame($expectedTxt, $downloadRes->streamedContent());

        $previewDownloadRes = $this->actingAs($csViona)
            ->get("/cs-activity/wa/preview-txt?team_id={$team->id}&cs_user_id={$csViona->id}&export_date=2026-12-01&download=1&mode=local")
            ->assertOk();
        $this->assertSame($expectedTxt, $previewDownloadRes->getContent());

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
                'bridge_version' => 3,
                'session_key' => $sessionKey,
                'status' => 'connected',
                'cs_phone' => '6281299990001',
                'target_date' => '2026-11-02',
                'requested_chats' => 25,
                'messages_on_target_date' => 14,
                'available_dates' => [
                    ['date' => '2026-12-01', 'message_count' => 94],
                    ['date' => '2026-11-02', 'message_count' => 14],
                ],
            ], 200),
            "http://127.0.0.1:3100/sessions/{$sessionKey}/export-txt*" => Http::response([
                'ok' => true,
                'bridge_version' => 3,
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
            ->assertJsonPath('bridge_version', 3)
            ->assertJsonPath('requested_chats', 25)
            ->assertJsonPath('messages_on_target_date', 14)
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
            "8900, 6281310000001, 6281288887777\n8901, 6281310000002, 6281288887777",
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

    public function test_strict_wa_analyzer_rules_ignore_no_id_phone_numbers_and_chat_3_plus_ids(): void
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
[09:10] Customer: Cek resi pengiriman saya dong

=== CHAT #4 ===
CUSTOMER_PHONE: 6285111318618
CONTACT_NAME: +62 851-1131-8618
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:15] Customer: Hubungi nomor saya 0813-8900-1234
[09:16] CS: Nomor alternatif 812-3456-7890 dicatat ya

=== CHAT #5 ===
CUSTOMER_PHONE: 6287744440005
CONTACT_NAME: Rina
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:20] Customer: Halo admin
[09:21] CS: Iya kak ada yang bisa dibantu?
[09:22] Customer: Ini kode iklan 8902 saya baru kirim di chat ke-3

=== CHAT #6 ===
CUSTOMER_PHONE: 6287855550006
CONTACT_NAME: 8903 Pak Budi
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:30] Customer: Pagi kak
[09:31] CS: Pagi, butuh produk apa?
TXT;

        // AI tries to sneak in ID 8900 (phone segment), 8902 (chat #3), and 8903 (CONTACT_NAME only)
        $rogueAiJson = json_encode([
            'cs_phone' => '6281299990001',
            'items' => [
                ['lead_code' => '8900', 'customer_phone' => '6281311110001', 'cs_phone' => '6281299990001'],
                ['lead_code' => '8901', 'customer_phone' => '6285722220002', 'cs_phone' => '6281299990001'],
                ['lead_code' => null, 'customer_phone' => '6289633330003', 'cs_phone' => '6281299990001'],
                ['lead_code' => '8900', 'customer_phone' => '6285111318618', 'cs_phone' => '6281299990001'],
                ['lead_code' => '8902', 'customer_phone' => '6287744440005', 'cs_phone' => '6281299990001'],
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
            ->assertJsonPath('matched_id_count', 2)
            ->assertJsonPath('unmatched_count', 4);

        $exportId = $aiRes->json('export_id');

        // Also test local mode directly produces identical strict 2 matched / 4 ignored results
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
            ->assertJsonPath('matched_id_count', 2)
            ->assertJsonPath('unmatched_count', 4);

        // Ignored chats (no ID, phone numbers, chat #3+, CONTACT_NAME-only) must NOT be in cs_wa_chat_leads
        foreach (['6289633330003', '6285111318618', '6287744440005', '6287855550006'] as $ignoredPhone) {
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

        // Chat #1 and Chat #2 valid IDs ARE saved and output in .txt
        $downloadRes = $this->actingAs($csViona)
            ->get("/cs-activity/wa/exports/{$exportId}/download-txt")
            ->assertOk();
        $this->assertSame(
            "8900, 6281311110001, 6281299990001\n8901, 6285722220002, 6281299990001",
            $readDownload($downloadRes)
        );

        // When zero chats pass all 3 rules, .txt output must be strictly empty (never '-, phone, cs_phone')
        $zeroTxt = <<<TXT
# CS_PHONE: 6281299990001
=== CHAT #1 ===
CUSTOMER_PHONE: 6285111318618
CS_PHONE: 6281299990001
MESSAGES (TEXT ONLY):
[09:00] Customer: Halo
[09:01] CS: Iya kak
[09:02] Customer: 8999 di chat ke-3 saja
TXT;
        $zeroRes = $this->actingAs($csViona)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $team->id,
                'cs_user_id' => $csViona->id,
                'export_date' => '2026-12-03',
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
}

