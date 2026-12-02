<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\CsDailyReport;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CsActivityAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cs_can_log_daily_chat_report_and_scorecard_computes_closing_rate(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csVia = User::where('email', 'cs-via@gmail.com')->firstOrFail();
        $jdMela = User::where('email', 'adv-mela@gmail.com')->firstOrFail();

        $bundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $cod = PaymentMethod::where('code', 'COD')->firstOrFail();

        // Viona logs 2 closing orders on 2026-11-27
        foreach (['0812001001', '0812001002'] as $i => $phone) {
            $this->actingAs($csViona)->post('/orders', [
                'team_id' => $team->id,
                'order_date' => '2026-11-27',
                'customer_name' => "Customer Viona {$i}",
                'customer_phone' => $phone,
                'customer_province' => 'Jawa Barat',
                'customer_city' => 'Kota Bandung',
                'cs_user_id' => $csViona->id,
                'advertiser_user_id' => $dealerAziz->id,
                'closing_type' => 'O',
                'product_bundle_id' => $bundle->id,
                'courier_id' => $courier->id,
                'payment_method_id' => $cod->id,
                'shipping_cost' => 15000,
                'shipping_status' => 'dalam_proses',
            ])->assertRedirect('/orders');
        }

        // 1. CS Viona CAN submit daily chat report for herself
        $this->actingAs($csViona)->post('/cs-activity/reports', [
            'team_id' => $team->id,
            'report_date' => '2026-11-27',
            'cs_user_id' => $csViona->id,
            'incoming_chats' => 10,
            'followup_chats' => 6,
            'notes' => 'Banyak prospek tanya ongkir',
        ])->assertRedirect();

        $report = CsDailyReport::withoutGlobalScopes()
            ->where('team_id', $team->id)
            ->where('cs_user_id', $csViona->id)
            ->firstOrFail();

        $this->assertSame(10, $report->incoming_chats);
        $this->assertSame(6, $report->followup_chats);
        $this->assertDatabaseHas('activity_logs', [
            'team_id' => $team->id,
            'user_id' => $csViona->id,
            'category' => 'cs_report',
            'action' => 'cs_report_created',
        ]);

        // 2. CS Viona CANNOT submit daily chat report for another CS (Via), nor delete her own report
        $this->actingAs($csViona)->post('/cs-activity/reports', [
            'team_id' => $team->id,
            'report_date' => '2026-11-27',
            'cs_user_id' => $csVia->id,
            'incoming_chats' => 5,
        ])->assertForbidden();

        $this->actingAs($csViona)->delete("/cs-activity/reports/{$report->id}")->assertForbidden();

        // 3. JD (dedicated_cs mode, not a CS) CANNOT submit CS daily report
        $this->actingAs($jdMela)->post('/cs-activity/reports', [
            'team_id' => $team->id,
            'report_date' => '2026-11-27',
            'cs_user_id' => $jdMela->id,
            'incoming_chats' => 5,
        ])->assertForbidden();

        // 4. CS Activity page shows 20% closing rate (2 orders / 10 incoming chats)
        $this->actingAs($csViona)
            ->get('/cs-activity?start_date=2026-11-27&end_date=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Cs/Activity')
                ->where('summary.totalIncomingChats', 10)
                ->where('summary.totalPeriodOrders', 2)
                ->where('summary.overallClosingRate', 20)
                ->where('reports.0.closing_rate', 20)
            );

        // 5. Scorecard CS includes CS chat count & closing rate
        $this->actingAs($dealerAziz)
            ->get("/performance/members?team_id={$team->id}&start_date=2026-11-27&end_date=2026-11-27")
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Performance/MemberScorecard')
                ->where('summary.totalIncomingChats', 10)
                ->where('summary.avgCsClosingRate', 20)
                ->where('scorecard.0.incoming_chats', 10)
                ->where('scorecard.0.cs_closing_rate', 20)
            );

        // 6. Finance Tim CAN update & delete CS daily report
        $this->actingAs($financeAmel)->post('/cs-activity/reports', [
            'team_id' => $team->id,
            'report_date' => '2026-11-27',
            'cs_user_id' => $csVia->id,
            'incoming_chats' => 15,
            'followup_chats' => 4,
        ])->assertRedirect();

        $viaReport = CsDailyReport::withoutGlobalScopes()->where('cs_user_id', $csVia->id)->firstOrFail();
        $this->actingAs($financeAmel)->delete("/cs-activity/reports/{$viaReport->id}")->assertRedirect();
        $this->assertNull(CsDailyReport::withoutGlobalScopes()->find($viaReport->id));
    }

    public function test_followup_endpoint_removed_and_cs_activity_page_renders_chat_report_only(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $bundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $cod = PaymentMethod::where('code', 'COD')->firstOrFail();

        $this->actingAs($csViona)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-27',
            'customer_name' => 'Buyer Chat Report Test',
            'customer_phone' => '0812002001',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $dealerAziz->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertRedirect('/orders');

        $vionaOrder = Order::withoutGlobalScopes()->where('cs_user_id', $csViona->id)->latest('id')->firstOrFail();

        // Removed Follow Up W1-W4 endpoint must no longer exist
        $this->actingAs($csViona)->patch("/orders/{$vionaOrder->id}/follow-up", [
            'field' => 'fu_week_1',
            'value' => true,
        ])->assertStatus(404);

        // Removed fu_week_1 checklist field must fail validation
        $this->actingAs($dealerAziz)->patch("/orders/{$vionaOrder->id}/checklist", [
            'field' => 'fu_week_1',
            'value' => true,
        ])->assertSessionHasErrors('field');

        // CS Activity page renders strictly Report Chat Harian CS without Follow Up Queue props
        $this->actingAs($csViona)->get('/cs-activity')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Cs/Activity')
                ->missing('followUpOrders')
                ->missing('summary.fuCounts')
                ->has('reports')
            );
    }

    public function test_products_and_regions_analytics_aggregates_repeat_return_and_provinces(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $dvn = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $sglow = ProductBundle::where('code', '1-BOX-SGLOW')->firstOrFail();
        $courier = Courier::firstOrFail();
        $cod = PaymentMethod::where('code', 'COD')->firstOrFail();

        // Finance inputs 3 orders: 2 DVN in Jawa Barat (alias "Jabar" + "Jawa Barat", 1 is Repeat R), 1 Sglow in Jawa Timur (Return)
        $this->actingAs($financeAmel)->post('/orders/batch-store', [
            'orders' => [
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-27',
                    'customer_name' => 'Ani Jabar',
                    'customer_phone' => '08131110001',
                    'customer_province' => 'Jabar',
                    'customer_city' => 'Kota Bandung',
                    'customer_subdistrict' => 'Coblong',
                    'cs_user_id' => $csViona->id,
                    'advertiser_user_id' => $dealerAziz->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $dvn->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $cod->id,
                    'shipping_cost' => 15000,
                    'shipping_status' => 'terkirim',
                ],
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-27',
                    'customer_name' => 'Budi Jawa Barat',
                    'customer_phone' => '08131110002',
                    'customer_province' => 'Jawa Barat',
                    'customer_city' => 'Kota Bekasi',
                    'customer_subdistrict' => 'Bekasi Barat',
                    'cs_user_id' => $csViona->id,
                    'advertiser_user_id' => $dealerAziz->id,
                    'closing_type' => 'R',
                    'product_bundle_id' => $dvn->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $cod->id,
                    'shipping_cost' => 15000,
                    'shipping_status' => 'terkirim',
                ],
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-27',
                    'customer_name' => 'Cici Jatim',
                    'customer_phone' => '08131110003',
                    'customer_province' => 'Jawa Timur',
                    'customer_city' => 'Surabaya',
                    'cs_user_id' => $csViona->id,
                    'advertiser_user_id' => $dealerAziz->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $sglow->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $cod->id,
                    'shipping_cost' => 20000,
                    'shipping_status' => 'return',
                ],
            ],
        ])->assertRedirect('/orders');

        // Default CS role does not include Produk & Wilayah analytics
        $this->actingAs($csViona)
            ->get('/analytics/products-regions?start_date=2026-11-27&end_date=2026-11-27')
            ->assertForbidden();

        $this->actingAs($financeAmel)
            ->get('/analytics/products-regions?start_date=2026-11-27&end_date=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Analytics/ProductsRegions')
                ->where('summary.total_orders', 3)
                ->where('summary.repeat_orders', 1)
                ->where('summary.return_orders', 1)
                ->where('summary.top_product_name', '1 Box DVN')
                ->where('summary.top_product_orders', 2)
                ->where('summary.top_repeat_product_name', '1 Box DVN')
                ->where('summary.top_return_product_name', '1 Box Sglow')
                // Alias "Jabar" and "Jawa Barat" merged into single "Jawa Barat" row with 2 orders
                ->where('summary.top_province_name', 'Jawa Barat')
                ->where('summary.top_province_orders', 2)
                ->where('regions.province.0.region_name', 'Jawa Barat')
                ->where('regions.province.0.orders_count', 2)
                ->where('regions.province.0.closing_R', 1)
            );
    }

    public function test_finance_can_update_customer_province_city_and_subdistrict_on_order_edit(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $dvn = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $cod = PaymentMethod::where('code', 'COD')->firstOrFail();

        $this->actingAs($csViona)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-27',
            'customer_name' => 'Edit Region Buyer',
            'customer_phone' => '08198887776',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $dealerAziz->id,
            'closing_type' => 'O',
            'product_bundle_id' => $dvn->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertRedirect('/orders');

        $order = Order::withoutGlobalScopes()->where('team_id', $team->id)->latest('id')->firstOrFail();

        $this->actingAs($financeAmel)->patch("/orders/{$order->id}", [
            'order_date' => '2026-11-27',
            'customer_name' => 'Edit Region Buyer',
            'customer_phone' => '08198887776',
            'customer_province' => 'Kalimantan Timur',
            'customer_city' => 'Balikpapan',
            'customer_subdistrict' => 'Balikpapan Selatan',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $dealerAziz->id,
            'closing_type' => 'O',
            'product_bundle_id' => $dvn->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertRedirect();

        $customer = $order->fresh()->customer;
        $this->assertSame('Kalimantan Timur', $customer->province);
        $this->assertSame('Balikpapan', $customer->city);
        $this->assertSame('Balikpapan Selatan', $customer->subdistrict);
    }

    public function test_tutorial_page_renders_with_role_permissions(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $this->actingAs($financeAmel)
            ->get('/tutorial')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Guide/TutorialFaq')
                ->where('permissions.team_role', 'finance')
            );

        $this->actingAs($csViona)
            ->get('/tutorial')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Guide/TutorialFaq')
                ->where('permissions.is_cs', true)
            );
    }

    public function test_ilham_cs_tim_bg_berry_can_login_and_access_scoped_workspace(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $berryTeam = Team::where('code', 'TIM-BERRY')->firstOrFail();
        $azizTeam = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $ilham = User::where('email', 'cs-ilham@gmail.com')->firstOrFail();

        $this->assertSame('Tim Bg Berry', $berryTeam->name);
        $this->assertSame('Ilham', $ilham->name);
        $this->assertSame('ILHAM', $ilham->cs_code);

        // Login with default seeded credentials succeeds cleanly
        $this->post('/login', [
            'email' => 'cs-ilham@gmail.com',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($ilham);

        // Every CS-accessible page loads 200 OK scoped strictly to Tim Bg Berry & pure-CS edit flags
        foreach (['/dashboard', '/orders', '/orders/create', '/cs-activity', '/cs-activity?tab=whatsapp', '/tutorial', '/profile'] as $route) {
            $this->actingAs($ilham)
                ->get($route)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('teamContext.activeTeamId', (string) $berryTeam->id)
                    ->where('teamContext.canAccessAll', false)
                    ->where('auth.permissions.is_cs', true)
                    ->where('auth.permissions.is_manager', false)
                    ->where('auth.permissions.is_advertiser', false)
                    ->where('auth.permissions.is_junior_dealer', false)
                    ->where('auth.permissions.can_input_order', true)
                    ->where('auth.permissions.can_input_cs_report', true)
                    ->where('auth.permissions.can_input_ads', false)
                    ->where('auth.permissions.can_reconcile_cod', false)
                    ->where('auth.permissions.can_edit_orders', false)
                    ->where('auth.permissions.lock_cs_to_self', true)
                );
        }

        // Cross-team & non-CS menus blocked by default for pure CS
        $this->actingAs($ilham)->get('/teams')->assertForbidden();
        $this->actingAs($ilham)->get("/teams/{$azizTeam->id}")->assertForbidden();
        $this->actingAs($ilham)->get('/ads/daily-analysis')->assertForbidden();
    }
}

