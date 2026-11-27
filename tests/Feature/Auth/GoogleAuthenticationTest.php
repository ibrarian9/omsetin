<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\FirebaseTokenVerifier;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class GoogleAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_and_register_pages_include_google_oauth_props(): void
    {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
        ]);

        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/Login')
                ->where('googleEnabled', true)
                ->where('canRegister', true)
            );

        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/Register')
                ->where('googleEnabled', true)
            );
    }

    public function test_google_redirect_handles_unconfigured_credentials_gracefully(): void
    {
        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        $response = $this->get('/auth/google/redirect?mode=register');

        $response->assertRedirect(route('register'));
        $response->assertSessionHasErrors('oauth');
        $this->assertGuest();
    }

    public function test_google_redirect_sends_user_to_google_when_configured(): void
    {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
        ]);

        Socialite::fake('google');

        $response = $this->get('/auth/google/redirect');

        $response->assertRedirect('https://socialite.fake/google/authorize');
    }

    public function test_google_callback_auto_registers_new_member_and_logs_in(): void
    {
        Event::fake([Registered::class]);

        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
        ]);

        Socialite::fake('google', (new SocialiteUser())->map([
            'id' => 'google-user-9988',
            'name' => 'Rina Kartika',
            'email' => 'rina@example.com',
            'avatar' => 'https://lh3.googleusercontent.com/avatar-rina.jpg',
        ]));

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();

        $user = User::where('email', 'rina@example.com')->first();
        $this->assertNotNull($user);
        $this->assertEquals('google-user-9988', $user->google_id);
        $this->assertEquals('https://lh3.googleusercontent.com/avatar-rina.jpg', $user->avatar);
        $this->assertEquals('member', $user->global_role);
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->password);

        Event::assertDispatched(Registered::class);
    }

    public function test_google_callback_links_existing_user_by_email(): void
    {
        $existing = User::factory()->create([
            'email' => 'budi@example.com',
            'google_id' => null,
            'email_verified_at' => null,
        ]);

        Socialite::fake('google', (new SocialiteUser())->map([
            'id' => 'google-user-4455',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'avatar' => 'https://lh3.googleusercontent.com/avatar-budi.jpg',
        ]));

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($existing);

        $existing->refresh();
        $this->assertEquals('google-user-4455', $existing->google_id);
        $this->assertNotNull($existing->email_verified_at);
    }

    public function test_google_callback_rejects_inactive_user_and_cancellation(): void
    {
        User::factory()->create([
            'email' => 'nonaktif@example.com',
            'google_id' => 'google-inactive-1',
            'is_active' => false,
        ]);

        Socialite::fake('google', (new SocialiteUser())->map([
            'id' => 'google-inactive-1',
            'name' => 'Nonaktif User',
            'email' => 'nonaktif@example.com',
        ]));

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('oauth');
        $this->assertGuest();

        $this->get('/auth/google/callback?error=access_denied')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('oauth');
        $this->assertGuest();
    }

    public function test_google_only_user_gets_clear_message_on_password_login_and_can_set_password(): void
    {
        $googleOnly = User::factory()->create([
            'email' => 'googleonly@example.com',
            'google_id' => 'google-only-123',
            'password' => null,
        ]);

        $loginRes = $this->post('/login', [
            'email' => 'googleonly@example.com',
            'password' => 'anything-123',
        ]);
        $loginRes->assertSessionHasErrors('email');
        $this->assertGuest();

        // User without local password can set a password cleanly from Profile
        $pwRes = $this->actingAs($googleOnly)->put('/password', [
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ]);
        $pwRes->assertSessionHasNoErrors();

        $googleOnly->refresh();
        $this->assertNotNull($googleOnly->password);
    }

    public function test_authenticated_user_can_link_and_unlink_google_account_safely(): void
    {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
        ]);

        $user = User::factory()->create([
            'email' => 'member@gmail.com',
            'google_id' => null,
        ]);

        $this->actingAs($user)
            ->get('/profile/google/connect')
            ->assertRedirect();

        Socialite::fake('google', (new SocialiteUser())->map([
            'id' => 'google-link-777',
            'name' => 'Member Linked',
            'email' => 'member@gmail.com',
            'avatar' => 'https://lh3.googleusercontent.com/avatar-linked.jpg',
        ]));

        $this->actingAs($user)
            ->get('/auth/google/callback')
            ->assertRedirect(route('profile.edit'));

        $user->refresh();
        $this->assertSame('google-link-777', $user->google_id);

        // User with password can safely unlink Google
        $this->actingAs($user)
            ->delete('/profile/google/disconnect')
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $this->assertNull($user->fresh()->google_id);

        // Google-only user without local password cannot unlink Google (prevents lockout)
        $googleOnly = User::factory()->create([
            'email' => 'lockout-guard@gmail.com',
            'google_id' => 'google-guard-999',
            'password' => null,
        ]);

        $this->actingAs($googleOnly)
            ->from('/profile')
            ->delete('/profile/google/disconnect')
            ->assertSessionHasErrors('oauth');

        $this->assertSame('google-guard-999', $googleOnly->fresh()->google_id);
    }

    public function test_google_callback_matches_mixed_case_seeded_dealer_email(): void
    {
        $this->seed(\Database\Seeders\UserAndTeamSeeder::class);
        $aziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();

        Socialite::fake('google', (new SocialiteUser())->map([
            'id' => 'google-aziz-001',
            'name' => 'Abdul Aziz',
            'email' => 'DE-Aziz@gmail.com',
            'avatar' => 'https://lh3.googleusercontent.com/aziz.jpg',
        ]));

        $this->get('/auth/google/callback')
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($aziz);
        $this->assertSame('google-aziz-001', $aziz->fresh()->google_id);
    }

    public function test_firebase_google_login_verifies_signed_jwt_links_seeded_user_and_logs_activity(): void
    {
        $this->seed(\Database\Seeders\UserAndTeamSeeder::class);
        config(['services.firebase.project_id' => 'moriarty-a1555']);
        Cache::forget('firebase_securetoken_x509_certs');

        [$privateKey, $certPem] = $this->generateTestRsaCertificate();
        Http::fake([
            FirebaseTokenVerifier::CERTS_URL => Http::response(['kid-test-1' => $certPem], 200),
        ]);

        $token = $this->signTestFirebaseJwt([
            'iss' => 'https://securetoken.google.com/moriarty-a1555',
            'aud' => 'moriarty-a1555',
            'auth_time' => time() - 5,
            'sub' => 'firebase-uid-ibra-01',
            'iat' => time() - 5,
            'exp' => time() + 3600,
            'email' => 'adv-ibra@gmail.com',
            'email_verified' => true,
            'name' => 'Ibra Google',
            'picture' => 'https://lh3.googleusercontent.com/ibra.jpg',
            'firebase' => [
                'identities' => [
                    'google.com' => ['108998877665544'],
                ],
            ],
        ], $privateKey, 'kid-test-1');

        $this->post('/auth/firebase/google', [
            'id_token' => $token,
            'mode' => 'login',
        ])->assertRedirect(route('dashboard', absolute: false));

        $ibra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($ibra);
        $this->assertSame('108998877665544', $ibra->fresh()->google_id);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $ibra->id,
            'category' => 'auth',
            'action' => 'google_login',
        ]);
    }

    public function test_firebase_google_connect_links_profile_and_rejects_expired_token(): void
    {
        config(['services.firebase.project_id' => 'moriarty-a1555']);
        Cache::forget('firebase_securetoken_x509_certs');

        [$privateKey, $certPem] = $this->generateTestRsaCertificate();
        Http::fake([
            FirebaseTokenVerifier::CERTS_URL => Http::response(['kid-test-2' => $certPem], 200),
        ]);

        $user = User::factory()->create([
            'email' => 'linked-firebase@gmail.com',
            'google_id' => null,
        ]);

        // Expired token is cleanly rejected
        $expiredToken = $this->signTestFirebaseJwt([
            'iss' => 'https://securetoken.google.com/moriarty-a1555',
            'aud' => 'moriarty-a1555',
            'auth_time' => time() - 4000,
            'sub' => 'fb-uid-expired',
            'iat' => time() - 4000,
            'exp' => time() - 60,
            'email' => 'linked-firebase@gmail.com',
            'email_verified' => true,
        ], $privateKey, 'kid-test-2');

        $this->actingAs($user)
            ->post('/profile/firebase/google/connect', ['id_token' => $expiredToken])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('oauth');
        $this->assertNull($user->fresh()->google_id);

        // Valid token connects Google cleanly
        $validToken = $this->signTestFirebaseJwt([
            'iss' => 'https://securetoken.google.com/moriarty-a1555',
            'aud' => 'moriarty-a1555',
            'auth_time' => time() - 10,
            'sub' => 'fb-uid-valid-99',
            'iat' => time() - 10,
            'exp' => time() + 3600,
            'email' => 'linked-firebase@gmail.com',
            'email_verified' => true,
            'picture' => 'https://lh3.googleusercontent.com/fb-linked.jpg',
            'firebase' => [
                'identities' => [
                    'google.com' => ['google-sub-777888'],
                ],
            ],
        ], $privateKey, 'kid-test-2');

        $this->actingAs($user)
            ->post('/profile/firebase/google/connect', ['id_token' => $validToken])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'google-connected');

        $this->assertSame('google-sub-777888', $user->fresh()->google_id);
    }

    /**
     * @return array{0: mixed, 1: string}
     */
    private function generateTestRsaCertificate(): array
    {
        $privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $csr = openssl_csr_new(['commonName' => 'firebase-test'], $privateKey);
        $x509 = openssl_csr_sign($csr, null, $privateKey, 1);
        openssl_x509_export($x509, $certPem);

        return [$privateKey, $certPem];
    }

    private function signTestFirebaseJwt(array $payload, mixed $privateKey, string $kid): string
    {
        $base64Url = static fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $headerSegment = $base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $kid]));
        $payloadSegment = $base64Url(json_encode($payload));
        $signingInput = "{$headerSegment}.{$payloadSegment}";
        openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        return "{$signingInput}." . $base64Url($signature);
    }
}

