<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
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
}

