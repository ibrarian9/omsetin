<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\CsSalaryConfig;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use App\Services\MenuAccessService;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CsSalaryTest extends TestCase
{
    use RefreshDatabase;

    private function createOrderFor(
        Team $team,
        User $cs,
        Customer $customer,
        Courier $courier,
        PaymentMethod $payment,
        string $orderDate,
        string $status,
        float $box,
        string $suffix
    ): Order {
        return Order::create([
            'team_id' => $team->id,
            'order_number' => 'ORD-SAL-'.$suffix,
            'order_date' => $orderDate,
            'customer_id' => $customer->id,
            'cs_user_id' => $cs->id,
            'created_by_user_id' => $cs->id,
            'closing_type' => 'O',
            'courier_id' => $courier->id,
            'shipping_status' => $status,
            'payment_method_id' => $payment->id,
            'gross_revenue' => $box * 250000,
            'cogs_total' => $box * 150000,
            'shipping_cost' => 15000,
            'payment_fee_amount' => 0,
            'promo_other_cost' => 0,
            'total_box' => $box,
            'gross_profit' => $box * 100000,
            'pending_payout_amount' => 0,
        ]);
    }

    public function test_default_cs_salary_calculates_current_active_boxes_minus_prev_month_returns_with_flat_and_tiered_bonus(): void
    {
        $this->seed([MasterDataSeeder::class]);

        $owner = User::factory()->create(['global_role' => 'owner', 'name' => 'Owner Utama']);
        $team = Team::create([
            'code' => 'TIM-SAL',
            'name' => 'Tim Salary',
            'leader_user_id' => $owner->id,
            'is_active' => true,
        ]);

        $csA = User::factory()->create(['name' => 'CS Viona', 'cs_code' => 'VIONA']);
        $csB = User::factory()->create(['name' => 'CS Rina', 'cs_code' => 'RINA']);
        $csIdle = User::factory()->create(['name' => 'CS Baru', 'cs_code' => 'BARU']);

        foreach ([$csA, $csB, $csIdle] as $cs) {
            TeamUser::create([
                'team_id' => $team->id,
                'user_id' => $cs->id,
                'team_role' => 'cs',
                'is_cs' => true,
                'is_active' => true,
            ]);
        }

        $customer = Customer::create([
            'owned_by_team_id' => $team->id,
            'name' => 'Pembeli Uji',
            'phone_normalized' => '6281234567890',
        ]);
        $courier = Courier::firstOrFail();
        $payment = PaymentMethod::firstOrFail();

        // CS A (Desember 2026):
        // - 45 box terkirim + 20 box dalam_proses = 65 active box
        // - 5 box return bulan ini (tidak dihitung ke active box)
        // - 10 box return bulan lalu (November 2026) -> dikurangi!
        // - 30 box terkirim bulan lalu (tidak memotong)
        // Expected: effective_box = 65 - 10 = 55
        // Flat: 1.500.000 + Komisi: 55 * 15.000 = 825.000 + Bonus: floor(55/50)*500.000 = 500.000
        // Gross: 2.825.000
        $this->createOrderFor($team, $csA, $customer, $courier, $payment, '2026-12-05', 'terkirim', 45, 'A1');
        $this->createOrderFor($team, $csA, $customer, $courier, $payment, '2026-12-12', 'dalam_proses', 20, 'A2');
        $this->createOrderFor($team, $csA, $customer, $courier, $payment, '2026-12-14', 'return', 5, 'A3');
        $this->createOrderFor($team, $csA, $customer, $courier, $payment, '2026-11-20', 'return', 10, 'A4');
        $this->createOrderFor($team, $csA, $customer, $courier, $payment, '2026-11-10', 'terkirim', 30, 'A5');

        // CS B (Desember 2026):
        // - 4 box terkirim bulan ini, 12 box return bulan lalu -> floor di 0 box (allow_negative_box=false)
        // Expected: effective_box = 0, flat = 1.500.000, komisi = 0, bonus = 0, gross = 1.500.000
        $this->createOrderFor($team, $csB, $customer, $courier, $payment, '2026-12-08', 'terkirim', 4, 'B1');
        $this->createOrderFor($team, $csB, $customer, $courier, $payment, '2026-11-18', 'return', 12, 'B2');

        $this->actingAs($owner)
            ->get(route('finance.cs-salary', ['team_id' => $team->id, 'month' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Finance/CsSalary')
                ->where('period.month', '2026-12')
                ->where('period.prev_month', '2026-11')
                ->where('canManage', true)
                ->has('rows', 3)
                ->where('rows.0.user_id', $csA->id)
                ->where('rows.0.active_box', 65)
                ->where('rows.0.delivered_box', 45)
                ->where('rows.0.in_process_box', 20)
                ->where('rows.0.prev_return_box', 10)
                ->where('rows.0.effective_box', 55)
                ->where('rows.0.flat_salary', 1500000)
                ->where('rows.0.commission_total', 825000)
                ->where('rows.0.bonus_step_count', 1)
                ->where('rows.0.bonus_total', 500000)
                ->where('rows.0.boxes_to_next_bonus', 45)
                ->where('rows.0.gross_salary', 2825000)
                ->where('summary.total_gross_salary', 2825000 + 1500000 + 1500000)
            );
    }

    public function test_flexible_team_default_and_per_cs_override_and_reset_work_end_to_end(): void
    {
        $this->seed([MasterDataSeeder::class]);

        $owner = User::factory()->create(['global_role' => 'owner']);
        $team = Team::create([
            'code' => 'TIM-FLEX',
            'name' => 'Tim Flexible',
            'leader_user_id' => $owner->id,
            'is_active' => true,
        ]);

        $csSenior = User::factory()->create(['name' => 'CS Senior']);
        $csJunior = User::factory()->create(['name' => 'CS Junior']);

        foreach ([$csSenior, $csJunior] as $cs) {
            TeamUser::create([
                'team_id' => $team->id,
                'user_id' => $cs->id,
                'team_role' => 'cs',
                'is_cs' => true,
                'is_active' => true,
            ]);
        }

        $customer = Customer::create([
            'owned_by_team_id' => $team->id,
            'name' => 'Cust',
            'phone_normalized' => '6281111111111',
        ]);
        $courier = Courier::firstOrFail();
        $payment = PaymentMethod::firstOrFail();

        // Senior: 105 box terkirim bulan ini, 0 return bulan lalu
        $this->createOrderFor($team, $csSenior, $customer, $courier, $payment, '2026-12-05', 'terkirim', 105, 'S1');
        // Junior: 40 box terkirim + 15 box proses = 55 box bulan ini, 5 return bulan lalu
        $this->createOrderFor($team, $csJunior, $customer, $courier, $payment, '2026-12-06', 'terkirim', 40, 'J1');
        $this->createOrderFor($team, $csJunior, $customer, $courier, $payment, '2026-12-09', 'dalam_proses', 15, 'J2');
        $this->createOrderFor($team, $csJunior, $customer, $courier, $payment, '2026-11-15', 'return', 5, 'J3');

        // 1. Update Team Default: Flat 2jt, Komisi 20rb/box, Bonus 600rb per 40 box, basis delivered_only
        $this->actingAs($owner)
            ->put(route('finance.cs-salary.config.upsert'), [
                'team_id' => $team->id,
                'user_id' => null,
                'flat_salary' => 2000000,
                'commission_per_box' => 20000,
                'bonus_amount' => 600000,
                'bonus_box_step' => 40,
                'box_basis' => 'delivered_only',
                'allow_negative_box' => false,
                'custom_adjustment' => 0,
                'notes' => 'Skema Q4',
            ])
            ->assertRedirect();

        // 2. Override CS Senior: Komisi Murni (Flat 0, Komisi 25rb/box, Bonus 500rb/50 box, +250rb tunjangan)
        $this->actingAs($owner)
            ->put(route('finance.cs-salary.config.upsert'), [
                'team_id' => $team->id,
                'user_id' => $csSenior->id,
                'flat_salary' => 0,
                'commission_per_box' => 25000,
                'bonus_amount' => 500000,
                'bonus_box_step' => 50,
                'box_basis' => 'active_minus_prev_return',
                'allow_negative_box' => false,
                'custom_adjustment' => 250000,
                'notes' => 'CS Senior komisi murni',
            ])
            ->assertRedirect();

        // Verify:
        // - CS Senior: 105 box * 25.000 = 2.625.000 + 2x 500.000 (1.000.000) + 250.000 = 3.875.000
        // - CS Junior (inherits Team Default delivered_only): 40 box * 20.000 = 800.000 + Flat 2.000.000 + 1x 600.000 = 3.400.000
        $this->actingAs($owner)
            ->get(route('finance.cs-salary', ['team_id' => $team->id, 'month' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.user_id', $csSenior->id)
                ->where('rows.0.has_custom_override', true)
                ->where('rows.0.bonus_step_count', 2)
                ->where('rows.0.bonus_total', 1000000)
                ->where('rows.0.gross_salary', 3875000)
                ->where('rows.1.user_id', $csJunior->id)
                ->where('rows.1.has_custom_override', false)
                ->where('rows.1.effective_box', 40)
                ->where('rows.1.bonus_step_count', 1)
                ->where('rows.1.gross_salary', 3400000)
            );

        // 3. Reset CS Senior override -> inherits Team Default (2jt + 105*20rb + 2*600rb = 5.300.000)
        $override = CsSalaryConfig::where('team_id', $team->id)->where('user_id', $csSenior->id)->firstOrFail();
        $this->actingAs($owner)
            ->delete(route('finance.cs-salary.config.reset', $override))
            ->assertRedirect();

        $this->actingAs($owner)
            ->get(route('finance.cs-salary', ['team_id' => $team->id, 'month' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.user_id', $csSenior->id)
                ->where('rows.0.has_custom_override', false)
                ->where('rows.0.gross_salary', 2000000 + (105 * 20000) + (2 * 600000))
            );
    }

    public function test_rbac_protects_salary_config_and_scopes_pure_cs_to_self_only(): void
    {
        $owner = User::factory()->create(['global_role' => 'owner']);
        $teamA = Team::create(['code' => 'TIM-A', 'name' => 'Tim A', 'leader_user_id' => $owner->id, 'is_active' => true]);
        $teamB = Team::create(['code' => 'TIM-B', 'name' => 'Tim B', 'leader_user_id' => $owner->id, 'is_active' => true]);

        $leaderA = User::factory()->create(['name' => 'Leader A']);
        TeamUser::create(['team_id' => $teamA->id, 'user_id' => $leaderA->id, 'team_role' => 'leader', 'is_active' => true]);

        $csOne = User::factory()->create(['name' => 'CS Satu']);
        $csTwo = User::factory()->create(['name' => 'CS Dua']);
        TeamUser::create(['team_id' => $teamA->id, 'user_id' => $csOne->id, 'team_role' => 'cs', 'is_cs' => true, 'is_active' => true]);
        TeamUser::create(['team_id' => $teamA->id, 'user_id' => $csTwo->id, 'team_role' => 'cs', 'is_cs' => true, 'is_active' => true]);

        // 1. Pure CS blocked by default menu permissions
        $this->actingAs($csOne)
            ->get(route('finance.cs-salary'))
            ->assertForbidden();

        // 2. If Owner grants finance_cs_salary to CS Satu, CS Satu only sees self and cannot edit configs
        app(MenuAccessService::class)->updateUserMenus($owner, $csOne, ['dashboard', 'finance_cs_salary']);

        $this->actingAs($csOne)
            ->get(route('finance.cs-salary', ['month' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', false)
                ->where('isSelfOnly', true)
                ->has('rows', 1)
                ->where('rows.0.user_id', $csOne->id)
            );

        $this->actingAs($csOne)
            ->put(route('finance.cs-salary.config.upsert'), [
                'team_id' => $teamA->id,
                'user_id' => null,
                'flat_salary' => 5000000,
                'commission_per_box' => 50000,
                'bonus_amount' => 1000000,
                'bonus_box_step' => 10,
                'box_basis' => 'active_minus_prev_return',
            ])
            ->assertForbidden();

        // 3. Leader Tim A cannot update Team B config
        $this->actingAs($leaderA)
            ->put(route('finance.cs-salary.config.upsert'), [
                'team_id' => $teamB->id,
                'user_id' => null,
                'flat_salary' => 1500000,
                'commission_per_box' => 15000,
                'bonus_amount' => 500000,
                'bonus_box_step' => 50,
                'box_basis' => 'active_minus_prev_return',
            ])
            ->assertForbidden();
    }

    public function test_csv_export_streams_valid_cs_salary_breakdown(): void
    {
        $owner = User::factory()->create(['global_role' => 'owner']);
        $team = Team::create(['code' => 'TIM-CSV', 'name' => 'Tim CSV', 'leader_user_id' => $owner->id, 'is_active' => true]);
        $cs = User::factory()->create(['name' => 'CS Eksport', 'cs_code' => 'EXP1']);
        TeamUser::create(['team_id' => $team->id, 'user_id' => $cs->id, 'team_role' => 'cs', 'is_cs' => true, 'is_active' => true]);

        $response = $this->actingAs($owner)
            ->get(route('finance.cs-salary.export', ['team_id' => $team->id, 'month' => '2026-12']));

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('Gaji Kotor (Rp)', $content);
        $this->assertStringContainsString('CS Eksport', $content);
        $this->assertStringContainsString('1500000', $content);
    }
}

