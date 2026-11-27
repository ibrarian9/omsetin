<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AdDailyMetric;
use App\Models\Courier;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\User;
use App\Services\TeamPerformanceService;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ActivityLogAndFinanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_per_team_finance_account_seeded_and_excluded_from_cs_and_adv_rosters(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->with('activeMembers')->firstOrFail();
        $finance = $team->activeMembers->firstWhere('email', 'finance-aziz@gmail.com');

        $this->assertNotNull($finance);
        $this->assertSame('Amel', $finance->name);
        $this->assertTrue(Hash::check('password', $finance->password));
        $this->assertSame('member', $finance->global_role);
        $this->assertNotNull($finance->email_verified_at);
        $this->assertSame('finance', $finance->pivot->team_role);
        $this->assertTrue((bool) $finance->pivot->is_finance);
        $this->assertFalse((bool) $finance->pivot->is_advertiser);
        $this->assertFalse((bool) $finance->pivot->is_cs);
        $this->assertTrue($finance->isTeamFinance($team->id));
        $this->assertFalse($finance->canAccessAllTeams());

        // Cannot switch to consolidated 'all' teams
        $this->actingAs($finance)
            ->post('/team-context/switch', ['team_id' => 'all'])
            ->assertForbidden();

        // Excluded from AI import CS list & advertiser scorecard
        $this->actingAs($finance)
            ->get('/orders/ai-import')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('csUsers', function ($csUsers) use ($finance) {
                return ! collect($csUsers)->pluck('id')->contains($finance->id);
            }));

        $advScorecard = app(TeamPerformanceService::class)->getAdvertisersScorecard($team->id, '2026-11-01', '2026-11-30');
        $this->assertFalse(collect($advScorecard)->pluck('user_id')->contains($finance->id));
    }

    public function test_per_team_finance_can_manage_own_team_finances_and_is_blocked_from_other_teams(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $teamAziz = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $financeAziz = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $melaJd = User::where('email', 'adv-mela@gmail.com')->firstOrFail();
        $csDinda = User::where('email', 'cs-dinda@gmail.com')->firstOrFail();
        $bundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $codPayment = PaymentMethod::where('code', 'COD')->firstOrFail();

        // Create second separate team B
        $otherLeader = User::factory()->create(['global_role' => 'member']);
        $otherTeam = Team::create([
            'code' => 'TIM-OTHER',
            'name' => 'Tim Eksternal B',
            'leader_user_id' => $otherLeader->id,
            'is_active' => true,
        ]);

        // 1. Verify spend metric for TIM-AZIZ vs TIM-OTHER
        $metricAziz = AdDailyMetric::create([
            'team_id' => $teamAziz->id,
            'metric_date' => '2026-11-26',
            'advertiser_user_id' => $melaJd->id,
            'campaign_name' => 'ALL',
            'spend_before_tax' => 200000,
            'tax_percent' => 1,
            'tax_amount' => 2000,
            'total_spend_with_tax' => 202000,
            'total_chats' => 20,
            'cost_per_chat' => 10100,
        ]);

        $metricOther = AdDailyMetric::create([
            'team_id' => $otherTeam->id,
            'metric_date' => '2026-11-26',
            'advertiser_user_id' => $otherLeader->id,
            'campaign_name' => 'ALL',
            'spend_before_tax' => 300000,
            'tax_percent' => 1,
            'tax_amount' => 3000,
            'total_spend_with_tax' => 303000,
            'total_chats' => 25,
            'cost_per_chat' => 12120,
        ]);

        $this->actingAs($financeAziz)
            ->patch("/ads/daily-analysis/{$metricAziz->id}/verify")
            ->assertRedirect();
        $this->assertNotNull($metricAziz->fresh()->verified_by_accounting_at);

        // Regular CS in TIM-AZIZ cannot verify ad spend -> 403
        $this->actingAs($csDinda)
            ->patch("/ads/daily-analysis/{$metricAziz->id}/verify")
            ->assertForbidden();

        // Cross-team metric hidden/blocked via TeamScope -> 403 or 404
        $crossRes = $this->actingAs($financeAziz)
            ->patch("/ads/daily-analysis/{$metricOther->id}/verify");
        $this->assertTrue(in_array($crossRes->status(), [403, 404], true));
        $this->assertNull($metricOther->fresh()->verified_by_accounting_at);

        // 2. Create delivered COD order for JD Mela in TIM-AZIZ -> Finance Tim Aziz can reconcile COD & transfer JD payout
        $this->actingAs($financeAziz)->post('/orders', [
            'team_id' => $teamAziz->id,
            'order_date' => '2026-11-26',
            'customer_name' => 'Buyer Finance Test',
            'customer_phone' => '081288899900',
            'cs_user_id' => $csDinda->id,
            'advertiser_user_id' => $melaJd->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $codPayment->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'terkirim',
        ])->assertRedirect('/orders');

        $orderAziz = \App\Models\Order::withoutGlobalScopes()->where('team_id', $teamAziz->id)->latest('id')->firstOrFail();

        $this->actingAs($financeAziz)
            ->post('/finance/cod-reconciliation/reconcile-batch', [
                'order_ids' => [$orderAziz->id],
                'status' => 'matched',
                'notes' => 'Dicek Finance Tim Aziz',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('matched', $orderAziz->fresh()->reconciliation_status);

        $this->actingAs($financeAziz)
            ->post('/advertiser-jd/mark-transferred', [
                'order_ids' => [$orderAziz->id],
                'transfer_reference' => 'TF-FIN-01',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('sudah_tf', $orderAziz->fresh()->jd_payout_status);

        // Create order in otherTeam -> Finance Tim Aziz gets 403
        $otherOrder = \App\Models\Order::withoutGlobalScopes()->create([
            'team_id' => $otherTeam->id,
            'order_number' => 'OTHER-202611-0001',
            'order_date' => '2026-11-26',
            'customer_id' => $orderAziz->customer_id,
            'cs_user_id' => $otherLeader->id,
            'advertiser_user_id' => $otherLeader->id,
            'created_by_user_id' => $otherLeader->id,
            'closing_type' => 'O',
            'courier_id' => $courier->id,
            'shipping_status' => 'terkirim',
            'payment_method_id' => $codPayment->id,
            'gross_revenue' => 600000,
            'cogs_total' => 481000,
            'cogs_tier' => 'entry_dealer',
            'shipping_cost' => 15000,
            'payment_fee_amount' => 19980,
            'total_box' => 1,
            'gross_profit' => 84020,
            'pending_payout_amount' => 565020,
            'reconciliation_status' => 'unreconciled',
        ]);

        $this->actingAs($financeAziz)
            ->post('/finance/cod-reconciliation/reconcile-batch', [
                'order_ids' => [$otherOrder->id],
                'status' => 'matched',
            ])
            ->assertForbidden();
    }

    public function test_activity_logs_capture_login_input_changes_and_enforce_team_isolation(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $teamAziz = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $nabila = User::where('email', 'adv-nabila@gmail.com')->firstOrFail();
        $bundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $payment = PaymentMethod::where('code', 'COD')->firstOrFail();

        // Other team for isolation verification
        $otherTeam = Team::create([
            'code' => 'TIM-B',
            'name' => 'Tim B',
            'is_active' => true,
        ]);

        // 1. Failed login attempt + successful login under TIM-AZIZ
        $this->post('/login', ['email' => 'de-aziz@gmail.com', 'password' => 'wrong-pass']);
        $this->assertDatabaseHas('activity_logs', [
            'team_id' => $teamAziz->id,
            'user_id' => $dealerAziz->id,
            'category' => 'auth',
            'action' => 'login_failed',
        ]);

        $this->post('/login', ['email' => 'de-aziz@gmail.com', 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertDatabaseHas('activity_logs', [
            'team_id' => $teamAziz->id,
            'user_id' => $dealerAziz->id,
            'category' => 'auth',
            'action' => 'login',
        ]);

        // 2. Create order & update status + checklist -> recorded with before/after diff
        $this->actingAs($csViona)->post('/orders', [
            'team_id' => $teamAziz->id,
            'order_date' => '2026-11-26',
            'customer_name' => 'Audit Track Customer',
            'customer_phone' => '081299900011',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $nabila->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $payment->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertRedirect('/orders');

        $order = \App\Models\Order::withoutGlobalScopes()->where('team_id', $teamAziz->id)->latest('id')->firstOrFail();

        $this->actingAs($dealerAziz)->patch("/orders/{$order->id}/status", [
            'shipping_status' => 'terkirim',
        ])->assertRedirect();

        $statusLog = ActivityLog::where('team_id', $teamAziz->id)
            ->where('action', 'order_status_updated')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('dalam_proses', $statusLog->changes_json['before']['shipping_status'] ?? null);
        $this->assertSame('terkirim', $statusLog->changes_json['after']['shipping_status'] ?? null);

        // 3. Log Aktivitas page renders for TIM-AZIZ member and blocks TIM-B query
        $this->actingAs($dealerAziz)
            ->get('/activity-logs?category=order')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('ActivityLogs/Index')
                ->where('stats.totalLogs', fn ($cnt) => $cnt >= 2)
                ->has('logs.data')
            );

        $this->actingAs($dealerAziz)
            ->get("/activity-logs?team_id={$otherTeam->id}")
            ->assertForbidden();
    }
}

