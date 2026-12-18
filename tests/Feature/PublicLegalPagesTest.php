<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicLegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_access_public_homepage_with_app_purpose_and_legal_links(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertViewIs('public.home')
            ->assertSee('Omsetin')
            ->assertSee(route('legal.privacy'), false)
            ->assertSee(route('legal.terms'), false)
            ->assertSee('Google API Services User Data Policy')
            ->assertSee(route('login'), false);
    }

    public function test_guest_can_access_public_privacy_policy_as_full_server_rendered_html(): void
    {
        $this->get('/privacy-policy')
            ->assertOk()
            ->assertViewIs('public.privacy-policy')
            ->assertSee('Privacy Policy (Kebijakan Privasi)')
            ->assertSee('Google API Services User Data Policy')
            ->assertSee('Limited Use')
            ->assertSee('https://www.googleapis.com/auth/contacts')
            ->assertSee('English Privacy Policy Summary');
    }

    public function test_guest_can_access_public_terms_of_service_as_full_server_rendered_html(): void
    {
        $this->get('/terms-of-service')
            ->assertOk()
            ->assertViewIs('public.terms-of-service')
            ->assertSee('Terms of Service')
            ->assertSee('Google Contacts')
            ->assertSee('English Terms of Service Summary');
    }

    public function test_optional_google_site_verification_meta_tag_renders_when_configured(): void
    {
        config(['services.google.site_verification' => 'verify-token-demo-123']);

        $this->get('/')
            ->assertOk()
            ->assertSee('<meta name="google-site-verification" content="verify-token-demo-123">', false);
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

    public function test_authenticated_user_redirects_from_root_and_can_still_open_legal_pages(): void
    {
        $user = User::factory()->create(['global_role' => 'owner']);

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('dashboard'));

        $this->actingAs($user)
            ->get('/privacy-policy')
            ->assertOk()
            ->assertViewIs('public.privacy-policy')
            ->assertSee('Buka Aplikasi');

        $this->actingAs($user)
            ->get('/terms-of-service')
            ->assertOk()
            ->assertViewIs('public.terms-of-service')
            ->assertSee('Buka Aplikasi');
    }
}
