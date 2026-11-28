<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\User;
use App\Services\OrderFinancialCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialSystemTest extends TestCase
{
    public function test_financial_calculator_computes_cod_fee_and_return_profit_accurately(): void
    {
        $calculator = new OrderFinancialCalculator();
        $cod = PaymentMethod::where('code', 'COD')->first() ?? new PaymentMethod(['fee_percent' => 0.03, 'tax_on_fee_percent' => 0.11]);

        // 1. COD Fee 3% + 11% PPN on fee = 3.33%
        $omset = 999000.00;
        $fee = $calculator->calculatePaymentFee($cod, $omset);
        $this->assertEquals(33266.7, $fee);

        // 2. Return order profit is -2x ongkir
        $courier = Courier::where('code', 'jne')->first() ?? new Courier(['default_return_shipping_multiplier' => 2.00]);
        $ongkir = 20000.00;
        $profitReturn = $calculator->calculateGrossProfit('return', $omset, 481000.00, $ongkir, $fee, 5000.00, $courier);
        $this->assertEquals(-40000.00, $profitReturn);

        // 3. Normal delivered order profit
        $profitDelivered = $calculator->calculateGrossProfit('terkirim', $omset, 481000.00, $ongkir, $fee, 5000.00, $courier);
        $this->assertEquals(459733.30, $profitDelivered);
    }

    public function test_dashboard_renders_for_authenticated_owner(): void
    {
        $owner = User::where('global_role', 'owner')->first() ?? User::factory()->create(['global_role' => 'owner']);

        $response = $this->actingAs($owner)->get('/dashboard');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Dashboard/Index')
            ->has('summary')
            ->has('recentOrders.data')
            ->where('recentOrders.per_page', 20)
            ->where('filters.per_page', 20)
        );
    }

    public function test_orders_page_renders_with_transactions(): void
    {
        $owner = User::where('global_role', 'owner')->first();

        $response = $this->actingAs($owner)->get('/orders?tab=all');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Orders/Index')
            ->has('orders.data')
            ->where('orders.per_page', 20)
            ->where('filters.per_page', 20)
        );

        $response50 = $this->actingAs($owner)->get('/orders?tab=all&per_page=50');
        $response50->assertStatus(200);
        $response50->assertInertia(fn ($page) => $page
            ->where('orders.per_page', 50)
            ->where('filters.per_page', 50)
        );

        $response100 = $this->actingAs($owner)->get('/orders?tab=all&per_page=100');
        $response100->assertStatus(200);
        $response100->assertInertia(fn ($page) => $page
            ->where('orders.per_page', 100)
            ->where('filters.per_page', 100)
        );

        $responseInvalid = $this->actingAs($owner)->get('/orders?tab=all&per_page=999');
        $responseInvalid->assertStatus(200);
        $responseInvalid->assertInertia(fn ($page) => $page
            ->where('orders.per_page', 20)
            ->where('filters.per_page', 20)
        );
    }

    public function test_ads_daily_analysis_renders(): void
    {
        $owner = User::where('global_role', 'owner')->first();

        $response = $this->actingAs($owner)->get('/ads/daily-analysis');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->component('Ads/DailyAnalysis')->has('metrics'));
    }

    public function test_performance_pages_render(): void
    {
        $owner = User::where('global_role', 'owner')->first();

        $response = $this->actingAs($owner)->get('/performance/teams');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Performance/TeamsComparison')
            ->has('comparison')
            ->has('advertisers')
            ->has('summary')
            ->has('chartData')
        );

        $response2 = $this->actingAs($owner)->get('/performance/members');
        $response2->assertStatus(200);
        $response2->assertInertia(fn ($page) => $page->component('Performance/MemberScorecard')->has('scorecard'));
    }

    public function test_cod_reconciliation_page_renders(): void
    {
        $owner = User::where('global_role', 'owner')->first();

        $response = $this->actingAs($owner)->get('/finance/cod-reconciliation');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Finance/CodReconciliation')
            ->has('orders.data')
            ->where('orders.per_page', 20)
            ->where('filters.per_page', 20)
        );
    }

    public function test_batch_orders_create_and_store(): void
    {
        $owner = User::where('global_role', 'owner')->first() ?? User::factory()->create(['global_role' => 'owner']);
        $team = Team::first() ?? Team::create(['code' => 'TEST', 'name' => 'Tim Test', 'is_active' => true]);
        $bundle = ProductBundle::first() ?? ProductBundle::create(['code' => 'BUN1', 'name' => 'Paket 1', 'selling_price' => 200000, 'cogs_price' => 100000, 'total_box' => 1, 'is_active' => true]);
        $courier = Courier::first() ?? Courier::create(['code' => 'JNT', 'name' => 'J&T Express', 'is_active' => true]);
        $payment = PaymentMethod::first() ?? PaymentMethod::create(['code' => 'COD', 'name' => 'Cash on Delivery', 'fee_percent' => 0.03, 'tax_on_fee_percent' => 0.11, 'is_active' => true]);
        $cs = User::where('global_role', 'member')->first() ?? $owner;

        // Render batch create
        $response = $this->actingAs($owner)->get('/orders/batch-create');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->component('Orders/BatchCreate')->has('bundles'));

        // Post batch orders
        $payload = [
            'orders' => [
                [
                    'team_id' => $team->id,
                    'order_date' => now()->toDateString(),
                    'customer_name' => 'Batch Test User 1',
                    'customer_phone' => '081299887711',
                    'customer_address' => 'Jakarta Selatan',
                    'cs_user_id' => $cs->id,
                    'closing_type' => 'O',
                    'lead_source_code' => 'META-ADS',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'tracking_number' => 'RESIBATCH001',
                    'payment_method_id' => $payment->id,
                    'shipping_cost' => 15000,
                    'promo_other_cost' => 0,
                    'shipping_status' => 'terkirim',
                ],
                [
                    'team_id' => $team->id,
                    'order_date' => now()->toDateString(),
                    'customer_name' => 'Batch Test User 2',
                    'customer_phone' => '081299887722',
                    'customer_address' => 'Bandung Kota',
                    'cs_user_id' => $cs->id,
                    'closing_type' => 'F',
                    'lead_source_code' => 'META-ADS',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'tracking_number' => 'RESIBATCH002',
                    'payment_method_id' => $payment->id,
                    'shipping_cost' => 20000,
                    'promo_other_cost' => 0,
                    'shipping_status' => 'dalam_proses',
                ],
            ],
        ];

        $storeResponse = $this->actingAs($owner)->post('/orders/batch-store', $payload);
        $storeResponse->assertRedirect('/orders');
        $storeResponse->assertSessionHas('success');

        $this->assertDatabaseHas('orders', ['tracking_number' => 'RESIBATCH001']);
        $this->assertDatabaseHas('orders', ['tracking_number' => 'RESIBATCH002']);
    }

    public function test_batch_ads_daily_metrics_store_uses_default_one_percent_ppn_without_plafon(): void
    {
        $owner = User::where('global_role', 'owner')->first() ?? User::factory()->create(['global_role' => 'owner']);
        $team = Team::where('code', 'TIM-AZIZ')->first() ?? Team::first() ?? Team::create(['code' => 'TEST', 'name' => 'Tim Test', 'is_active' => true]);

        $payload = [
            'entries' => [
                [
                    'team_id' => $team->id,
                    'metric_date' => '2026-11-20',
                    'ad_platform_id' => null,
                    'spend_before_tax' => 1200000,
                    // tax_percent omitted to verify default 1% PPN
                    'total_chats' => 50,
                ],
                [
                    'team_id' => $team->id,
                    'metric_date' => '2026-11-21',
                    'ad_platform_id' => null,
                    'spend_before_tax' => 1400000,
                    'tax_percent' => 1,
                    'total_chats' => 60,
                ],
            ],
        ];

        $response = $this->actingAs($owner)->post('/ads/daily-analysis/batch', $payload);
        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('ad_daily_metrics', [
            'team_id' => $team->id,
            'metric_date' => '2026-11-20',
            'spend_before_tax' => 1200000,
            'tax_percent' => 1.00,
            'tax_amount' => 12000,
            'total_spend_with_tax' => 1212000,
            'total_chats' => 50,
        ]);
        $this->assertDatabaseHas('ad_daily_metrics', [
            'team_id' => $team->id,
            'metric_date' => '2026-11-21',
            'spend_before_tax' => 1400000,
            'tax_percent' => 1.00,
            'tax_amount' => 14000,
            'total_spend_with_tax' => 1414000,
            'total_chats' => 60,
        ]);
    }

    public function test_multiple_advertisers_in_tim_aziz_keep_separate_daily_budgets_and_orders(): void
    {
        $owner = User::where('global_role', 'owner')->first() ?? User::factory()->create(['global_role' => 'owner']);
        $team = Team::where('code', 'TIM-AZIZ')->first() ?? Team::create(['code' => 'TIM-AZIZ', 'name' => 'Tim Aziz', 'is_active' => true]);
        $adv1 = User::factory()->create(['name' => 'Ketua Tim Test', 'global_role' => 'member']);
        $adv2 = User::factory()->create(['name' => 'Advertiser Test', 'global_role' => 'member']);
        $cs = User::factory()->create(['name' => 'Nabilla CS Test', 'global_role' => 'member']);

        $team->members()->syncWithoutDetaching([
            $adv1->id => ['team_role' => 'leader', 'is_advertiser' => true, 'is_cs' => false, 'handling_mode' => 'shared_cs', 'is_active' => true],
            $adv2->id => ['team_role' => 'advertiser', 'is_advertiser' => true, 'is_cs' => true, 'handling_mode' => 'self_cs', 'is_active' => true],
        ]);

        $bundle = ProductBundle::where('code', '1-BOX-DVN')->first() ?? ProductBundle::create([
            'code' => 'BUN-T',
            'name' => '1 Box DVN Test',
            'selling_price' => 999000,
            'cogs_price' => 481000,
            'junior_dealer_cogs' => 511000,
            'entry_dealer_cogs' => 481000,
            'total_box' => 1,
            'is_active' => true,
        ]);
        $courier = Courier::first() ?? Courier::create(['code' => 'JNT', 'name' => 'J&T', 'is_active' => true]);
        $payment = PaymentMethod::first() ?? PaymentMethod::create(['code' => 'COD', 'name' => 'COD', 'fee_percent' => 0.03, 'tax_on_fee_percent' => 0.11, 'is_active' => true]);

        // Input budget harian 2 pengiklan berbeda pada tanggal yang sama (PPN default 1%)
        $this->actingAs($owner)->post('/ads/daily-analysis/batch', [
            'entries' => [
                [
                    'team_id' => $team->id,
                    'advertiser_user_id' => $adv1->id,
                    'metric_date' => '2026-11-25',
                    'ad_platform_id' => null,
                    'spend_before_tax' => 1300000,
                    'tax_percent' => 1,
                    'total_chats' => 40,
                ],
                [
                    'team_id' => $team->id,
                    'advertiser_user_id' => $adv2->id,
                    'metric_date' => '2026-11-25',
                    'ad_platform_id' => null,
                    'spend_before_tax' => 500000,
                    'tax_percent' => 1,
                    'total_chats' => 20,
                ],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('ad_daily_metrics', [
            'team_id' => $team->id,
            'advertiser_user_id' => $adv1->id,
            'metric_date' => '2026-11-25',
            'spend_before_tax' => 1300000,
            'tax_amount' => 13000,
            'total_spend_with_tax' => 1313000,
        ]);
        $this->assertDatabaseHas('ad_daily_metrics', [
            'team_id' => $team->id,
            'advertiser_user_id' => $adv2->id,
            'metric_date' => '2026-11-25',
            'spend_before_tax' => 500000,
            'tax_amount' => 5000,
            'total_spend_with_tax' => 505000,
        ]);

        // Input order: Ketua Tim -> Entry Dealer, Advertiser (Modal Tim / bukan JD) -> Entry Dealer
        $this->actingAs($owner)->post('/orders/batch-store', [
            'orders' => [
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-25',
                    'customer_name' => 'Customer Ketua Tim',
                    'customer_phone' => '081211112222',
                    'advertiser_user_id' => $adv1->id,
                    'cs_user_id' => $cs->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $payment->id,
                    'shipping_cost' => 15000,
                    'shipping_status' => 'terkirim',
                ],
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-25',
                    'customer_name' => 'Customer Advertiser',
                    'customer_phone' => '081233334444',
                    'advertiser_user_id' => $adv2->id,
                    'cs_user_id' => $adv2->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $payment->id,
                    'shipping_cost' => 15000,
                    'shipping_status' => 'terkirim',
                ],
            ],
        ])->assertRedirect('/orders');

        $this->assertDatabaseHas('orders', [
            'advertiser_user_id' => $adv1->id,
            'cs_user_id' => $cs->id,
            'cogs_tier' => 'entry_dealer',
            'cogs_total' => (float) $bundle->entry_dealer_cogs,
        ]);
        $this->assertDatabaseHas('orders', [
            'advertiser_user_id' => $adv2->id,
            'cs_user_id' => $adv2->id,
            'cogs_tier' => 'entry_dealer',
            'cogs_total' => (float) $bundle->entry_dealer_cogs,
        ]);

        // Verifikasi menu Input Budget Iklan Harian menampilkan penjualan, profit & margin produk per advertiser pada detail
        $dailyRes = $this->actingAs($owner)->get('/ads/daily-analysis?start_date=2026-11-25&end_date=2026-11-25');
        $dailyRes->assertStatus(200);
        $dailyRes->assertInertia(fn ($page) => $page
            ->component('Ads/DailyAnalysis')
            ->has('metrics.0.sales_summary.gross_revenue')
            ->has('metrics.0.sales_summary.product_margin_percent')
            ->has('metrics.0.sales_detail.product_breakdown')
            ->has('metrics.0.sales_detail.orders')
            ->has('advertiserStats.0.cs_breakdown')
        );
    }

    public function test_products_catalog_renders_produkv2_with_dealer_tiers(): void
    {
        $this->seed([\Database\Seeders\MasterDataSeeder::class]);
        $owner = User::where('global_role', 'owner')->first() ?? User::factory()->create(['global_role' => 'owner']);

        $response = $this->actingAs($owner)->get('/products');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Products/Index')
            ->has('bundles')
            ->has('bundles.0.junior_dealer_cogs')
            ->has('bundles.0.entry_dealer_cogs')
        );
    }

    public function test_entry_dealer_for_team_leader_and_advertiser_while_junior_dealer_for_jd(): void
    {
        $this->seed([
            \Database\Seeders\MasterDataSeeder::class,
            \Database\Seeders\UserAndTeamSeeder::class,
        ]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->with('activeMembers')->firstOrFail();
        $leader = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $advertiser = User::where('email', 'adv-nabila@gmail.com')->firstOrFail();
        $juniorDealer = $team->activeMembers->first(fn ($m) => (bool) ($m->pivot?->is_junior_dealer ?? false));
        $this->assertNotNull($juniorDealer, 'Seeder harus menyediakan minimal satu anggota Junior Dealer (Modal Sendiri).');

        $cs = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $bundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $payment = PaymentMethod::where('code', 'COD')->firstOrFail();

        $calculator = new OrderFinancialCalculator();

        // 1. Ketua Tim -> Entry Dealer (481.000, modal tim/dealer)
        $leaderRes = $calculator->resolveBundleCogs($bundle, $team, $leader->id);
        $this->assertEquals('entry_dealer', $leaderRes['tier']);
        $this->assertEquals(481000.00, $leaderRes['cogs']);

        // 2. Advertiser Biasa (Modal Tim / Dealer, bukan JD) -> Entry Dealer (481.000, tidak setara JD)
        $advRes = $calculator->resolveBundleCogs($bundle, $team, $advertiser->id);
        $this->assertEquals('entry_dealer', $advRes['tier']);
        $this->assertEquals(481000.00, $advRes['cogs']);

        // 3. Junior Dealer / JD (Modal Sendiri) -> Junior Dealer (511.000)
        $jdRes = $calculator->resolveBundleCogs($bundle, $team, $juniorDealer->id);
        $this->assertEquals('junior_dealer', $jdRes['tier']);
        $this->assertEquals(511000.00, $jdRes['cogs']);

        // 4. Verifikasi single POST /orders untuk Ketua Tim, Advertiser (Modal Tim), & Junior Dealer (Modal Sendiri)
        $this->actingAs($owner)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-25',
            'customer_name' => 'Single Order Ketua Tim',
            'customer_phone' => '081277770001',
            'cs_user_id' => $cs->id,
            'advertiser_user_id' => $leader->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $payment->id,
            'shipping_cost' => 20000,
            'shipping_status' => 'terkirim',
        ])->assertRedirect('/orders');

        $this->actingAs($owner)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-25',
            'customer_name' => 'Single Order Advertiser Modal Tim',
            'customer_phone' => '081277770002',
            'cs_user_id' => $cs->id,
            'advertiser_user_id' => $advertiser->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $payment->id,
            'shipping_cost' => 20000,
            'shipping_status' => 'terkirim',
        ])->assertRedirect('/orders');

        $this->actingAs($owner)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-25',
            'customer_name' => 'Single Order Junior Dealer',
            'customer_phone' => '081277770003',
            'cs_user_id' => $cs->id,
            'advertiser_user_id' => $juniorDealer->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $payment->id,
            'shipping_cost' => 20000,
            'shipping_status' => 'terkirim',
        ])->assertRedirect('/orders');

        $this->assertDatabaseHas('orders', [
            'advertiser_user_id' => $leader->id,
            'cogs_tier' => 'entry_dealer',
            'cogs_total' => 481000.00,
            'jd_payout_status' => 'belum_sampai',
        ]);

        $this->assertDatabaseHas('orders', [
            'advertiser_user_id' => $advertiser->id,
            'cogs_tier' => 'entry_dealer',
            'cogs_total' => 481000.00,
            'jd_payout_status' => 'belum_sampai',
        ]);

        $this->assertDatabaseHas('orders', [
            'advertiser_user_id' => $juniorDealer->id,
            'cogs_tier' => 'junior_dealer',
            'cogs_total' => 511000.00,
            'jd_payout_status' => 'siap_cair',
        ]);
    }

    public function test_orders_daily_grouping_crm_checklist_and_team_comparison_details(): void
    {
        if (\App\Models\User::query()->doesntExist()) {
            $this->seed();
        }

        $actor = \App\Models\User::query()->where('global_role', 'owner')->first()
            ?? \App\Models\User::query()->orderBy('id')->firstOrFail();
        $order = \App\Models\Order::query()->whereHas('checklist')->latest('id')->firstOrFail();

        $this->actingAs($actor)
            ->get('/performance/teams')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Performance/TeamsComparison')
                ->has('advertisers.0.cs_details')
            );

        $this->actingAs($actor)
            ->get('/orders')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Orders/Index')
                ->where('activeTab', 'all')
                ->has('orders.data')
                ->has('dailyGroups.0.orders')
                ->has('dailyGroups.0.crm_counts.O')
            );

        foreach (['crm_order', 'crm_repeat', 'crm_fu', 'crm_fu_db'] as $field) {
            $this->actingAs($actor)
                ->patch("/orders/{$order->id}/checklist", [
                    'field' => $field,
                    'value' => true,
                ])
                ->assertRedirect();
        }

        $checklist = $order->checklist()->firstOrFail()->fresh();
        $this->assertNotNull($checklist->crm_order_at);
        $this->assertNotNull($checklist->crm_repeat_at);
        $this->assertNotNull($checklist->crm_fu_at);
        $this->assertNotNull($checklist->crm_fu_db_at);
    }

    public function test_automatic_cod_fee_333_percent_vs_transfer_zero_and_date_filters(): void
    {
        $this->seed([
            \Database\Seeders\MasterDataSeeder::class,
            \Database\Seeders\UserAndTeamSeeder::class,
        ]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $cs = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $bundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $cod = PaymentMethod::where('code', 'COD')->firstOrFail();
        $transfer = PaymentMethod::where('code', 'TRANSFER')->firstOrFail();

        // 1. Unit check: COD defaults to 3.33% of product price; TRANSFER is always 0
        $calculator = new OrderFinancialCalculator();
        $this->assertEquals(33266.70, $calculator->calculatePaymentFee(new PaymentMethod(['code' => 'COD']), 999000.00));
        $this->assertEquals(0.00, $calculator->calculatePaymentFee(new PaymentMethod(['code' => 'TRANSFER', 'fee_percent' => 0.03]), 999000.00));

        // 2. Single COD order -> 3.33% of selling price (999000 * 3.33% = 33266.70), independent of ongkir
        $this->actingAs($owner)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-25',
            'customer_name' => 'Pelanggan COD Auto',
            'customer_phone' => '081288880001',
            'cs_user_id' => $cs->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 25000,
            'shipping_status' => 'dalam_proses',
        ])->assertRedirect('/orders');

        $codOrder = \App\Models\Order::withoutGlobalScopes()->whereHas('customer', fn ($q) => $q->where('phone_normalized', '6281288880001'))->firstOrFail();
        $this->assertEquals(33266.70, (float) $codOrder->payment_fee_amount);

        // 3. Single TRANSFER order -> Rp 0 COD fee
        $this->actingAs($owner)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-25',
            'customer_name' => 'Pelanggan Transfer Free',
            'customer_phone' => '081288880002',
            'cs_user_id' => $cs->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $transfer->id,
            'shipping_cost' => 25000,
            'shipping_status' => 'terkirim',
        ])->assertRedirect('/orders');

        $transferOrder = \App\Models\Order::withoutGlobalScopes()->whereHas('customer', fn ($q) => $q->where('phone_normalized', '6281288880002'))->firstOrFail();
        $this->assertEquals(0.00, (float) $transferOrder->payment_fee_amount);

        // 4. Inline switch COD -> TRANSFER removes fee; TRANSFER -> COD applies 3.33%
        $this->actingAs($owner)->patch("/orders/{$codOrder->id}/payment-method", [
            'payment_method_id' => $transfer->id,
        ])->assertRedirect();
        $codOrder->refresh();
        $this->assertEquals(0.00, (float) $codOrder->payment_fee_amount);
        $this->assertEquals(0.00, (float) $codOrder->pending_payout_amount);

        $this->actingAs($owner)->patch("/orders/{$codOrder->id}/payment-method", [
            'payment_method_id' => $cod->id,
        ])->assertRedirect();
        $codOrder->refresh();
        $this->assertEquals(33266.70, (float) $codOrder->payment_fee_amount);

        // 5. Verify date range queries across all report endpoints
        $rangeQuery = 'start_date=2026-11-01&end_date=2026-11-25';
        $this->actingAs($owner)->get("/dashboard?{$rangeQuery}")->assertOk();
        $this->actingAs($owner)->get("/ads/daily-analysis?{$rangeQuery}")->assertOk();
        $this->actingAs($owner)->get("/performance/teams?{$rangeQuery}")->assertOk();
        $this->actingAs($owner)->get("/performance/members?{$rangeQuery}")->assertOk();
        $this->actingAs($owner)->get("/orders?{$rangeQuery}")->assertOk();
        $this->actingAs($owner)->get("/finance/cod-reconciliation?status=all&{$rangeQuery}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Finance/CodReconciliation')
                ->where('filters.start_date', '2026-11-01')
                ->where('filters.end_date', '2026-11-25')
            );
    }

    public function test_ai_order_import_9router_antigravity_and_customer_demographics_save(): void
    {
        $this->seed([
            \Database\Seeders\MasterDataSeeder::class,
            \Database\Seeders\UserAndTeamSeeder::class,
        ]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $aziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $bundleCoffiy = ProductBundle::where('code', '1-BOX-COFFIY')->firstOrFail();
        $jntCourier = Courier::where('code', 'jnt')->firstOrFail();
        $codPayment = PaymentMethod::where('code', 'COD')->firstOrFail();

        // 1. Page renders with default herbalcarebytasya.my.id 9Router config & Antigravity presets
        $this->actingAs($owner)
            ->get('/orders/ai-import')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Orders/AiImport')
                ->where('aiConfig.base_url', 'https://herbalcarebytasya.my.id/v1')
                ->has('aiConfig.curated_models.0.id')
            );

        // 2. Save custom 9Router API key & Antigravity IDE model (encrypted at rest)
        $this->actingAs($owner)
            ->postJson('/orders/ai-import/settings', [
                'base_url' => 'https://herbalcarebytasya.my.id',
                'default_model' => 'ag/claude-sonnet-4-5',
                'api_key' => 'sk-9router-secret-1234',
            ])
            ->assertOk()
            ->assertJsonPath('aiConfig.base_url', 'https://herbalcarebytasya.my.id/v1')
            ->assertJsonPath('aiConfig.default_model', 'ag/claude-sonnet-4-5')
            ->assertJsonPath('aiConfig.has_api_key', true);

        // 3. Mock 9Router /v1/models and /v1/chat/completions
        \Illuminate\Support\Facades\Http::fake([
            'https://herbalcarebytasya.my.id/v1/models' => \Illuminate\Support\Facades\Http::response([
                'data' => [
                    ['id' => 'ag/claude-sonnet-4-5', 'owned_by' => 'antigravity'],
                    ['id' => 'ag/gemini-2.5-flash', 'owned_by' => 'antigravity'],
                    ['id' => 'openai/gpt-4o-mini', 'owned_by' => 'openai'],
                ],
            ], 200),
            'https://herbalcarebytasya.my.id/v1/chat/completions' => \Illuminate\Support\Facades\Http::response([
                'id' => 'chatcmpl-test',
                'model' => 'ag/claude-sonnet-4-5',
                'choices' => [
                    [
                        'message' => [
                            'content' => "```json\n" . json_encode([
                                'orders' => [
                                    [
                                        'advertiser_hint' => 'AZIZ',
                                        'cs_hint' => 'Viona',
                                        'closing_type' => 'O',
                                        'lead_source_code' => '9319',
                                        'order_date' => '2026-11-25',
                                        'customer_name' => 'Sengko Sasuki',
                                        'customer_age' => 45,
                                        'customer_phone' => '082351950042',
                                        'customer_address' => 'Jl. Ongko Juru, RT 01',
                                        'customer_subdistrict' => 'Kahayan Tengah',
                                        'customer_city' => 'Kabupaten Pulang Pisau',
                                        'customer_province' => 'Kalimantan Tengah',
                                        'customer_postal_code' => '74861',
                                        'shipping_notes' => 'TELEPON DULU SEBELUM DI ANTAR',
                                        'product_text' => '1 Box Coffiy',
                                        'product_bundle_id' => $bundleCoffiy->id,
                                        'courier_text' => 'J&T EXPRESS',
                                        'courier_id' => $jntCourier->id,
                                        'payment_text' => 'COD',
                                        'payment_method_id' => $codPayment->id,
                                        'shipping_cost' => 57000,
                                        'total_price_text' => 659000,
                                    ],
                                ],
                            ]) . "\n```",
                        ],
                    ],
                ],
            ], 200),
        ]);

        $modelsRes = $this->actingAs($owner)
            ->postJson('/orders/ai-import/models')
            ->assertOk()
            ->assertJsonPath('ok', true);
        $this->assertTrue($modelsRes->json('models.0.is_antigravity'));

        $rawWhatsApp = <<<TXT
INPUT KE ID AZIZ

✨Nama : Sengko Sasuki
✨Usia : 45 tahun
✨Alamat lengkap : Jl. Ongko Juru, RT 01

TELEPON DULU SEBELUM DI ANTAR
✨Kecamatan: Kahayan Tengah
✨Kabupaten/Kota : Kabupaten Pulang Pisau
✨Provinsi : Kalimantan Tengah
✨Kode Pos : 74861
✨No HP : 082351950042
✨Transfer bank : COD
✨Pesanan: 1 Box Coffiy ☕️

J&T EXPRESS COD FREE ONGKIR Rp57.000

Total Rp659.000

Viona

(O) 9319
25 November 2026
TXT;

        // 4. Test deterministic local parser on the exact format
        $localParseRes = $this->actingAs($owner)
            ->postJson('/orders/ai-import/parse', [
                'raw_text' => $rawWhatsApp,
                'mode' => 'local',
                'default_cs_user_id' => $csViona->id,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('source', 'local_parser')
            ->assertJsonPath('orders.0.customer_name', 'Sengko Sasuki')
            ->assertJsonPath('orders.0.customer_age', 45)
            ->assertJsonPath('orders.0.customer_phone', '082351950042')
            ->assertJsonPath('orders.0.customer_subdistrict', 'Kahayan Tengah')
            ->assertJsonPath('orders.0.customer_city', 'Kabupaten Pulang Pisau')
            ->assertJsonPath('orders.0.customer_province', 'Kalimantan Tengah')
            ->assertJsonPath('orders.0.customer_postal_code', '74861')
            ->assertJsonPath('orders.0.shipping_notes', 'TELEPON DULU SEBELUM DI ANTAR')
            ->assertJsonPath('orders.0.closing_type', 'O')
            ->assertJsonPath('orders.0.lead_source_code', '9319')
            ->assertJsonPath('orders.0.order_date', '2026-11-25')
            ->assertJsonPath('orders.0.advertiser_user_id', $aziz->id)
            ->assertJsonPath('orders.0.product_bundle_id', $bundleCoffiy->id)
            ->assertJsonPath('orders.0.courier_id', $jntCourier->id)
            ->assertJsonPath('orders.0.payment_method_id', $codPayment->id)
            ->assertJsonPath('orders.0.shipping_cost', 57000);

        // 5. Test AI mode using mocked 9Router with Antigravity model
        $aiParseRes = $this->actingAs($owner)
            ->postJson('/orders/ai-import/parse', [
                'raw_text' => $rawWhatsApp,
                'mode' => 'ai',
                'model' => 'ag/claude-sonnet-4-5',
                'default_cs_user_id' => $csViona->id,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('source', '9router_ai')
            ->assertJsonPath('model_used', 'ag/claude-sonnet-4-5');

        $parsedRow = $aiParseRes->json('orders.0');

        // 6. Save parsed order via batch-store -> verifies demographics, shipping_notes, Entry Dealer COGS & 3.33% COD fee
        $this->actingAs($owner)
            ->post('/orders/batch-store', [
                'orders' => [$parsedRow],
            ])
            ->assertRedirect('/orders');

        $this->assertDatabaseHas('customers', [
            'name' => 'Sengko Sasuki',
            'phone_normalized' => '6282351950042',
            'age' => 45,
            'subdistrict' => 'Kahayan Tengah',
            'city' => 'Kabupaten Pulang Pisau',
            'province' => 'Kalimantan Tengah',
            'postal_code' => '74861',
        ]);

        $this->assertDatabaseHas('orders', [
            'advertiser_user_id' => $aziz->id,
            'cs_user_id' => $csViona->id,
            'cogs_tier' => 'entry_dealer',
            'cogs_total' => 354000.00,
            'gross_revenue' => 659000.00,
            'shipping_cost' => 57000.00,
            'payment_fee_amount' => 21944.70, // 3.33% of 659000
            'closing_type' => 'O',
            'lead_source_code' => '9319',
            'shipping_notes' => 'TELEPON DULU SEBELUM DI ANTAR',
        ]);
    }

    public function test_advertiser_jd_portal_delivery_monitoring_and_payout_tf_workflow(): void
    {
        $this->seed([
            \Database\Seeders\MasterDataSeeder::class,
            \Database\Seeders\UserAndTeamSeeder::class,
        ]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $azizLeader = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $jdMela = User::where('email', 'adv-mela@gmail.com')->firstOrFail(); // Junior Dealer (JD - Modal Sendiri)
        $csDinda = User::where('email', 'cs-dinda@gmail.com')->firstOrFail(); // CS Khusus Mela
        $advNabila = User::where('email', 'adv-nabila@gmail.com')->firstOrFail(); // Advertiser Biasa (Modal Tim - CS Mandiri)
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $bundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $payment = PaymentMethod::where('code', 'TRANSFER')->firstOrFail();

        // 1. Seed JD ad spend (modal sendiri) on 2026-11-26
        $this->actingAs($owner)->post('/ads/daily-analysis/batch', [
            'entries' => [
                [
                    'team_id' => $team->id,
                    'advertiser_user_id' => $jdMela->id,
                    'metric_date' => '2026-11-26',
                    'spend_before_tax' => 500000,
                    'tax_percent' => 1,
                    'total_chats' => 25,
                ],
            ],
        ])->assertRedirect();

        // 2. Create 2 orders for JD Mela (CS Dinda), 1 delivered order for Advertiser Nabila (non-JD, CS Mandiri), and 1 delivered order for Ketua Tim Aziz (CS Viona)
        $this->actingAs($owner)->post('/orders/batch-store', [
            'orders' => [
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-26',
                    'customer_name' => 'JD Order Proses',
                    'customer_phone' => '081311110001',
                    'advertiser_user_id' => $jdMela->id,
                    'cs_user_id' => $csDinda->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $payment->id,
                    'shipping_cost' => 20000,
                    'shipping_status' => 'dalam_proses',
                ],
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-26',
                    'customer_name' => 'JD Order Terkirim',
                    'customer_phone' => '081311110002',
                    'advertiser_user_id' => $jdMela->id,
                    'cs_user_id' => $csDinda->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $payment->id,
                    'shipping_cost' => 20000,
                    'shipping_status' => 'terkirim',
                ],
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-26',
                    'customer_name' => 'Advertiser Biasa Order Terkirim',
                    'customer_phone' => '081311110004',
                    'advertiser_user_id' => $advNabila->id,
                    'cs_user_id' => $advNabila->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $payment->id,
                    'shipping_cost' => 20000,
                    'shipping_status' => 'terkirim',
                ],
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-26',
                    'customer_name' => 'Ketua Tim Order Terkirim',
                    'customer_phone' => '081311110003',
                    'advertiser_user_id' => $azizLeader->id,
                    'cs_user_id' => $csViona->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $payment->id,
                    'shipping_cost' => 20000,
                    'shipping_status' => 'terkirim',
                ],
            ],
        ])->assertRedirect('/orders');

        $undeliveredOrder = \App\Models\Order::withoutGlobalScopes()
            ->whereHas('customer', fn ($q) => $q->where('phone_normalized', '6281311110001'))
            ->firstOrFail();
        $deliveredOrder = \App\Models\Order::withoutGlobalScopes()
            ->whereHas('customer', fn ($q) => $q->where('phone_normalized', '6281311110002'))
            ->firstOrFail();
        $advDeliveredOrder = \App\Models\Order::withoutGlobalScopes()
            ->whereHas('customer', fn ($q) => $q->where('phone_normalized', '6281311110004'))
            ->firstOrFail();
        $leaderOrder = \App\Models\Order::withoutGlobalScopes()
            ->whereHas('customer', fn ($q) => $q->where('phone_normalized', '6281311110003'))
            ->firstOrFail();

        // Verify JD-only disbursement eligibility on creation:
        // - JD undelivered          -> 'belum_sampai'
        // - JD delivered            -> automatically 'siap_cair' (Bisa Dicairkan)
        // - Advertiser delivered    -> 'belum_sampai' (TIDAK bisa cairkan duit)
        // - Ketua Tim delivered     -> 'belum_sampai'
        $this->assertEquals('belum_sampai', $undeliveredOrder->jd_payout_status);
        $this->assertEquals('siap_cair', $deliveredOrder->jd_payout_status);
        $this->assertNotNull($deliveredOrder->jd_eligible_at);
        $this->assertEquals('belum_sampai', $advDeliveredOrder->jd_payout_status);
        $this->assertNull($advDeliveredOrder->jd_eligible_at);
        $this->assertEquals('belum_sampai', $leaderOrder->jd_payout_status);

        // 3. Portal JD & Advertiser monitors JD (Mela) + Advertiser (Nabila), excludes Ketua Tim (Aziz),
        //    and gives siap_cair_count = 0 for Advertiser (Nabila).
        $portalRes = $this->actingAs($jdMela)
            ->get('/advertiser-jd?start_date=2026-11-01&end_date=2026-11-30')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('AdvertiserJd/Index')
                ->has('advertiserSummaries.0.delivered_orders')
                ->has('advertiserSummaries.0.ad_spend')
                ->has('orders.data')
                ->has('payoutLogs')
            );

        $advSummaries = collect($portalRes->original->getData()['page']['props']['advertiserSummaries']);
        $advIdsInPortal = $advSummaries->pluck('advertiser_id')->all();
        $this->assertContains($jdMela->id, $advIdsInPortal);
        $this->assertContains($advNabila->id, $advIdsInPortal);
        $this->assertNotContains($azizLeader->id, $advIdsInPortal);
        $nabilaSummary = $advSummaries->firstWhere('advertiser_id', $advNabila->id);
        $this->assertFalse($nabilaSummary['is_junior_dealer']);
        $this->assertEquals(0, $nabilaSummary['siap_cair_count']);
        $this->assertEquals(0.0, (float) $nabilaSummary['siap_cair_profit']);

        // 4. Undelivered JD order, Advertiser (non-JD) delivered order, and Ketua Tim order CANNOT be marked Sudah TF / Cair
        $this->actingAs($owner)
            ->post('/advertiser-jd/mark-transferred', [
                'order_ids' => [$undeliveredOrder->id],
                'transfer_reference' => 'SHOULD-FAIL',
            ])
            ->assertSessionHasErrors('order_ids');

        $this->actingAs($owner)
            ->post('/advertiser-jd/mark-transferred', [
                'order_ids' => [$advDeliveredOrder->id],
                'transfer_reference' => 'SHOULD-FAIL-NON-JD',
            ])
            ->assertSessionHasErrors('order_ids');

        $this->actingAs($owner)
            ->post('/advertiser-jd/mark-transferred', [
                'order_ids' => [$leaderOrder->id],
                'transfer_reference' => 'SHOULD-FAIL-LEADER',
            ])
            ->assertSessionHasErrors('order_ids');

        // 5. Updating undelivered JD order to 'terkirim' automatically transitions it to 'siap_cair' (Bisa Dicairkan)
        $this->actingAs($azizLeader)
            ->patch("/orders/{$undeliveredOrder->id}/status", ['shipping_status' => 'terkirim'])
            ->assertRedirect();
        $undeliveredOrder->refresh();
        $this->assertEquals('siap_cair', $undeliveredOrder->jd_payout_status);
        $this->assertNotNull($undeliveredOrder->jd_eligible_at);

        // Changing it back to 'return' reverts it back to 'belum_sampai'
        $this->actingAs($azizLeader)
            ->patch("/orders/{$undeliveredOrder->id}/status", ['shipping_status' => 'return'])
            ->assertRedirect();
        $undeliveredOrder->refresh();
        $this->assertEquals('belum_sampai', $undeliveredOrder->jd_payout_status);

        // Kelola Tim toggle: setting Nabila -> JD enables siap_cair on her delivered order; reverting disables it
        $this->actingAs($owner)
            ->patch("/teams/{$team->id}/members/{$advNabila->id}/toggle-jd", ['is_junior_dealer' => true])
            ->assertRedirect();
        $advDeliveredOrder->refresh();
        $this->assertEquals('siap_cair', $advDeliveredOrder->jd_payout_status);

        $this->actingAs($owner)
            ->patch("/teams/{$team->id}/members/{$advNabila->id}/toggle-jd", ['is_junior_dealer' => false])
            ->assertRedirect();
        $advDeliveredOrder->refresh();
        $this->assertEquals('belum_sampai', $advDeliveredOrder->jd_payout_status);

        // Regular JD user CANNOT mark Sudah Dicairkan themselves
        $this->actingAs($jdMela)
            ->post('/advertiser-jd/mark-transferred', [
                'order_ids' => [$deliveredOrder->id],
                'transfer_reference' => 'FAKE-TF',
            ])
            ->assertForbidden();

        // Owner/Leader directly clicks Tandai Cair on delivered JD order (no Minta Cair step, comm via WA)
        $this->actingAs($owner)
            ->post('/advertiser-jd/mark-transferred', [
                'order_ids' => [$deliveredOrder->id],
                'transfer_reference' => 'TRF-BCA-2611-999',
                'notes' => 'Konfirmasi via WhatsApp',
            ])
            ->assertRedirect();

        $deliveredOrder->refresh();
        $this->assertEquals('sudah_tf', $deliveredOrder->jd_payout_status);
        $this->assertEquals('TRF-BCA-2611-999', $deliveredOrder->jd_transfer_reference);
        $this->assertNotNull($deliveredOrder->jd_transferred_at);
        $this->assertNotNull($deliveredOrder->jd_payout_request_id);

        $payoutLog = \App\Models\JdPayoutRequest::withoutGlobalScopes()->findOrFail($deliveredOrder->jd_payout_request_id);
        $this->assertEquals('transferred', $payoutLog->status);
        $this->assertEquals('TRF-BCA-2611-999', $payoutLog->transfer_reference);
        $this->assertEquals(505000.00, (float) $payoutLog->ad_spend_reference);

        // 6. Verify Menu Order (/orders) supports BOTH tabs (Rekap Harian vs Semua Daftar Order) & shows Sudah Dicairkan for JD
        $this->actingAs($owner)
            ->get('/orders?start_date=2026-11-26&end_date=2026-11-26&payout_status=sudah_tf&tab=all')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Orders/Index')
                ->where('activeTab', 'all')
                ->where('stats.jdDisbursedCount', 1)
                ->where('dailyGroups.0.jd_disbursed_count', 1)
                ->where('orders.data.0.jd_payout_status', 'sudah_tf')
                ->where('orders.data.0.advertiser_is_jd', true)
                ->where('orders.data.0.jd_transfer_reference', 'TRF-BCA-2611-999')
            );
    }

    public function test_order_updates_sync_across_menus_and_total_box_is_rounded_cleanly(): void
    {
        $this->seed([
            \Database\Seeders\MasterDataSeeder::class,
            \Database\Seeders\UserAndTeamSeeder::class,
        ]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $jd = User::where('email', 'adv-nabila@gmail.com')->firstOrFail();
        $cs = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $bundle1Sc = ProductBundle::where('code', '1-SC-COFFIY')->firstOrFail(); // 0.10 box
        $bundle2Sc = ProductBundle::where('code', '2-SC-COFFIY')->firstOrFail(); // 0.20 box
        $courier = Courier::firstOrFail();
        $cod = PaymentMethod::where('code', 'COD')->firstOrFail();
        $transfer = PaymentMethod::where('code', 'TRANSFER')->firstOrFail();

        // Float noise test: 0.10 + 0.20 in IEEE-754 float = 0.30000000000000004 without rounding
        $this->actingAs($owner)->post('/orders/batch-store', [
            'orders' => [
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-10-15',
                    'customer_name' => 'Float Test 1',
                    'customer_phone' => '081200009001',
                    'advertiser_user_id' => $jd->id,
                    'cs_user_id' => $cs->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle1Sc->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $cod->id,
                    'shipping_cost' => 10000,
                    'shipping_status' => 'dalam_proses',
                ],
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-10-15',
                    'customer_name' => 'Float Test 2',
                    'customer_phone' => '081200009002',
                    'advertiser_user_id' => $jd->id,
                    'cs_user_id' => $cs->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle2Sc->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $cod->id,
                    'shipping_cost' => 10000,
                    'shipping_status' => 'dalam_proses',
                ],
            ],
        ])->assertRedirect('/orders');

        // Verify exact rounded total_box (0.3, NOT 0.30000000000000004) across all menus
        $this->actingAs($owner)->get('/orders?start_date=2026-10-15&end_date=2026-10-15')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('stats.totalBox', fn ($val) => abs((float) $val - 0.3) < 0.0001 && strlen((string) $val) <= 5)
                ->where('dailyGroups.0.total_box', fn ($val) => abs((float) $val - 0.3) < 0.0001 && strlen((string) $val) <= 5)
            );

        $this->actingAs($owner)->get('/advertiser-jd?start_date=2026-10-15&end_date=2026-10-15')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.totalBox', fn ($val) => abs((float) $val - 0.3) < 0.0001 && strlen((string) $val) <= 5)
            );

        // Switching payment method on Daftar Order from COD -> TRANSFER automatically updates Rekon COD & snapshot & Portal JD
        $order1 = \App\Models\Order::withoutGlobalScopes()
            ->whereHas('customer', fn ($q) => $q->where('phone_normalized', '6281200009001'))
            ->firstOrFail();

        $this->actingAs($owner)
            ->patch("/orders/{$order1->id}/payment-method", ['payment_method_id' => $transfer->id])
            ->assertRedirect();

        $order1->refresh();
        $this->assertEquals(0.00, (float) $order1->payment_fee_amount);
        $this->assertEquals(0.00, (float) $order1->pending_payout_amount);

        // Verify Rekon COD now only sees order2 (COD) and excludes order1 (TRANSFER)
        $rekonRes = $this->actingAs($owner)->get('/finance/cod-reconciliation?status=unreconciled&start_date=2026-10-15&end_date=2026-10-15');
        $rekonRes->assertOk()->assertInertia(fn ($page) => $page
            ->where('stats.totalOrders', 1)
        );

        // Updating shipping status to 'return' on order2 on Daftar Order excludes its box from all totals & Rekon COD
        $order2 = \App\Models\Order::withoutGlobalScopes()
            ->whereHas('customer', fn ($q) => $q->where('phone_normalized', '6281200009002'))
            ->firstOrFail();

        $this->actingAs($owner)
            ->patch("/orders/{$order2->id}/status", ['shipping_status' => 'return'])
            ->assertRedirect();

        $this->actingAs($owner)->get('/orders?start_date=2026-10-15&end_date=2026-10-15')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('stats.totalBox', fn ($val) => abs((float) $val - 0.1) < 0.0001)
            );

        $this->actingAs($owner)->get('/finance/cod-reconciliation?status=unreconciled&start_date=2026-10-15&end_date=2026-10-15')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('stats.totalOrders', 0)
            );
    }

    public function test_operational_expenses_routes_removed_and_unified_order_input_pages_render(): void
    {
        $owner = User::where('global_role', 'owner')->first() ?? User::factory()->create(['global_role' => 'owner']);

        $this->assertFalse(\Illuminate\Support\Facades\Route::has('finance.expenses'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('finance.expenses.store'));

        $this->actingAs($owner)->get('/finance/expenses')->assertNotFound();
        $this->actingAs($owner)->post('/finance/expenses', [])->assertNotFound();

        $this->actingAs($owner)->get('/orders/ai-import')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Orders/AiImport'));

        $this->actingAs($owner)->get('/orders/batch-create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Orders/BatchCreate'));

        $this->actingAs($owner)->get('/orders/create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Orders/Create'));
    }

    public function test_real_november_2026_seeder_loads_195_excel_orders_and_exact_team_roles(): void
    {
        $this->seed();

        $orders = \App\Models\Order::withoutGlobalScopes()->get();
        $this->assertCount(195, $orders);
        $this->assertTrue($orders->every(fn ($o) => $o->cogs_tier === 'entry_dealer'));
        $this->assertSame('2026-11-01', $orders->min('order_date')->toDateString());
        $this->assertSame('2026-11-21', $orders->max('order_date')->toDateString());

        $team = Team::where('code', 'TIM-AZIZ')->with('activeMembers')->firstOrFail();
        $activeSharedCsNames = $team->activeMembers
            ->filter(fn ($m) => !$m->pivot->is_advertiser && $m->pivot->handling_mode === 'shared_cs')
            ->pluck('name')
            ->sort()
            ->values()
            ->all();
        $this->assertSame(['Via', 'Viona', 'Yolan'], $activeSharedCsNames);

        $mela = $team->activeMembers->firstWhere('email', 'adv-mela@gmail.com');
        $this->assertNotNull($mela);
        $this->assertTrue((bool) $mela->pivot->is_junior_dealer);
        $this->assertFalse((bool) $mela->pivot->is_cs);
        $this->assertSame('dedicated_cs', $mela->pivot->handling_mode);

        $dinda = $team->activeMembers->firstWhere('email', 'cs-dinda@gmail.com');
        $this->assertNotNull($dinda);
        $this->assertTrue((bool) $dinda->pivot->is_cs);
        $this->assertSame('dedicated_cs', $dinda->pivot->handling_mode);

        foreach (['adv-nabila@gmail.com', 'adv-raden@gmail.com', 'adv-ibra@gmail.com', 'adv-lembayung@gmail.com'] as $advEmail) {
            $adv = $team->activeMembers->firstWhere('email', $advEmail);
            $this->assertNotNull($adv, "Advertiser {$advEmail} wajib aktif.");
            $this->assertTrue((bool) $adv->pivot->is_advertiser);
            $this->assertFalse((bool) $adv->pivot->is_junior_dealer);
            $this->assertTrue((bool) $adv->pivot->is_cs);
            $this->assertSame('self_cs', $adv->pivot->handling_mode);
        }

        $owner = User::where('global_role', 'owner')->firstOrFail();
        foreach (['/dashboard', '/orders', '/ads/daily-analysis', '/finance/cod-reconciliation', '/advertiser-jd', '/performance/teams', '/performance/members', '/teams'] as $url) {
            $this->actingAs($owner)->get($url)->assertOk();
        }
    }
}

