<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicLegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_access_public_privacy_policy_without_login(): void
    {
        $this->get('/privacy-policy')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Legal/PrivacyPolicy')
                ->where('auth.user', null)
                ->has('appName')
                ->has('appUrl')
                ->has('appHost')
                ->has('contactEmail')
                ->has('effectiveDate')
            );
    }

    public function test_guest_can_access_public_terms_of_service_without_login(): void
    {
        $this->get('/terms-of-service')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Legal/TermsOfService')
                ->where('auth.user', null)
                ->has('appName')
                ->has('appUrl')
                ->has('appHost')
                ->has('contactEmail')
                ->has('effectiveDate')
            );
    }

    public function test_short_legal_aliases_redirect_permanently_to_canonical_urls(): void
    {
        $this->get('/privacy')
            ->assertStatus(301)
            ->assertRedirect('/privacy-policy');

        $this->get('/terms')
            ->assertStatus(301)
            ->assertRedirect('/terms-of-service');
    }

    public function test_authenticated_user_can_also_access_public_legal_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/privacy-policy')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Legal/PrivacyPolicy')
                ->where('auth.user.id', $user->id)
            );

        $this->actingAs($user)
            ->get('/terms-of-service')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Legal/TermsOfService')
                ->where('auth.user.id', $user->id)
            );
    }
}

