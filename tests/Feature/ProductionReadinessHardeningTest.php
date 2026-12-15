<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\CsWaChatExport;
use App\Models\Team;
use App\Models\User;
use App\Services\Concerns\InteractsWithNineRouter;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class ProductionReadinessHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_trusted_proxy_headers_resolve_real_client_ip_and_https_scheme(): void
    {
        config(['trustedproxy.proxies' => '127.0.0.1,::1']);

        $trustedResponse = $this->withServerVariables([
            'REMOTE_ADDR' => '127.0.0.1',
        ])->withHeaders([
            'X-Forwarded-For' => '203.0.113.55',
            'X-Forwarded-Proto' => 'https',
        ])->get('http://omsetin.my.id/login');

        $trustedResponse->assertOk();
        $this->assertSame('203.0.113.55', request()->ip());
        $this->assertTrue(request()->isSecure());

        // Untrusted remote proxy cannot spoof IP or scheme
        $untrustedResponse = $this->withServerVariables([
            'REMOTE_ADDR' => '198.51.100.10',
        ])->withHeaders([
            'X-Forwarded-For' => '203.0.113.99',
            'X-Forwarded-Proto' => 'https',
        ])->get('http://omsetin.my.id/login');

        $untrustedResponse->assertOk();
        $this->assertSame('198.51.100.10', request()->ip());
        $this->assertFalse(request()->isSecure());
    }

    public function test_public_registration_can_be_disabled_via_config_without_blocking_existing_users(): void
    {
        config([
            'auth.allow_public_registration' => false,
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
        ]);

        // Login page informs frontend to hide register tab
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('canRegister', false)
            );

        // Visiting /register redirects cleanly back to /login
        $this->get('/register')->assertRedirect(route('login'));

        // Direct POST /register is rejected with 403
        $this->post('/register', [
            'name' => 'Outsider',
            'email' => 'outsider@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'outsider@example.com']);

        // Google redirect in register mode bounces to login
        $this->get('/auth/google/redirect?mode=register')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('oauth');

        // Google OAuth callback with unknown email cannot self-register
        Socialite::fake('google', (new SocialiteUser())->map([
            'id' => 'google-unknown-1',
            'name' => 'Unknown Google User',
            'email' => 'stranger@example.com',
        ]));

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('oauth');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'stranger@example.com']);

        // Existing active user CAN still sign in via Google OAuth
        $existing = User::factory()->create([
            'email' => 'internal@example.com',
            'google_id' => 'google-internal-1',
            'is_active' => true,
        ]);

        Socialite::fake('google', (new SocialiteUser())->map([
            'id' => 'google-internal-1',
            'name' => 'Internal User',
            'email' => 'internal@example.com',
        ]));

        $this->get('/auth/google/callback')
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($existing);
    }

    public function test_unassigned_user_is_blocked_from_products_and_ai_import_endpoints(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $unassigned = User::factory()->create([
            'global_role' => 'member',
            'is_active' => true,
        ]);

        $this->actingAs($unassigned)->get('/products')->assertForbidden();
        $this->actingAs($unassigned)->get('/orders/ai-import')->assertForbidden();
        $this->actingAs($unassigned)->postJson('/orders/ai-import/models')->assertForbidden();
        $this->actingAs($unassigned)->postJson('/orders/ai-import/parse', [
            'raw_text' => 'Nama: Test Pesanan 1 Box DVN',
            'mode' => 'local',
        ])->assertForbidden();
    }

    public function test_ssrf_guard_blocks_internal_or_metadata_ai_urls_and_non_manager_override(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        AiSetting::create([
            'provider' => '9router',
            'base_url' => 'https://herbalcarebytasya.my.id/v1',
            'api_key' => 'sk-saved-secret-key',
            'default_model' => 'ag/gemini-2.5-flash',
        ]);

        config(['services.nine_router.allow_private_urls' => false]);

        $blockedUrls = [
            'http://127.0.0.1:8080/v1',
            'http://localhost:3000/v1',
            'http://169.254.169.254/latest/meta-data',
            'http://metadata.google.internal/computeMetadata/v1',
            'http://10.0.0.5/v1',
            'http://192.168.1.10/v1',
            'http://2130706433/v1',
            'ftp://herbalcarebytasya.my.id/v1',
        ];

        foreach ($blockedUrls as $badUrl) {
            $this->actingAs($owner)
                ->postJson('/orders/ai-import/settings', [
                    'base_url' => $badUrl,
                    'default_model' => 'ag/gemini-2.5-flash',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['base_url']);

            $this->actingAs($owner)
                ->postJson('/orders/ai-import/models', [
                    'base_url' => $badUrl,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['base_url']);
        }

        // Metadata hosts stay blocked even when private/local URLs are explicitly allowed
        config(['services.nine_router.allow_private_urls' => true]);
        $this->actingAs($owner)
            ->postJson('/orders/ai-import/settings', [
                'base_url' => 'http://169.254.169.254/latest/meta-data',
                'default_model' => 'ag/gemini-2.5-flash',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['base_url']);

        // Localhost daemon URL succeeds only when NINEROUTER_ALLOW_PRIVATE_URLS=true
        $this->actingAs($owner)
            ->postJson('/orders/ai-import/settings', [
                'base_url' => 'http://127.0.0.1:20128/v1',
                'default_model' => 'ag/gemini-2.5-flash',
            ])
            ->assertOk()
            ->assertJsonPath('aiConfig.base_url', 'http://127.0.0.1:20128/v1');

        // Reset saved URL to public and disable private URLs
        AiSetting::query()->update(['base_url' => 'https://herbalcarebytasya.my.id/v1']);
        config(['services.nine_router.allow_private_urls' => false]);

        // Non-manager CS passing custom external URL in /models or /parse cannot override saved server config
        Http::fake([
            'https://herbalcarebytasya.my.id/v1/models' => Http::response([
                'data' => [['id' => 'ag/gemini-2.5-flash', 'owned_by' => 'antigravity']],
            ], 200),
        ]);

        $this->actingAs($csViona)
            ->postJson('/orders/ai-import/models', [
                'base_url' => 'https://attacker.example.com/v1',
            ])
            ->assertOk()
            ->assertJsonPath('base_url', 'https://herbalcarebytasya.my.id/v1');

        Http::assertSent(fn ($req) => str_starts_with($req->url(), 'https://herbalcarebytasya.my.id/v1/models'));
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'attacker.example.com'));

        // Oversized raw_text payload is rejected safely before parsing
        $this->actingAs($owner)
            ->postJson('/orders/ai-import/parse', [
                'raw_text' => str_repeat('A', 250005),
                'mode' => 'local',
                'team_id' => $team->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['raw_text']);
    }

    public function test_ai_parse_endpoints_enforce_rate_limiting(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();

        RateLimiter::clear('ai-parse:user:' . $owner->id);

        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($owner)->postJson('/orders/ai-import/parse', [
                'raw_text' => "Nama: Rate Test {$i}\nNo HP: 081234567890\nPesanan: 1 Box DVN",
                'mode' => 'local',
                'team_id' => $team->id,
            ])->assertOk();
        }

        $this->actingAs($owner)->postJson('/orders/ai-import/parse', [
            'raw_text' => "Nama: Rate Limit Hit\nNo HP: 081234567890\nPesanan: 1 Box DVN",
            'mode' => 'local',
            'team_id' => $team->id,
        ])->assertStatus(429);
    }

    public function test_deactivated_user_is_immediately_logged_out_on_subsequent_requests(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();

        $this->actingAs($csViona)->get('/dashboard')->assertOk();

        // Admin deactivates account while user still holds an active session
        $csViona->update(['is_active' => false]);

        $this->actingAs($csViona->fresh())
            ->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($csViona->fresh())
            ->getJson("/cs-activity/wa/status?team_id={$team->id}&cs_user_id={$csViona->id}")
            ->assertForbidden();
    }

    public function test_only_owner_can_update_global_ai_settings_and_dns_ssrf_is_blocked(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $accounting = User::factory()->create([
            'global_role' => 'accounting',
            'is_active' => true,
        ]);
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();

        $this->assertTrue($owner->teamPermissionProfile($team->id)['can_manage_ai_settings']);
        $this->assertFalse($dealerAziz->teamPermissionProfile($team->id)['can_manage_ai_settings']);
        $this->assertFalse($accounting->teamPermissionProfile($team->id)['can_manage_ai_settings']);

        foreach ([$dealerAziz, $accounting] as $nonOwner) {
            $this->actingAs($nonOwner)
                ->postJson('/orders/ai-import/settings', [
                    'base_url' => 'https://attacker.example.com/v1',
                    'default_model' => 'ag/gemini-2.5-flash',
                ])
                ->assertForbidden();
        }

        // DNS rebinding / domain resolving to private or metadata IP must be blocked
        $loopbackErr = InteractsWithNineRouter::validateExternalBaseUrl(
            'https://rebind.example.com/v1',
            false,
            static fn (): array => ['127.0.0.1']
        );
        $this->assertNotNull($loopbackErr);

        $metadataErrEvenPrivate = InteractsWithNineRouter::validateExternalBaseUrl(
            'https://meta-rebind.example.com/v1',
            true,
            static fn (): array => ['169.254.169.254']
        );
        $this->assertNotNull($metadataErrEvenPrivate);

        $publicOk = InteractsWithNineRouter::validateExternalBaseUrl(
            'https://public-router.example.com/v1',
            false,
            static fn (): array => ['93.184.216.34']
        );
        $this->assertNull($publicOk);
    }

    public function test_security_headers_are_attached_to_responses(): void
    {
        $response = $this->get('/login');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');
    }

    public function test_wa_prune_exports_command_deletes_only_expired_txt_files(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        Storage::fake('local');

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $oldPath = "wa-exports/{$team->id}/628111/2026-01-01/old.txt";
        $recentPath = "wa-exports/{$team->id}/628111/2026-12-04/recent.txt";
        Storage::disk('local')->put($oldPath, 'old chat content');
        Storage::disk('local')->put($recentPath, 'recent chat content');

        $oldExport = CsWaChatExport::create([
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => now()->subDays(120)->toDateString(),
            'cs_phone' => '6281111111111',
            'source_type' => 'wa_bridge',
            'txt_storage_path' => $oldPath,
        ]);

        $recentExport = CsWaChatExport::create([
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'export_date' => now()->toDateString(),
            'cs_phone' => '6281111111111',
            'source_type' => 'wa_bridge',
            'txt_storage_path' => $recentPath,
        ]);

        $this->artisan('wa:prune-exports', ['--days' => 90])->assertExitCode(0);

        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($recentPath);
        $this->assertNull($oldExport->fresh()->txt_storage_path);
        $this->assertSame($recentPath, $recentExport->fresh()->txt_storage_path);
    }
}

