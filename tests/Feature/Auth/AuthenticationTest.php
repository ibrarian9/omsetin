<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_authenticate_with_mixed_case_email_such_as_de_aziz(): void
    {
        $this->seed(\Database\Seeders\UserAndTeamSeeder::class);

        $response = $this->post('/login', [
            'email' => 'DE-Aziz@gmail.com',
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $this->post('/logout');

        $responseLower = $this->post('/login', [
            'email' => 'de-aziz@gmail.com',
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $responseLower->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_inertia_logout_triggers_full_window_redirect_to_home(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withHeader('X-Inertia', 'true')
            ->post('/logout');

        $this->assertGuest();
        $response->assertStatus(409);
        $response->assertHeader('X-Inertia-Location', url('/'));

        // Direct Inertia visit to public Blade homepage also forces full window load instead of Inertia modal
        $guestHome = $this->withHeader('X-Inertia', 'true')->get('/');
        $guestHome->assertStatus(409);
        $guestHome->assertHeader('X-Inertia-Location', url('/'));
    }
}
