<?php

namespace Tests\Feature;

use App\Models\CsContactSavePreference;
use App\Models\CsGoogleContactAccount;
use App\Models\CsGoogleContactSyncItem;
use App\Models\CsWhatsappSession;
use App\Models\Team;
use App\Models\User;
use App\Services\GoogleContactsService;
use App\Services\WaUnsavedContactParserService;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Contracts\Provider as SocialiteProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class CsGoogleContactsSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function sampleRawChatTxt(): string
    {
        return implode("\n", [
            '# OMSETIN WA BUSINESS CHAT EXPORT (TEXT ONLY)',
            '# CS_NAME: Ibra',
            '# CS_PHONE: 628216701284',
            '# DATE: 2026-12-10 s/d 2026-12-11',
            '# TOTAL_CHATS: 7',
            '==================================================',
            '',
            '=== CHAT #1 ===',
            'CHAT_DATE: 2026-12-10',
            'CUSTOMER_PHONE: 628216701284',
            'CONTACT_NAME: Ibra CS',
            'MESSAGES (TEXT ONLY):',
            '[08:00] Customer: PROMO [test self]',
            '',
            '=== CHAT #2 ===',
            'CHAT_DATE: 2026-12-10',
            'CUSTOMER_PHONE: 628111111111',
            'CONTACT_NAME: A3-10Des26',
            'MESSAGES (TEXT ONLY):',
            '[08:15] Customer: PROMO [sudah disave kode A]',
            '',
            '=== CHAT #3 ===',
            'CHAT_DATE: 2026-12-10',
            'CUSTOMER_PHONE: 628222222222',
            'CONTACT_NAME: Buyer-Budi',
            'MESSAGES (TEXT ONLY):',
            '[08:20] Customer: info harga dan promonya kak',
            '',
            '=== CHAT #4 ===',
            'CHAT_DATE: 2026-12-10',
            'CUSTOMER_PHONE: 628333333333',
            'CONTACT_NAME: Andi Non Promo',
            'MESSAGES (TEXT ONLY):',
            '[08:30] Customer: Halo kak apakah paket sudah dikirim?',
            '',
            '=== CHAT #5 ===',
            'CHAT_DATE: 2026-12-10',
            'CUSTOMER_PHONE: 628444444444',
            'CONTACT_NAME: Siti Baru',
            'MESSAGES (TEXT ONLY):',
            '[09:45] Customer: Halo kak mau info harga dan promonya dong',
            '',
            '=== CHAT #6 ===',
            'CHAT_DATE: 2026-12-10',
            'CUSTOMER_PHONE: 628555555555',
            'CONTACT_NAME: -',
            'MESSAGES (TEXT ONLY):',
            '[09:10] Customer: PROMO [EROJAN-01] mau tanya paket',
            '',
            '=== CHAT #7 ===',
            'CHAT_DATE: 2026-12-11',
            'CUSTOMER_PHONE: 628666666666',
            'CONTACT_NAME: Hendra',
            'MESSAGES (TEXT ONLY):',
            '[10:05] Customer: PROMO [EROJAN-02] tertarik kak',
            '',
        ]);
    }

    public function test_parser_matches_python_script_logic_exactly_and_generates_vcard(): void
    {
        $parser = app(WaUnsavedContactParserService::class);

        $result = $parser->parseRawChatText($this->sampleRawChatTxt(), [
            'only_promo_leads' => true,
            'reset_per_day' => true,
            'name_prefix' => 'A',
            'existing_phones' => ['+628999999999'],
            'existing_contact_names' => ['A5-10Des26'], // Highest from Google Contacts > A3-10Des26 in chat
            'ignore_phones' => ['085274325008'],
        ]);

        $this->assertSame(7, $result['total_blocks']);
        $this->assertSame('+628216701284', $result['cs_phone']);
        $this->assertSame(6, $result['unique_phones']); // 7 minus CS own phone
        $this->assertSame(2, $result['skipped_saved']); // A3-10Des26 + Buyer-Budi
        $this->assertSame(1, $result['skipped_non_promo']); // 628333333333
        $this->assertSame(3, $result['unsaved_count']);

        // Sorted chronologically: 2026-12-10 09:10 (628555...) -> A6-10Des26, 2026-12-10 09:45 (628444...) -> A7-10Des26, 2026-12-11 -> A1-11Des26
        $this->assertSame('A6-10Des26', $result['items'][0]['assigned_name']);
        $this->assertSame('+628555555555', $result['items'][0]['phone']);
        $this->assertSame('', $result['items'][0]['original_wa_name']); // '-' normalized to empty

        $this->assertSame('A7-10Des26', $result['items'][1]['assigned_name']);
        $this->assertSame('+628444444444', $result['items'][1]['phone']);
        $this->assertSame('Siti Baru', $result['items'][1]['original_wa_name']);

        $this->assertSame('A1-11Des26', $result['items'][2]['assigned_name']);
        $this->assertSame('+628666666666', $result['items'][2]['phone']);

        $vcf = $parser->buildVcfContent($result['items']);
        $this->assertStringContainsString("BEGIN:VCARD\nVERSION:3.0\nN:;A6-10Des26;;;\nFN:A6-10Des26\nTEL;TYPE=CELL:+628555555555\nEND:VCARD", $vcf);
        $this->assertStringContainsString("FN:A1-11Des26\nTEL;TYPE=CELL:+628666666666", $vcf);

        // Indonesian month formatting check
        $this->assertSame('5Mei26', $parser->formatDateId('2026-05-05'));
        $this->assertSame('1Agu26', $parser->formatDateId('2026-08-01'));
    }

    public function test_google_contacts_oauth_connect_and_callback_stores_encrypted_tokens_and_hides_them(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        config()->set('services.google.client_id', 'test-google-client-id');
        config()->set('services.google.client_secret', 'test-google-client-secret');

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $cs = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        // 1. Initiate OAuth connect
        $redirectProvider = Mockery::mock(SocialiteProvider::class);
        $redirectProvider->shouldReceive('scopes')->once()->with([
            'openid',
            'email',
            'profile',
            GoogleContactsService::CONTACTS_SCOPE,
        ])->andReturnSelf();
        $redirectProvider->shouldReceive('with')->once()->with([
            'access_type' => 'offline',
            'prompt' => 'consent select_account',
            'include_granted_scopes' => 'true',
        ])->andReturnSelf();
        $redirectProvider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/o/oauth2/auth?mock=1'));

        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($redirectProvider);

        $this->actingAs($owner)
            ->get(route('cs-activity.wa.google-contacts.connect', [
                'team_id' => $team->id,
                'cs_user_id' => $cs->id,
                'return_route' => 'cs-activity.wa.workspace',
            ]))
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth?mock=1');

        $this->assertSame('wa_contacts', session('google_auth_mode'));

        // 2. Callback with contacts scope granted
        $googleUser = new SocialiteUser();
        $googleUser->id = 'google-sub-987654';
        $googleUser->email = 'cs.viona.hp@gmail.com';
        $googleUser->name = 'Viona HP CS';
        $googleUser->avatar = 'https://lh3.googleusercontent.com/avatar.jpg';
        $googleUser->token = 'ya29.secret-access-token-abc';
        $googleUser->refreshToken = '1//secret-refresh-token-xyz';
        $googleUser->expiresIn = 3599;
        $googleUser->approvedScopes = ['openid', 'email', GoogleContactsService::CONTACTS_SCOPE];

        $callbackProvider = Mockery::mock(SocialiteProvider::class);
        $callbackProvider->shouldReceive('user')->once()->andReturn($googleUser);

        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($callbackProvider);

        $this->actingAs($owner)
            ->get('/auth/google/callback')
            ->assertRedirect(route('cs-activity.wa.workspace', ['cs_id' => $cs->id]))
            ->assertSessionHas('success');

        $account = CsGoogleContactAccount::where('cs_user_id', $cs->id)->firstOrFail();
        $this->assertSame('cs.viona.hp@gmail.com', $account->google_email);
        $this->assertFalse($account->auto_sync_enabled);
        $this->assertSame(1440, $account->auto_sync_interval_minutes);
        $this->assertSame(WaUnsavedContactParserService::DEFAULT_NAME_TEMPLATE, $account->name_template);
        $this->assertSame('ya29.secret-access-token-abc', $account->access_token);
        $this->assertSame('1//secret-refresh-token-xyz', $account->refresh_token);

        // Verify tokens are stored encrypted in DB (never plaintext)
        $rawRow = DB::table('cs_google_contact_accounts')->where('id', $account->id)->first();
        $this->assertNotSame('ya29.secret-access-token-abc', $rawRow->access_token);
        $this->assertNotSame('1//secret-refresh-token-xyz', $rawRow->refresh_token);

        // Verify Inertia payload hides OAuth tokens completely
        $this->actingAs($owner)
            ->get('/wa-business')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('waGoogleContacts.configured', true)
                ->where("waGoogleContacts.accounts.{$cs->id}.google_email", 'cs.viona.hp@gmail.com')
                ->where("waGoogleContacts.accounts.{$cs->id}.has_refresh_token", true)
                ->missing("waGoogleContacts.accounts.{$cs->id}.access_token")
                ->missing("waGoogleContacts.accounts.{$cs->id}.refresh_token")
            );
    }

    public function test_preview_sync_token_refresh_settings_vcf_and_disconnect_flow(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        config()->set('services.google.client_id', 'test-client');
        config()->set('services.google.client_secret', 'test-secret');
        config()->set('services.whatsapp_bridge.enabled', true);
        config()->set('services.whatsapp_bridge.url', 'http://127.0.0.1:3100');

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $cs = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $session = CsWhatsappSession::create([
            'team_id' => $team->id,
            'cs_user_id' => $cs->id,
            'session_key' => "cs-{$cs->id}",
            'cs_phone' => '628216701284',
            'status' => 'connected',
        ]);

        // Seed account with an EXPIRED access token to test automatic OAuth refresh_token flow
        $account = CsGoogleContactAccount::create([
            'team_id' => $team->id,
            'cs_user_id' => $cs->id,
            'connected_by_user_id' => $owner->id,
            'google_email' => 'hp.viona@gmail.com',
            'google_name' => 'HP Viona',
            'access_token' => 'expired-token',
            'refresh_token' => 'valid-refresh-token',
            'token_expires_at' => now()->subMinutes(10),
            'auto_sync_enabled' => true,
            'auto_sync_interval_minutes' => 15,
            'only_promo_leads' => true,
            'reset_per_day' => true,
            'name_prefix' => 'A',
            'start_counter' => 1,
        ]);

        // 1. Update settings (including daily 24h / 48h / weekly 10080 intervals)
        foreach ([1440, 2880, 10080] as $intervalMinutes) {
            $this->actingAs($owner)
                ->patchJson(route('cs-activity.wa.google-contacts.settings'), [
                    'team_id' => $team->id,
                    'cs_user_id' => $cs->id,
                    'auto_sync_enabled' => true,
                    'auto_sync_interval_minutes' => $intervalMinutes,
                    'only_promo_leads' => true,
                    'reset_per_day' => true,
                    'name_prefix' => 'A',
                    'start_counter' => 1,
                    'ignore_phones' => "085274325008\n+628111111112",
                ])
                ->assertOk()
                ->assertJsonPath('account.auto_sync_interval_minutes', $intervalMinutes)
                ->assertJsonPath('account.ignore_phones', ['+6285274325008', '+628111111112']);
        }

        $rawTxt = $this->sampleRawChatTxt();

        Http::fake([
            '127.0.0.1:3100/sessions/*/export-txt*' => Http::response([
                'ok' => true,
                'chat_count' => 7,
                'message_count' => 7,
                'cs_phone' => '628216701284',
                'txt_content' => $rawTxt,
            ], 200),
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fresh-refreshed-access-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
            // Existing Google Contacts already has +628444444444 saved as A4-10Des26
            'people.googleapis.com/v1/people/me/connections*' => Http::response([
                'connections' => [
                    [
                        'resourceName' => 'people/c100',
                        'names' => [['displayName' => 'A4-10Des26', 'givenName' => 'A4-10Des26']],
                        'phoneNumbers' => [['value' => '+628444444444']],
                    ],
                ],
            ], 200),
            'people.googleapis.com/v1/people:batchCreateContacts' => Http::response([
                'createdPeople' => [
                    [
                        'status' => [],
                        'person' => [
                            'resourceName' => 'people/c201',
                            'names' => [['givenName' => 'A5-10Des26']],
                            'phoneNumbers' => [['value' => '+628555555555']],
                        ],
                    ],
                    [
                        'status' => [],
                        'person' => [
                            'resourceName' => 'people/c202',
                            'names' => [['givenName' => 'A1-11Des26']],
                            'phoneNumbers' => [['value' => '+628666666666']],
                        ],
                    ],
                ],
            ], 200),
            'oauth2.googleapis.com/revoke' => Http::response([], 200),
        ]);

        // 2. Preview cross-checks live Google Contacts (+628444444444 is skipped, counter continues at A5-10Des26!)
        $this->actingAs($owner)
            ->postJson(route('cs-activity.wa.google-contacts.preview'), [
                'team_id' => $team->id,
                'cs_user_id' => $cs->id,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-11',
            ])
            ->assertOk()
            ->assertJsonPath('google_checked', true)
            ->assertJsonPath('google_contacts_checked_count', 1)
            ->assertJsonPath('unsaved_count', 2)
            ->assertJsonPath('items.0.assigned_name', 'A5-10Des26')
            ->assertJsonPath('items.0.phone', '+628555555555')
            ->assertJsonPath('items.1.assigned_name', 'A1-11Des26')
            ->assertJsonPath('items.1.phone', '+628666666666');

        // Confirm token was refreshed automatically
        $account->refresh();
        $this->assertSame('fresh-refreshed-access-token', $account->access_token);

        // 3. Execute actual sync to Google Contacts
        $this->actingAs($owner)
            ->postJson(route('cs-activity.wa.google-contacts.sync'), [
                'team_id' => $team->id,
                'cs_user_id' => $cs->id,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-11',
            ])
            ->assertOk()
            ->assertJsonPath('saved_count', 2)
            ->assertJsonPath('failed_count', 0)
            ->assertJsonPath('sync_status', 'success')
            ->assertJsonPath('account.total_saved_contacts', 2);

        $this->assertDatabaseHas('cs_google_contact_sync_items', [
            'cs_google_contact_account_id' => $account->id,
            'customer_phone' => '+628555555555',
            'assigned_name' => 'A5-10Des26',
            'google_resource_name' => 'people/c201',
            'status' => 'saved',
            'trigger_source' => 'manual',
        ]);

        // 4. Running sync immediately a second time deduplicates via recent local propagation buffer (noop!)
        $this->actingAs($owner)
            ->postJson(route('cs-activity.wa.google-contacts.sync'), [
                'team_id' => $team->id,
                'cs_user_id' => $cs->id,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-11',
            ])
            ->assertOk()
            ->assertJsonPath('saved_count', 0)
            ->assertJsonPath('sync_status', 'noop');

        // 5. Fallback .vcf download using uploaded .txt file
        $txtUpload = UploadedFile::fake()->createWithContent('chat-baru.txt', implode("\n", [
            '# CS_PHONE: 628216701284',
            '=== CHAT #1 ===',
            'CHAT_DATE: 2026-12-12',
            'CUSTOMER_PHONE: 628777777777',
            'CONTACT_NAME: Prospek VCF',
            '[11:00] Customer: PROMO [TEST-VCF]',
        ]));

        $vcfRes = $this->actingAs($owner)
            ->post(route('cs-activity.wa.google-contacts.download-vcf'), [
                'team_id' => $team->id,
                'cs_user_id' => $cs->id,
                'txt_file' => $txtUpload,
            ]);
        $vcfRes->assertOk();
        $this->assertStringContainsString('text/vcard', (string) $vcfRes->headers->get('Content-Type'));
        $this->assertStringContainsString('FN:A1-12Des26', $vcfRes->getContent());
        $this->assertStringContainsString('TEL;TYPE=CELL:+628777777777', $vcfRes->getContent());

        // 6. Disconnect account cleanly
        $this->actingAs($owner)
            ->postJson(route('cs-activity.wa.google-contacts.disconnect'), [
                'team_id' => $team->id,
                'cs_user_id' => $cs->id,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseMissing('cs_google_contact_accounts', ['id' => $account->id]);
    }

    public function test_artisan_command_auto_syncs_due_accounts_and_skips_disabled_accounts(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        config()->set('services.google.client_id', 'test-client');
        config()->set('services.google.client_secret', 'test-secret');
        config()->set('services.whatsapp_bridge.enabled', true);
        config()->set('services.whatsapp_bridge.url', 'http://127.0.0.1:3100');

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csActive = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csDisabled = User::where('email', 'cs-via@gmail.com')->firstOrFail();

        CsWhatsappSession::create([
            'team_id' => $team->id,
            'cs_user_id' => $csActive->id,
            'session_key' => "cs-{$csActive->id}",
            'cs_phone' => '628216701284',
            'status' => 'connected',
        ]);

        CsWhatsappSession::create([
            'team_id' => $team->id,
            'cs_user_id' => $csDisabled->id,
            'session_key' => "cs-{$csDisabled->id}",
            'cs_phone' => '628216701285',
            'status' => 'connected',
        ]);

        $activeAccount = CsGoogleContactAccount::create([
            'team_id' => $team->id,
            'cs_user_id' => $csActive->id,
            'google_email' => 'active.cs@gmail.com',
            'access_token' => 'valid-token-1',
            'refresh_token' => 'refresh-1',
            'token_expires_at' => now()->addHour(),
            'auto_sync_enabled' => true,
            'auto_sync_interval_minutes' => 15,
            'only_promo_leads' => true,
            'reset_per_day' => true,
            'name_prefix' => 'A',
        ]);

        CsGoogleContactAccount::create([
            'team_id' => $team->id,
            'cs_user_id' => $csDisabled->id,
            'google_email' => 'disabled.cs@gmail.com',
            'access_token' => 'valid-token-2',
            'refresh_token' => 'refresh-2',
            'token_expires_at' => now()->addHour(),
            'auto_sync_enabled' => false,
            'auto_sync_interval_minutes' => 15,
        ]);

        Http::fake([
            '127.0.0.1:3100/sessions/*/status*' => Http::response([
                'ok' => true,
                'status' => 'connected',
            ], 200),
            '127.0.0.1:3100/sessions/*/export-txt*' => Http::response([
                'ok' => true,
                'chat_count' => 1,
                'message_count' => 1,
                'cs_phone' => '628216701284',
                'txt_content' => implode("\n", [
                    '# CS_PHONE: 628216701284',
                    '=== CHAT #1 ===',
                    'CHAT_DATE: 2026-12-15',
                    'CUSTOMER_PHONE: 628888888888',
                    'CONTACT_NAME: Lead Otomatis',
                    '[10:15] Customer: PROMO [AUTO-1]',
                ]),
            ], 200),
            'people.googleapis.com/v1/people/me/connections*' => Http::response([
                'connections' => [],
            ], 200),
            'people.googleapis.com/v1/people:batchCreateContacts' => Http::response([
                'createdPeople' => [
                    [
                        'status' => [],
                        'person' => ['resourceName' => 'people/c999'],
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('wa:sync-google-contacts')
            ->assertExitCode(0);

        $activeAccount->refresh();
        $this->assertSame(1, $activeAccount->total_saved_contacts);
        $this->assertSame('success', $activeAccount->last_sync_status);

        $this->assertDatabaseHas('cs_google_contact_sync_items', [
            'cs_google_contact_account_id' => $activeAccount->id,
            'customer_phone' => '+628888888888',
            'assigned_name' => 'A1-15Des26',
            'trigger_source' => 'auto_schedule',
            'status' => 'saved',
        ]);

        $this->assertSame(0, CsGoogleContactSyncItem::where('cs_user_id', $csDisabled->id)->count());
    }

    public function test_cs_cannot_manage_another_cs_google_contacts_account(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csVia = User::where('email', 'cs-via@gmail.com')->firstOrFail();

        $this->actingAs($csViona)
            ->postJson(route('cs-activity.wa.google-contacts.preview'), [
                'team_id' => $team->id,
                'cs_user_id' => $csVia->id,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-10',
            ])
            ->assertForbidden();

        $this->actingAs($csViona)
            ->postJson(route('cs-activity.wa.google-contacts.disconnect'), [
                'team_id' => $team->id,
                'cs_user_id' => $csVia->id,
            ])
            ->assertForbidden();
    }

    public function test_international_phone_numbers_sg_my_tl_and_others_are_supported_and_deduplicated(): void
    {
        $parser = app(WaUnsavedContactParserService::class);

        $rawTxt = implode("\n", [
            '# CS_PHONE: 628216701284',
            '=== CHAT #1 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 6581234567',
            'CONTACT_NAME: Wei Ming SG',
            '[08:10] Customer: PROMO [SG-01] mau pesan kirim ke Singapura',
            '',
            '=== CHAT #2 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 60123456789',
            'CONTACT_NAME: Ahmad MY',
            '[08:20] Customer: Halo kak info harga dan promonya',
            '',
            '=== CHAT #3 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 67077123456',
            'CONTACT_NAME: Jose Dili',
            '[08:30] Customer: PROMO [TL-01] ada pengiriman ke Timor Leste?',
            '',
            '=== CHAT #4 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 886912345678',
            'CONTACT_NAME: TKI Taiwan',
            '[08:40] Customer: PROMO [TW-01] mau order untuk keluarga',
            '',
            '=== CHAT #5 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 6737123456',
            'CONTACT_NAME: Brunei Saved',
            '[08:50] Customer: PROMO [BN-01] sudah pernah disave di Google',
            '',
            '=== CHAT #6 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 966501234567',
            'CONTACT_NAME: Ignored Saudi',
            '[09:00] Customer: PROMO [SA-01] masuk daftar ignore',
        ]);

        $result = $parser->parseRawChatText($rawTxt, [
            'only_promo_leads' => true,
            'reset_per_day' => true,
            'name_prefix' => 'A',
            // Brunei already saved in Google Contacts with spaces & '+'
            'existing_phones' => ['+673 712 3456'],
            // Saudi explicitly ignored with 00 international prefix
            'ignore_phones' => ['00966 50 123 4567'],
        ]);

        $this->assertSame(6, $result['total_blocks']);
        $this->assertSame(5, $result['unique_phones']); // 6 minus ignored Saudi
        $this->assertSame(1, $result['skipped_saved']); // Brunei already in Google Contacts
        $this->assertSame(0, $result['skipped_non_promo']);
        $this->assertSame(4, $result['unsaved_count']);

        $this->assertSame('+6581234567', $result['items'][0]['phone']);
        $this->assertSame('SG', $result['items'][0]['country_code']);
        $this->assertSame('A1-15Des26', $result['items'][0]['assigned_name']);

        $this->assertSame('+60123456789', $result['items'][1]['phone']);
        $this->assertSame('MY', $result['items'][1]['country_code']);
        $this->assertSame('A2-15Des26', $result['items'][1]['assigned_name']);

        $this->assertSame('+67077123456', $result['items'][2]['phone']);
        $this->assertSame('TL', $result['items'][2]['country_code']);
        $this->assertSame('A3-15Des26', $result['items'][2]['assigned_name']);

        $this->assertSame('+886912345678', $result['items'][3]['phone']);
        $this->assertSame('TW', $result['items'][3]['country_code']);
        $this->assertSame('A4-15Des26', $result['items'][3]['assigned_name']);

        // Also check VCF preserves exact E.164 '+' international prefixes
        $vcf = $parser->buildVcfContent($result['items']);
        $this->assertStringContainsString('TEL;TYPE=CELL:+6581234567', $vcf);
        $this->assertStringContainsString('TEL;TYPE=CELL:+60123456789', $vcf);
        $this->assertStringContainsString('TEL;TYPE=CELL:+67077123456', $vcf);
        $this->assertStringContainsString('TEL;TYPE=CELL:+886912345678', $vcf);
    }

    public function test_lead_filter_detects_4_to_12_digit_ids_even_without_promo_and_ignores_non_ids(): void
    {
        $parser = app(WaUnsavedContactParserService::class);

        $rawTxt = implode("\n", [
            '# CS_PHONE: 628216701284',
            '=== CHAT #1 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 628111100001',
            'CONTACT_NAME: ID Zero Bracket',
            'MESSAGES (TEXT ONLY):',
            '[08:01] Customer: ID [0000] Halo kak mau tanya',
            '',
            '=== CHAT #2 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 628111100002',
            'CONTACT_NAME: Promo Deleted',
            'MESSAGES (TEXT ONLY):',
            '[08:02] Customer: [8900] Halo kak berapa harganya?',
            '',
            '=== CHAT #3 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 628111100003',
            'CONTACT_NAME: Twelve Digit ID',
            'MESSAGES (TEXT ONLY):',
            '[08:03] Customer: 123456789012 halo kak mau order',
            '',
            '=== CHAT #4 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 628111100004',
            'CONTACT_NAME: Bare Four Digit',
            'MESSAGES (TEXT ONLY):',
            '[08:04] Customer: 4567 mau tanya dong',
            '',
            '=== CHAT #5 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 628111100005',
            'CONTACT_NAME: Price Bank Year Only',
            'MESSAGES (TEXT ONLY):',
            '[08:05] Customer: Transfer Rp 150.000 ke BCA 1234567890 jam 09:15 tahun 2026 ya kak',
            '',
            '=== CHAT #6 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 628111100006',
            'CONTACT_NAME: Phone Only',
            'MESSAGES (TEXT ONLY):',
            '[08:06] Customer: Kirim ke nomor 081234567890 ya kak',
            '',
            '=== CHAT #7 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 628111100007',
            'CONTACT_NAME: Out Of Bounds Digits',
            'MESSAGES (TEXT ONLY):',
            '[08:07] Customer: kode 123 atau 1234567890123 tidak valid',
        ]);

        $result = $parser->parseRawChatText($rawTxt, [
            'only_promo_leads' => true,
            'reset_per_day' => true,
            'name_prefix' => 'A',
        ]);

        $this->assertSame(7, $result['total_blocks']);
        $this->assertSame(4, $result['unsaved_count']);
        $this->assertSame(3, $result['skipped_non_promo']);

        $this->assertSame('+628111100001', $result['items'][0]['phone']);
        $this->assertSame('0000', $result['items'][0]['detected_lead_id']);

        $this->assertSame('+628111100002', $result['items'][1]['phone']);
        $this->assertSame('8900', $result['items'][1]['detected_lead_id']);

        $this->assertSame('+628111100003', $result['items'][2]['phone']);
        $this->assertSame('123456789012', $result['items'][2]['detected_lead_id']);

        $this->assertSame('+628111100004', $result['items'][3]['phone']);
        $this->assertSame('4567', $result['items'][3]['detected_lead_id']);
    }

    public function test_flexible_contact_name_templates_like_k1_slash_date_and_counter_continuation(): void
    {
        $parser = app(WaUnsavedContactParserService::class);

        $rawTxt = implode("\n", [
            '# CS_PHONE: 628216701284',
            '=== CHAT #1 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 628120000001',
            'CONTACT_NAME: K2-15/12/26',
            'MESSAGES (TEXT ONLY):',
            '[08:00] Customer: ID [1111] sudah disave format slash',
            '',
            '=== CHAT #2 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 628120000002',
            'CONTACT_NAME: A3-15Des26',
            'MESSAGES (TEXT ONLY):',
            '[08:10] Customer: ID [2222] sudah disave format lama',
            '',
            '=== CHAT #3 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 628120000003',
            'CONTACT_NAME: Budi',
            'MESSAGES (TEXT ONLY):',
            '[08:20] Customer: [8900] halo kak mau tanya harga',
            '',
            '=== CHAT #4 ===',
            'CHAT_DATE: 2026-12-15',
            'CUSTOMER_PHONE: 628120000004',
            'CONTACT_NAME: Rina',
            'MESSAGES (TEXT ONLY):',
            '[08:30] Customer: info harga dan promonya kak',
            '',
            '=== CHAT #5 ===',
            'CHAT_DATE: 2026-12-16',
            'CUSTOMER_PHONE: 628120000005',
            'CONTACT_NAME: Dedi',
            'MESSAGES (TEXT ONLY):',
            '[09:00] Customer: ID [4567] mau order',
        ]);

        // 1. Format K1-15/12/26 with existing Google Contacts already up to K4-15/12/26
        $slashResult = $parser->parseRawChatText($rawTxt, [
            'only_promo_leads' => true,
            'reset_per_day' => true,
            'name_prefix' => 'K',
            'name_template' => '{PREFIX}{NO}-{DD}/{MM}/{YY}',
            'existing_contact_names' => ['K4-15/12/26', 'K9-14/12/26'],
        ]);

        $this->assertSame(2, $slashResult['skipped_saved']); // K2-15/12/26 + legacy A3-15Des26
        $this->assertSame(3, $slashResult['unsaved_count']);
        $this->assertSame('K5-15/12/26', $slashResult['items'][0]['assigned_name']);
        $this->assertSame('K6-15/12/26', $slashResult['items'][1]['assigned_name']);
        $this->assertSame('K1-16/12/26', $slashResult['items'][2]['assigned_name']);

        // 2. Padded, date-first, and optional [ID] custom templates
        $this->assertSame(
            'K01-15/12/26',
            $parser->formatContactName('{PREFIX}{NO2}-{DD}/{MM}/{YY}', 'K', 1, '2026-12-15')
        );
        $this->assertSame(
            '15/12/26-K1',
            $parser->formatContactName('{DD}/{MM}/{YY}-{PREFIX}{NO}', 'K', 1, '2026-12-15')
        );
        $this->assertSame(
            'K1-15/12/26 [8900]',
            $parser->formatContactName('{PREFIX}{NO}-{DD}/{MM}/{YY} [{ID}]', 'K', 1, '2026-12-15', '8900')
        );
        $this->assertSame(
            'K2-15/12/26',
            $parser->formatContactName('{PREFIX}{NO}-{DD}/{MM}/{YY} [{ID}]', 'K', 2, '2026-12-15', null)
        );
        $this->assertSame(
            'A1-12Des26',
            $parser->formatContactName('{PREFIX}{NO}-{D}{MMM}{YY}', 'A', 1, '2026-12-12')
        );

        // 3. End-to-end settings save, validation, and Google Contacts sync with custom template
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);
        config()->set('services.google.client_id', 'test-client');
        config()->set('services.google.client_secret', 'test-secret');
        config()->set('services.whatsapp_bridge.enabled', true);
        config()->set('services.whatsapp_bridge.url', 'http://127.0.0.1:3100');

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $cs = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        CsWhatsappSession::create([
            'team_id' => $team->id,
            'cs_user_id' => $cs->id,
            'session_key' => "cs-{$cs->id}",
            'cs_phone' => '628216701284',
            'status' => 'connected',
        ]);

        $account = CsGoogleContactAccount::create([
            'team_id' => $team->id,
            'cs_user_id' => $cs->id,
            'connected_by_user_id' => $owner->id,
            'google_email' => 'cs.flex@gmail.com',
            'access_token' => 'valid-access-token',
            'refresh_token' => 'valid-refresh-token',
            'token_expires_at' => now()->addHour(),
        ]);

        // Reject template missing counter token
        $this->actingAs($owner)
            ->patchJson(route('cs-activity.wa.google-contacts.settings'), [
                'team_id' => $team->id,
                'cs_user_id' => $cs->id,
                'auto_sync_enabled' => true,
                'auto_sync_interval_minutes' => 15,
                'only_promo_leads' => true,
                'reset_per_day' => true,
                'name_prefix' => 'K',
                'name_template' => 'K-{DD}/{MM}/{YY}',
                'start_counter' => 1,
            ])
            ->assertStatus(422);

        // Save valid custom slash template
        $this->actingAs($owner)
            ->patchJson(route('cs-activity.wa.google-contacts.settings'), [
                'team_id' => $team->id,
                'cs_user_id' => $cs->id,
                'auto_sync_enabled' => true,
                'auto_sync_interval_minutes' => 15,
                'only_promo_leads' => true,
                'reset_per_day' => true,
                'name_prefix' => 'K',
                'name_template' => '{prefix}{no}-{dd}/{mm}/{yy}',
                'start_counter' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('account.name_prefix', 'K')
            ->assertJsonPath('account.name_template', '{PREFIX}{NO}-{DD}/{MM}/{YY}');

        Http::fake([
            '127.0.0.1:3100/sessions/*/export-txt*' => Http::response([
                'ok' => true,
                'chat_count' => 5,
                'message_count' => 5,
                'cs_phone' => '628216701284',
                'txt_content' => $rawTxt,
            ], 200),
            'people.googleapis.com/v1/people/me/connections*' => Http::response([
                'connections' => [
                    [
                        'resourceName' => 'people/c1',
                        'names' => [['displayName' => 'K4-15/12/26']],
                        'phoneNumbers' => [['value' => '+628199999999']],
                    ],
                ],
            ], 200),
            'people.googleapis.com/v1/people:batchCreateContacts' => Http::response([
                'createdPeople' => [
                    ['status' => [], 'person' => ['resourceName' => 'people/c10']],
                    ['status' => [], 'person' => ['resourceName' => 'people/c11']],
                    ['status' => [], 'person' => ['resourceName' => 'people/c12']],
                ],
            ], 200),
        ]);

        $this->actingAs($owner)
            ->postJson(route('cs-activity.wa.google-contacts.sync'), [
                'team_id' => $team->id,
                'cs_user_id' => $cs->id,
                'start_date' => '2026-12-15',
                'end_date' => '2026-12-16',
            ])
            ->assertOk()
            ->assertJsonPath('saved_count', 3)
            ->assertJsonPath('settings.name_template', '{PREFIX}{NO}-{DD}/{MM}/{YY}')
            ->assertJsonPath('items.0.assigned_name', 'K5-15/12/26')
            ->assertJsonPath('items.1.assigned_name', 'K6-15/12/26')
            ->assertJsonPath('items.2.assigned_name', 'K1-16/12/26');

        $this->assertDatabaseHas('cs_google_contact_sync_items', [
            'cs_google_contact_account_id' => $account->id,
            'customer_phone' => '+628120000003',
            'assigned_name' => 'K5-15/12/26',
            'status' => 'saved',
        ]);
    }

    public function test_save_contact_rules_persist_before_connect_during_sync_and_after_disconnect(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        config()->set('services.google.client_id', 'test-client');
        config()->set('services.google.client_secret', 'test-secret');
        config()->set('services.whatsapp_bridge.enabled', true);
        config()->set('services.whatsapp_bridge.url', 'http://127.0.0.1:3100');

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $owner = User::where('global_role', 'owner')->firstOrFail();
        $csA = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csB = User::where('email', 'cs-ilham@gmail.com')->firstOrFail();

        // 1. Save rules BEFORE Google Contacts is connected for CS A
        $this->actingAs($owner)
            ->patchJson(route('cs-activity.wa.google-contacts.settings'), [
                'team_id' => $team->id,
                'cs_user_id' => $csA->id,
                'auto_sync_enabled' => false,
                'auto_sync_interval_minutes' => 2880,
                'only_promo_leads' => false,
                'reset_per_day' => true,
                'name_prefix' => 'K',
                'name_template' => '{PREFIX}{NO}-{DD}/{MM}/{YY}',
                'start_counter' => 5,
                'ignore_phones' => '085274325008',
            ])
            ->assertOk()
            ->assertJsonPath('preference.name_prefix', 'K')
            ->assertJsonPath('preference.name_template', '{PREFIX}{NO}-{DD}/{MM}/{YY}')
            ->assertJsonPath('preference.only_promo_leads', false)
            ->assertJsonPath('preference.auto_sync_interval_minutes', 2880)
            ->assertJsonPath('account', null);

        $this->assertDatabaseHas('cs_contact_save_preferences', [
            'cs_user_id' => $csA->id,
            'name_prefix' => 'K',
            'name_template' => '{PREFIX}{NO}-{DD}/{MM}/{YY}',
            'only_promo_leads' => false,
            'auto_sync_interval_minutes' => 2880,
        ]);

        // CS B remains isolated with no custom preference
        $this->assertDatabaseMissing('cs_contact_save_preferences', ['cs_user_id' => $csB->id]);

        // 2. Connect Google account and change rules directly during sync (without calling PATCH /settings)
        $account = CsGoogleContactAccount::create([
            'team_id' => $team->id,
            'cs_user_id' => $csA->id,
            'connected_by_user_id' => $owner->id,
            'google_email' => 'viona-persist@gmail.com',
            'access_token' => 'valid-token',
            'refresh_token' => 'valid-refresh',
            'token_expires_at' => now()->addHour(),
            'only_promo_leads' => true,
            'reset_per_day' => true,
            'name_prefix' => 'A',
            'name_template' => '{PREFIX}{NO}-{D}{MMM}{YY}',
            'start_counter' => 1,
        ]);

        $rawTxt = implode("\n", [
            '# CS_PHONE: 628216701284',
            '=== CHAT #1 ===',
            'CHAT_DATE: 2026-12-20',
            'CUSTOMER_PHONE: 628123450001',
            'CONTACT_NAME: Calon Buyer',
            '[09:00] Customer: Halo kak 8899',
        ]);

        Http::fake([
            '127.0.0.1:3100/sessions/*/export-txt*' => Http::response([
                'ok' => true,
                'chat_count' => 1,
                'message_count' => 1,
                'cs_phone' => '628216701284',
                'txt_content' => $rawTxt,
            ], 200),
            'people.googleapis.com/v1/people/me/connections*' => Http::response(['connections' => []], 200),
            'people.googleapis.com/v1/people:batchCreateContacts' => Http::response([
                'createdPeople' => [
                    ['status' => [], 'person' => ['resourceName' => 'people/p900']],
                ],
            ], 200),
            'oauth2.googleapis.com/revoke' => Http::response([], 200),
        ]);

        $this->actingAs($owner)
            ->postJson(route('cs-activity.wa.google-contacts.sync'), [
                'team_id' => $team->id,
                'cs_user_id' => $csA->id,
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-20',
                'only_promo_leads' => true,
                'reset_per_day' => true,
                'name_prefix' => 'Z',
                'name_template' => '{PREFIX}{NO2}-{DD}-{MM}-{YY}',
                'start_counter' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('saved_count', 1)
            ->assertJsonPath('items.0.assigned_name', 'Z01-20-12-26')
            ->assertJsonPath('account.name_prefix', 'Z')
            ->assertJsonPath('account.name_template', '{PREFIX}{NO2}-{DD}-{MM}-{YY}')
            ->assertJsonPath('preference.name_prefix', 'Z')
            ->assertJsonPath('preference.name_template', '{PREFIX}{NO2}-{DD}-{MM}-{YY}');

        // Confirm DB persisted new rules permanently (no reset to A1-20Des26)
        $account->refresh();
        $this->assertSame('Z', $account->name_prefix);
        $this->assertSame('{PREFIX}{NO2}-{DD}-{MM}-{YY}', $account->name_template);

        $pref = CsContactSavePreference::where('cs_user_id', $csA->id)->firstOrFail();
        $this->assertSame('Z', $pref->name_prefix);
        $this->assertSame('{PREFIX}{NO2}-{DD}-{MM}-{YY}', $pref->name_template);

        // 3. Disconnect Google account -> preference survives intact!
        $this->actingAs($owner)
            ->postJson(route('cs-activity.wa.google-contacts.disconnect'), [
                'team_id' => $team->id,
                'cs_user_id' => $csA->id,
            ])
            ->assertOk()
            ->assertJsonPath('preference.name_prefix', 'Z')
            ->assertJsonPath('preference.name_template', '{PREFIX}{NO2}-{DD}-{MM}-{YY}');

        $this->assertDatabaseMissing('cs_google_contact_accounts', ['id' => $account->id]);
        $this->assertDatabaseHas('cs_contact_save_preferences', [
            'cs_user_id' => $csA->id,
            'name_prefix' => 'Z',
            'name_template' => '{PREFIX}{NO2}-{DD}-{MM}-{YY}',
        ]);
    }
}

