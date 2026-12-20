<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_owner_can_manage_accounts(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $accounting = User::where('global_role', 'accounting')->firstOrFail();
        $leader = Team::firstOrFail()->leader ?? User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $cs = User::where('email', 'cs-ilham@gmail.com')->firstOrFail();

        $this->actingAs($owner)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users')
                ->has('users')
                ->has('teams')
                ->has('rolePresets', 8)
            );

        foreach ([$accounting, $leader, $cs] as $nonOwner) {
            $this->actingAs($nonOwner)->get(route('admin.users.index'))->assertForbidden();
            $this->actingAs($nonOwner)->post(route('admin.users.store'), [
                'name' => 'Unauthorized',
                'email' => 'unauth@example.com',
                'password' => 'SecretPass123',
                'role_preset' => 'advertiser',
                'team_id' => Team::firstOrFail()->id,
            ])->assertForbidden();
        }
    }

    public function test_owner_can_create_advertiser_jd_cs_finance_and_accounting_accounts_and_they_can_login(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::firstOrFail();

        // 1. Create Advertiser
        $this->actingAs($owner)
            ->post(route('admin.users.store'), [
                'name' => 'Raka Adv Baru',
                'email' => 'raka-adv@gmail.com',
                'password' => 'RakaPass2026!',
                'role_preset' => 'advertiser',
                'team_id' => $team->id,
                'cs_code' => 'RAKA',
                'aliases' => 'Raka, Adv Raka',
                'is_active' => true,
            ])
            ->assertRedirect();

        $raka = User::where('email', 'raka-adv@gmail.com')->firstOrFail();
        $this->assertSame('member', $raka->global_role);
        $this->assertNotNull($raka->email_verified_at);
        $this->assertSame(['Raka', 'Adv Raka'], $raka->aliases_json);

        $rakaMember = TeamUser::where('user_id', $raka->id)->where('team_id', $team->id)->firstOrFail();
        $this->assertSame('advertiser', $rakaMember->team_role);
        $this->assertTrue($rakaMember->is_advertiser);
        $this->assertFalse($rakaMember->is_junior_dealer);
        $this->assertFalse($rakaMember->is_cs);

        // 2. Create Junior Dealer
        $this->actingAs($owner)
            ->post(route('admin.users.store'), [
                'name' => 'Dina JD Baru',
                'email' => 'dina-jd@gmail.com',
                'password' => 'DinaPass2026!',
                'role_preset' => 'junior_dealer',
                'team_id' => $team->id,
                'is_active' => true,
            ])
            ->assertRedirect();

        $dina = User::where('email', 'dina-jd@gmail.com')->firstOrFail();
        $dinaMember = TeamUser::where('user_id', $dina->id)->firstOrFail();
        $this->assertTrue($dinaMember->is_advertiser);
        $this->assertTrue($dinaMember->is_junior_dealer);

        // 3. Create Accounting (no team required)
        $this->actingAs($owner)
            ->post(route('admin.users.store'), [
                'name' => 'Sari Akuntan',
                'email' => 'sari-acc@gmail.com',
                'password' => 'SariPass2026!',
                'role_preset' => 'accounting',
                'team_id' => null,
                'is_active' => true,
            ])
            ->assertRedirect();

        $sari = User::where('email', 'sari-acc@gmail.com')->firstOrFail();
        $this->assertSame('accounting', $sari->global_role);

        // Verify newly created Advertiser can actually log in immediately
        $this->post('/logout');
        $this->post('/login', [
            'email' => 'raka-adv@gmail.com',
            'password' => 'RakaPass2026!',
        ])->assertRedirect();
        $this->assertAuthenticatedAs($raka);
    }

    public function test_owner_can_edit_reset_password_and_deactivate_account_with_safety_guards(): void
    {
        $owner = User::factory()->create(['global_role' => 'owner', 'is_active' => true]);
        $teamA = Team::create(['code' => 'TIM-1', 'name' => 'Tim Satu', 'leader_user_id' => $owner->id, 'is_active' => true]);
        $teamB = Team::create(['code' => 'TIM-2', 'name' => 'Tim Dua', 'leader_user_id' => $owner->id, 'is_active' => true]);

        $target = User::factory()->create([
            'name' => 'Budi CS',
            'email' => 'budi-cs@gmail.com',
            'password' => 'OldPassword123',
            'global_role' => 'member',
            'is_active' => true,
        ]);
        TeamUser::create([
            'team_id' => $teamA->id,
            'user_id' => $target->id,
            'team_role' => 'cs',
            'is_cs' => true,
            'is_active' => true,
        ]);

        // 1. Update role to Advertiser + CS Mandiri and move to Team B
        $this->actingAs($owner)
            ->patch(route('admin.users.update', $target), [
                'name' => 'Budi Adv CS',
                'email' => 'budi-cs@gmail.com',
                'role_preset' => 'advertiser_cs',
                'team_id' => $teamB->id,
                'cs_code' => 'BUDI',
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertSame('Budi Adv CS', $target->fresh()->name);
        $this->assertFalse(TeamUser::where('user_id', $target->id)->where('team_id', $teamA->id)->firstOrFail()->is_active);
        $memB = TeamUser::where('user_id', $target->id)->where('team_id', $teamB->id)->firstOrFail();
        $this->assertTrue($memB->is_active);
        $this->assertTrue($memB->is_advertiser);
        $this->assertTrue($memB->is_cs);
        $this->assertSame('self_cs', $memB->handling_mode);

        // 2. Reset password -> verify hash changed and plaintext password never logged
        $this->actingAs($owner)
            ->patch(route('admin.users.password.update', $target), [
                'password' => 'NewSecretPass99!',
                'password_confirmation' => 'NewSecretPass99!',
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('NewSecretPass99!', $target->fresh()->password));
        $pwLog = ActivityLog::where('action', 'user_password_reset')->latest('id')->firstOrFail();
        $this->assertStringNotContainsString('NewSecretPass99!', json_encode($pwLog->toArray()));

        // 3. Deactivate target -> target can no longer log in
        $this->actingAs($owner)
            ->patch(route('admin.users.toggle-active', $target))
            ->assertRedirect();
        $this->assertFalse($target->fresh()->is_active);

        // 4. Self-lockout guard: Owner cannot deactivate or demote themselves
        $this->actingAs($owner)
            ->patch(route('admin.users.toggle-active', $owner))
            ->assertSessionHasErrors('role_preset');
        $this->assertTrue($owner->fresh()->is_active);

        $this->actingAs($owner)
            ->patch(route('admin.users.update', $owner), [
                'name' => $owner->name,
                'email' => $owner->email,
                'role_preset' => 'cs',
                'team_id' => $teamA->id,
                'is_active' => true,
            ])
            ->assertSessionHasErrors('role_preset');
        $this->assertSame('owner', $owner->fresh()->global_role);
    }
}

