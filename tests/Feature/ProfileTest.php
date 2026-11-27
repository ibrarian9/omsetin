<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $this->seed(\Database\Seeders\UserAndTeamSeeder::class);
        $user = User::where('email', 'de-aziz@gmail.com')->firstOrFail();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Profile/Edit')
            ->where('hasPassword', true)
            ->has('memberships', 1)
            ->where('memberships.0.is_leader', true)
            ->where('memberships.0.role_label', 'Dealer')
            ->where('memberships.0.billing_tier', 'Entry Dealer')
        );
    }

    public function test_profile_information_can_be_updated_and_preserves_dealer_mixed_case_email(): void
    {
        $this->seed(\Database\Seeders\UserAndTeamSeeder::class);
        $aziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();

        $this->actingAs($aziz)
            ->patch('/profile', [
                'name' => 'Abdul Aziz Updated',
                'email' => 'de-aziz@gmail.com',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $aziz->refresh();
        $this->assertSame('Abdul Aziz Updated', $aziz->name);
        $this->assertSame('de-aziz@gmail.com', $aziz->email);
        $this->assertNotNull($aziz->email_verified_at);
    }

    public function test_profile_update_rejects_case_insensitive_duplicate_email(): void
    {
        $this->seed(\Database\Seeders\UserAndTeamSeeder::class);
        $nabila = User::where('email', 'adv-nabila@gmail.com')->firstOrFail();

        $this->actingAs($nabila)
            ->from('/profile')
            ->patch('/profile', [
                'name' => 'Nabila',
                'email' => 'DE-Aziz@gmail.com',
            ])
            ->assertSessionHasErrors('email')
            ->assertRedirect('/profile');
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertSoftDeleted($user);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_active_dealer_cannot_delete_account_while_leading_active_team(): void
    {
        $this->seed(\Database\Seeders\UserAndTeamSeeder::class);
        $dealer = User::where('email', 'de-aziz@gmail.com')->firstOrFail();

        $this->actingAs($dealer)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'password',
            ])
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($dealer->fresh());
    }

    public function test_google_only_user_deletes_account_by_confirming_email(): void
    {
        $googleOnly = User::factory()->create([
            'email' => 'google-delete@gmail.com',
            'google_id' => 'g-del-1',
            'password' => null,
        ]);

        $this->actingAs($googleOnly)
            ->from('/profile')
            ->delete('/profile', [
                'confirm_email' => 'wrong@gmail.com',
            ])
            ->assertSessionHasErrors('confirm_email');

        $this->assertNotNull($googleOnly->fresh());

        $this->actingAs($googleOnly)
            ->delete('/profile', [
                'confirm_email' => 'GOOGLE-DELETE@GMAIL.COM',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertSoftDeleted($googleOnly);
    }

    public function test_user_can_logout_other_browser_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();

        DB::table('sessions')->insert([
            'id' => 'other-device-session-xyz',
            'user_id' => $user->id,
            'ip_address' => '203.0.113.10',
            'user_agent' => 'Mozilla/5.0 Chrome/120.0',
            'payload' => 'dGVzdA==',
            'last_activity' => now()->subMinutes(5)->timestamp,
        ]);

        $this->actingAs($user)
            ->from('/profile')
            ->delete('/profile/other-browser-sessions', [
                'password' => 'wrong-password',
            ])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseHas('sessions', ['id' => 'other-device-session-xyz']);

        $this->actingAs($user)
            ->from('/profile')
            ->delete('/profile/other-browser-sessions', [
                'password' => 'password',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertDatabaseMissing('sessions', ['id' => 'other-device-session-xyz']);
    }
}
