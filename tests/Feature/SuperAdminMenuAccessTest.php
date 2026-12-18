<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use App\Services\MenuAccessService;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SuperAdminMenuAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_super_admin_owner_can_manage_menu_access_settings(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $accounting = User::where('email', 'accounting@gmail.com')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();
        $jdMela = User::where('email', 'adv-mela@gmail.com')->firstOrFail();
        $csIlham = User::where('email', 'cs-ilham@gmail.com')->firstOrFail();

        $this->actingAs($owner)
            ->get('/admin/menu-access')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/MenuAccess')
                ->has('menus', 16)
                ->has('roles', 6)
            );

        foreach ([$accounting, $dealerAziz, $financeAmel, $advIbra, $jdMela, $csIlham] as $nonOwner) {
            $this->actingAs($nonOwner)->get('/admin/menu-access')->assertForbidden();
            $this->actingAs($nonOwner)->patch('/admin/menu-access/roles/cs', [
                'allowed_menus' => ['dashboard'],
            ])->assertForbidden();
            $this->actingAs($nonOwner)->patch("/admin/menu-access/users/{$csIlham->id}", [
                'mode' => 'custom',
                'allowed_menus' => ['dashboard'],
            ])->assertForbidden();
        }
    }

    public function test_super_admin_can_restrict_menus_by_role_for_leader_adv_and_cs(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();

        // 1. Default: Leader (Abdul Aziz) & Adv (Ibra) CAN access performance/teams & ads
        $this->actingAs($dealerAziz)->get('/performance/teams')->assertOk();
        $this->actingAs($advIbra)->get('/ads/daily-analysis')->assertOk();

        // 2. Super Admin removes performance_teams & finance_cod from role 'leader' (Ketua Tim)
        $leaderMenus = array_values(array_diff(
            app(MenuAccessService::class)->allMenuKeys(),
            ['performance_teams', 'finance_cod']
        ));

        $this->actingAs($owner)
            ->patch('/admin/menu-access/roles/leader', ['allowed_menus' => $leaderMenus])
            ->assertRedirect();

        $this->actingAs($dealerAziz)->get('/performance/teams')->assertForbidden();
        $this->actingAs($dealerAziz)->get('/finance/cod-reconciliation')->assertForbidden();
        $this->actingAs($dealerAziz)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.effective_role_key', 'leader')
                ->where('auth.allowed_menus', fn ($menus) => !in_array('performance_teams', $menus->toArray(), true))
            );

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $owner->id,
            'category' => 'access_control',
            'action' => 'role_menu_permissions_updated',
        ]);

        // 3. Super Admin restricts 'advertiser' to ONLY orders_input & cs_activity (even blocking dashboard)
        $this->actingAs($owner)
            ->patch('/admin/menu-access/roles/advertiser', ['allowed_menus' => ['orders_input', 'cs_activity']])
            ->assertRedirect();

        $this->actingAs($advIbra)->get('/dashboard')->assertForbidden();
        $this->actingAs($advIbra)->get('/ads/daily-analysis')->assertForbidden();
        $this->actingAs($advIbra)->get('/cs-activity')->assertOk();

        // Already-authenticated user hitting guest /login redirects to first allowed route via redirectUsersTo
        $this->actingAs($advIbra)->get('/login')->assertRedirect('/orders/ai-import');

        // Logout then fresh login ALSO redirects to first allowed route instead of blocked /dashboard
        $this->post('/logout');
        $this->post('/login', [
            'email' => 'adv-ibra@gmail.com',
            'password' => 'password',
        ])->assertRedirect('/orders/ai-import');
    }

    public function test_super_admin_can_override_specific_user_menus_independently_of_role(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $advNabila = User::where('email', 'adv-nabila@gmail.com')->firstOrFail();
        $advRaden = User::where('email', 'adv-raden@gmail.com')->firstOrFail();
        $csIlham = User::where('email', 'cs-ilham@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        // 1. Lock ONLY Nabila (Adv) to ['orders_input', 'cs_activity']; Raden (Adv) stays unrestricted
        $this->actingAs($owner)
            ->patch("/admin/menu-access/users/{$advNabila->id}", [
                'mode' => 'custom',
                'allowed_menus' => ['orders_input', 'cs_activity'],
            ])
            ->assertRedirect();

        $this->actingAs($advNabila)->get('/ads/daily-analysis')->assertForbidden();
        $this->actingAs($advNabila)->get('/orders/ai-import')->assertOk();
        $this->actingAs($advRaden)->get('/ads/daily-analysis')->assertOk();

        // 2. Grant Ilham (CS) extra access to Katalog Produk ('products'); Viona (CS) stays blocked on /products
        $ilhamMenus = array_merge(app(MenuAccessService::class)->defaultMenusForRole('cs'), ['products']);
        $this->actingAs($owner)
            ->patch("/admin/menu-access/users/{$csIlham->id}", [
                'mode' => 'custom',
                'allowed_menus' => $ilhamMenus,
            ])
            ->assertRedirect();

        $this->actingAs($csIlham)->get('/products')->assertOk();
        $this->actingAs($csViona)->get('/products')->assertForbidden();

        // 3. Revert Nabila back to 'inherit' -> regains advertiser role permissions
        $this->actingAs($owner)
            ->patch("/admin/menu-access/users/{$advNabila->id}", [
                'mode' => 'inherit',
            ])
            ->assertRedirect();

        $this->actingAs($advNabila)->get('/ads/daily-analysis')->assertOk();

        // 4. Super Admin cannot restrict owner account
        $this->actingAs($owner)
            ->patch("/admin/menu-access/users/{$owner->id}", [
                'mode' => 'custom',
                'allowed_menus' => ['dashboard'],
            ])
            ->assertSessionHasErrors(['mode']);
    }

    public function test_ilham_wa_only_restriction_and_production_provisioning_command(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        // Test non-destructive provisioning command creates/updates owner & ilham with WA-only access
        $this->artisan('omsetin:provision-accounts', [
            '--owner-password' => 'test-owner-secret',
            '--ilham-password' => 'test-ilham-secret',
            '--ilham-wa-only' => '1',
        ])->assertExitCode(0);

        $owner = User::where('email', 'owner@gmail.com')->firstOrFail();
        $ilham = User::where('email', 'cs-ilham@gmail.com')->firstOrFail();
        $berryTeam = Team::where('code', 'TIM-BERRY')->firstOrFail();

        // Owner login works with updated password and accesses full menu catalog
        $this->post('/login', [
            'email' => 'owner@gmail.com',
            'password' => 'test-owner-secret',
        ])->assertRedirect('/dashboard');
        $this->post('/logout');

        // Ilham login redirects straight to WA Business & ID Chat AI (/wa-business)
        $this->post('/login', [
            'email' => 'cs-ilham@gmail.com',
            'password' => 'test-ilham-secret',
        ])->assertRedirect('/wa-business');
        $this->assertAuthenticatedAs($ilham);

        // /wa-business renders WA Business & ID Chat AI without leaking daily closing reports
        $this->actingAs($ilham)
            ->get('/wa-business')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cs/Activity')
                ->where('waFilters.tab', 'whatsapp')
                ->where('reports', [])
                ->where('auth.home_route', 'cs-activity.wa.workspace')
                ->where('auth.allowed_menus', ['cs_wa_ai'])
            );

        // Allowed WA AI analyze & export actions continue working
        $this->actingAs($ilham)
            ->postJson('/cs-activity/wa/analyze', [
                'team_id' => $berryTeam->id,
                'cs_user_id' => $ilham->id,
                'export_date' => '2026-12-02',
                'source_type' => 'txt_paste',
                'mode' => 'local',
                'cs_phone' => '6281200001111',
                'raw_text' => "=== CHAT #1 ===\nCUSTOMER_PHONE: 6281399990001\n[09:00] Customer: 8900 Halo admin",
            ])
            ->assertOk();

        $this->actingAs($ilham)
            ->get('/cs-activity/wa/leads/export?start_date=2026-12-01&end_date=2026-12-31&format=txt')
            ->assertOk();

        // Blocked input/report/dashboard/ads/profile routes return 403
        foreach ([
            '/dashboard',
            '/orders',
            '/orders/create',
            '/orders/ai-import',
            '/orders/batch-create',
            '/cs-activity',
            '/ads/daily-analysis',
            '/finance/cod-reconciliation',
            '/performance/teams',
            '/performance/members',
            '/analytics/products-regions',
            '/teams',
            '/products',
            '/activity-logs',
            '/tutorial',
            '/profile',
            '/admin/menu-access',
        ] as $blockedGetRoute) {
            $this->actingAs($ilham)->get($blockedGetRoute)->assertForbidden();
        }

        // Report Chat sync & direct input endpoints are also blocked
        $this->actingAs($ilham)->post('/cs-activity/reports', [
            'team_id' => $berryTeam->id,
            'report_date' => '2026-12-02',
            'cs_user_id' => $ilham->id,
            'incoming_chats' => 5,
        ])->assertForbidden();

        $this->actingAs($ilham)->post('/cs-activity/wa/sync-report', [
            'team_id' => $berryTeam->id,
            'cs_user_id' => $ilham->id,
            'report_date' => '2026-12-02',
            'count_mode' => 'matched_only',
        ])->assertForbidden();
    }

    public function test_cs_activity_without_wa_menu_blocks_wa_workspace_and_endpoints(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();

        $this->actingAs($owner)
            ->patch("/admin/menu-access/users/{$csViona->id}", [
                'mode' => 'custom',
                'allowed_menus' => ['cs_activity'],
            ])
            ->assertRedirect();

        $this->actingAs($csViona)->get('/cs-activity')->assertOk();
        $this->actingAs($csViona)->get('/wa-business')->assertForbidden();
        $this->actingAs($csViona)->getJson("/cs-activity/wa/status?team_id={$team->id}&cs_user_id={$csViona->id}")->assertForbidden();
        $this->actingAs($csViona)->post('/cs-activity/wa/sync-report', [
            'team_id' => $team->id,
            'cs_user_id' => $csViona->id,
            'report_date' => '2026-12-02',
            'count_mode' => 'matched_only',
        ])->assertForbidden();
    }

    public function test_restricted_user_ignores_disallowed_intended_dashboard_url_on_login(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $this->artisan('omsetin:provision-accounts', [
            '--owner-password' => 'test-owner-secret',
            '--ilham-password' => 'test-ilham-secret',
            '--ilham-wa-only' => '1',
        ])->assertExitCode(0);

        // 1. Visiting root as guest renders the public homepage without poisoning intended URL
        $this->get('/')->assertOk()->assertSee('Privacy Policy');

        // 2. Even when session carries an intended URL to blocked /dashboard or /admin/menu-access,
        // restricted user lands cleanly on /wa-business instead of hitting 403
        foreach (['/dashboard', '/orders', '/admin/menu-access'] as $blockedIntended) {
            $this->withSession(['url.intended' => url($blockedIntended)])
                ->post('/login', [
                    'email' => 'cs-ilham@gmail.com',
                    'password' => 'test-ilham-secret',
                ])
                ->assertRedirect('/wa-business');

            $this->post('/logout');
        }

        // 3. Permitted intended URL is preserved for Owner
        $this->withSession(['url.intended' => url('/orders')])
            ->post('/login', [
                'email' => 'owner@gmail.com',
                'password' => 'test-owner-secret',
            ])
            ->assertRedirect(url('/orders'));
    }

    public function test_ilham_account_seeder_persists_credentials_and_survives_user_seeder_rerun(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class, \Database\Seeders\IlhamAccountSeeder::class]);

        // Manually attach a custom CS member in TIM-AZIZ to verify re-seeding does not detach them
        $azizTeam = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $customMember = User::factory()->create(['global_role' => 'member', 'name' => 'Custom CS', 'email' => 'cs-custom@gmail.com']);
        $azizTeam->members()->attach($customMember->id, [
            'team_role' => 'cs',
            'is_cs' => true,
            'is_active' => true,
        ]);

        // Re-run UserAndTeamSeeder -> must preserve Ilham's & Owner's custom passwords, menu permissions, and custom member
        $this->seed([UserAndTeamSeeder::class]);

        $owner = User::where('email', 'owner@gmail.com')->firstOrFail();
        $ilham = User::where('email', 'cs-ilham@gmail.com')->firstOrFail();

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('baiklah09', $owner->password));
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('exel123', $ilham->password));
        $this->assertSame(['cs_wa_ai'], app(MenuAccessService::class)->allowedMenusForUser($ilham));
        $this->assertTrue($azizTeam->members()->where('users.id', $customMember->id)->exists());

        $this->post('/login', [
            'email' => 'cs-ilham@gmail.com',
            'password' => 'exel123',
        ])->assertRedirect('/wa-business');
    }
}

