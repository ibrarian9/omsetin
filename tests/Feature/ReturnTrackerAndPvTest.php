<?php

namespace Tests\Feature;

use App\Models\AdDailyMetric;
use App\Models\Courier;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\ReturnShipment;
use App\Models\Team;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\OrderFinancialCalculator;
use App\Services\ProfitLossService;
use App\Services\TeamPerformanceService;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\ReportAkuntanAzizTerbaruSeeder;
use Database\Seeders\TrackerReturnAzizTeamSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReturnTrackerAndPvTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_catalog_populates_pv_for_all_products_and_bundles_and_supports_fallback_calculation(): void
    {
        $this->seed([MasterDataSeeder::class]);

        // Base SKUs have exact PV from Produkv2
        $this->assertSame(265, (int) Product::where('sku', 'DVN-BOX')->value('pv'));
        $this->assertSame(260, (int) Product::where('sku', 'SGLOW-BOX')->value('pv'));
        $this->assertSame(260, (int) Product::where('sku', 'NOVIA-BOX')->value('pv'));
        $this->assertSame(199, (int) Product::where('sku', 'EROJAN-BOX')->value('pv'));
        $this->assertSame(171, (int) Product::where('sku', 'COFFIY-BOX')->value('pv'));
        $this->assertSame(93, (int) Product::where('sku', 'COFFIY-5S')->value('pv'));
        $this->assertSame(26, (int) Product::where('sku', 'COFFIY-1S')->value('pv'));
        $this->assertSame(167, (int) Product::where('sku', 'BIOLINGZHI-BTL')->value('pv'));

        // Zero active bundles should have null or zero PV
        $this->assertSame(0, ProductBundle::where('is_active', true)->where(function ($q) {
            $q->whereNull('pv')->orWhere('pv', '<=', 0);
        })->count());

        // Dynamic component PV fallback when a custom bundle has pv = null
        $dvn = Product::where('sku', 'DVN-BOX')->firstOrFail();
        $novia = Product::where('sku', 'NOVIA-BOX')->firstOrFail();
        $customBundle = ProductBundle::create([
            'code' => 'CUSTOM-TEST-PV',
            'name' => 'Custom 2 DVN + 1 Novia',
            'selling_price' => 2900000,
            'cogs_price' => 1400000,
            'junior_dealer_cogs' => 1500000,
            'entry_dealer_cogs' => 1400000,
            'total_box' => 3.00,
            'pv' => null,
            'is_active' => true,
        ]);
        ProductBundleItem::create(['product_bundle_id' => $customBundle->id, 'product_id' => $dvn->id, 'qty' => 2]);
        ProductBundleItem::create(['product_bundle_id' => $customBundle->id, 'product_id' => $novia->id, 'qty' => 1]);

        $calculator = app(OrderFinancialCalculator::class);
        $this->assertSame((265 * 2) + 260, $calculator->resolveBundlePv($customBundle));
    }

    public function test_order_creation_and_seller_scorecard_compute_pv_per_product_and_per_seller(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('email', 'owner@gmail.com')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $aziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $viona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $yolan = User::where('email', 'cs-yolan@gmail.com')->firstOrFail();
        $jne = Courier::where('code', 'jne')->firstOrFail();
        $cod = PaymentMethod::where('code', 'COD')->firstOrFail();

        $bundleDvn1 = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail(); // 265 PV
        $bundleDvn2 = ProductBundle::where('code', '2-BOX-DVN')->firstOrFail(); // 530 PV
        $bundleNovia1 = ProductBundle::where('code', '1-BOX-NOVIA')->firstOrFail(); // 260 PV

        // 1. Viona closes 1 Box DVN (terkirim -> 265 PV) + 1 Box Novia (return -> excluded from active PV)
        $this->actingAs($owner)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-12-10',
            'cs_user_id' => $viona->id,
            'advertiser_user_id' => $aziz->id,
            'customer_name' => 'Cust Viona Terkirim',
            'customer_phone' => '081234560001',
            'product_bundle_id' => $bundleDvn1->id,
            'courier_id' => $jne->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 25000,
            'shipping_status' => 'terkirim',
            'closing_type' => 'O',
        ])->assertRedirect();

        $this->actingAs($owner)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-12-10',
            'cs_user_id' => $viona->id,
            'advertiser_user_id' => $aziz->id,
            'customer_name' => 'Cust Viona Return',
            'customer_phone' => '081234560002',
            'product_bundle_id' => $bundleNovia1->id,
            'courier_id' => $jne->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 20000,
            'shipping_status' => 'return',
            'closing_type' => 'F',
        ])->assertRedirect();

        // 2. Yolan closes 2 Box DVN (dalam_proses -> 530 PV)
        $this->actingAs($owner)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-12-10',
            'cs_user_id' => $yolan->id,
            'advertiser_user_id' => $aziz->id,
            'customer_name' => 'Cust Yolan Proses',
            'customer_phone' => '081234560003',
            'product_bundle_id' => $bundleDvn2->id,
            'courier_id' => $jne->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 30000,
            'shipping_status' => 'dalam_proses',
            'closing_type' => 'R',
        ])->assertRedirect();

        $perf = app(TeamPerformanceService::class);
        $csScorecard = collect($perf->getMembersScorecard($team->id, '2026-12-10', '2026-12-10'))->keyBy('user_id');
        $advScorecard = collect($perf->getAdvertisersScorecard($team->id, '2026-12-10', '2026-12-10'))->keyBy('user_id');

        // Viona: active PV = 265 (return 260 excluded from active, recorded in return_pv)
        $this->assertSame(265, $csScorecard[$viona->id]['total_pv']);
        $this->assertSame(265, $csScorecard[$viona->id]['delivered_pv']);
        $this->assertSame(0, $csScorecard[$viona->id]['in_process_pv']);
        $this->assertSame(260, $csScorecard[$viona->id]['return_pv']);
        $this->assertSame('1 Box DVN', $csScorecard[$viona->id]['pv_by_product'][0]['label']);
        $this->assertSame(265, $csScorecard[$viona->id]['pv_by_product'][0]['total_pv']);

        // Yolan: active PV = 530 (in_process)
        $this->assertSame(530, $csScorecard[$yolan->id]['total_pv']);
        $this->assertSame(530, $csScorecard[$yolan->id]['in_process_pv']);

        // Advertiser Aziz: active PV = 265 + 530 = 795
        $this->assertSame(795, $advScorecard[$aziz->id]['total_pv']);
        $this->assertSame(265, $advScorecard[$aziz->id]['delivered_pv']);
        $this->assertSame(530, $advScorecard[$aziz->id]['in_process_pv']);
        $this->assertSame(260, $advScorecard[$aziz->id]['return_pv']);

        // ProfitLossService & AnalyticsService match exactly
        $plSummary = app(ProfitLossService::class)->getSummary($team->id, '2026-12-10', '2026-12-10');
        $this->assertSame(795, $plSummary['total_pv']);

        $analytics = app(AnalyticsService::class)->getProductsAndRegionsReport($team->id, '2026-12-10', '2026-12-10');
        $this->assertSame(795, $analytics['summary']['total_pv']);

        // Owner can also update PV in catalog
        $this->actingAs($owner)
            ->patch("/product-bundles/{$bundleDvn1->id}/pv", ['pv' => 270])
            ->assertRedirect();
        $this->assertSame(270, (int) $bundleDvn1->fresh()->pv);
    }

    public function test_report_akuntan_and_tracker_return_seeders_import_complete_real_datasets(): void
    {
        $this->seed([
            MasterDataSeeder::class,
            UserAndTeamSeeder::class,
            ReportAkuntanAzizTerbaruSeeder::class,
            TrackerReturnAzizTeamSeeder::class,
        ]);

        // 269 Nov + 80 Dec = 349 orders
        $this->assertSame(349, Order::withoutGlobalScopes()->count());
        $this->assertSame(269, Order::withoutGlobalScopes()->whereBetween('order_date', ['2026-11-01', '2026-11-30'])->count());
        $this->assertSame(80, Order::withoutGlobalScopes()->whereBetween('order_date', ['2026-12-01', '2026-12-31'])->count());

        // Every seeded order has positive PV calculated
        $this->assertSame(0, Order::withoutGlobalScopes()->where('total_pv', '<=', 0)->count());

        // 30 Nov + 13 Dec = 43 daily ad spend rows
        $this->assertSame(43, AdDailyMetric::withoutGlobalScopes()->count());

        // 24 return tracker rows matching Tracker_Return_Aziz_Team.xlsx (total 24.5 box, Rp 4.436.780 loss)
        $this->assertSame(24, ReturnShipment::withoutGlobalScopes()->count());
        $this->assertEquals(24.50, round((float) ReturnShipment::withoutGlobalScopes()->sum('total_box'), 2));
        $this->assertEquals(4436780.00, round((float) ReturnShipment::withoutGlobalScopes()->sum('profit_loss'), 2));

        // Verify linked orders for Via's return shipments (Sarinah & Lisa)
        $sarinahReturn = ReturnShipment::withoutGlobalScopes()->where('customer_name', 'Sarinah')->firstOrFail();
        $this->assertSame('0137222601440114', $sarinahReturn->tracking_number);
        $this->assertNotNull($sarinahReturn->order_id);

        // Verify sachet math: tomi = 0 box + 5 sachet = 0.50 box
        $tomiReturn = ReturnShipment::withoutGlobalScopes()->where('customer_name', 'tomi')->firstOrFail();
        $this->assertEquals(0.50, (float) $tomiReturn->total_box);
        $this->assertSame(5, (int) $tomiReturn->sachets);
        $this->assertEquals(134000.00, (float) $tomiReturn->profit_loss);

        // Verify Inertia page renders cleanly with full monthly recap
        $owner = User::where('email', 'owner@gmail.com')->firstOrFail();
        $this->actingAs($owner)
            ->get('/returns?year=2026')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Returns/Index')
                ->where('summary.total_cases', 24)
                ->where('summary.total_box', 24.5)
                ->where('summary.total_profit_loss', 4436780)
                ->where('recap.by_pic_box_totals.total', 24.5)
                ->where('recap.by_pic_loss_totals.total', 4436780)
            );
    }

    public function test_return_tracker_crud_inline_status_sync_from_orders_and_team_isolation(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('email', 'owner@gmail.com')->firstOrFail();
        $teamAziz = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csIlhamBerry = User::where('email', 'cs-ilham@gmail.com')->firstOrFail();
        $raden = User::where('email', 'adv-raden@gmail.com')->firstOrFail();
        $viona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $jne = Courier::where('code', 'jne')->firstOrFail();
        $cod = PaymentMethod::where('code', 'COD')->firstOrFail();
        $bundleCoffiy5s = ProductBundle::where('code', '5S-COFFIY')->firstOrFail();

        // 1. Create return manually (0 whole box + 3 sachets = 0.3 box, ongkir 50k + balik 55k = 105k, 10 days)
        $this->actingAs($owner)
            ->post('/returns', [
                'team_id' => $teamAziz->id,
                'order_ref' => 'TRD202612150001',
                'tracking_number' => 'JNE-RET-001',
                'order_date' => '2026-12-05',
                'return_reported_date' => '2026-12-15',
                'customer_name' => 'Budi Santoso',
                'product_label' => '5 sachet coffiy',
                'whole_boxes' => 0,
                'sachets' => 3,
                'pic_user_id' => $raden->id,
                'pic_name' => 'Raden',
                'division' => 'Advertiser',
                'closing_type' => 'O',
                'shipping_cost' => 50000,
                'return_shipping_cost' => 55000,
                'return_reason' => 'COD ditolak',
                'return_status' => 'proses_dikembalikan',
            ])
            ->assertRedirect();

        $record = ReturnShipment::withoutGlobalScopes()->where('tracking_number', 'JNE-RET-001')->firstOrFail();
        $this->assertEquals(0.30, (float) $record->total_box);
        $this->assertEquals(105000.00, (float) $record->profit_loss);
        $this->assertSame(10, (int) $record->days_to_return);

        // 2. Inline status update
        $this->actingAs($owner)
            ->patch("/returns/{$record->id}/status", ['return_status' => 'dikirim_rumah_aziz'])
            ->assertRedirect();
        $this->assertSame('dikirim_rumah_aziz', $record->fresh()->return_status);

        // 3. Cross-team member (Ilham in TIM-BERRY) cannot update or delete TIM-AZIZ return record
        $this->actingAs($csIlhamBerry)
            ->patch("/returns/{$record->id}/status", ['return_status' => 'selesai'])
            ->assertForbidden();
        $this->actingAs($csIlhamBerry)
            ->delete("/returns/{$record->id}")
            ->assertForbidden();

        // 4. Create a return Order in orders table, then sync 1-click into Tracker Return
        $this->actingAs($owner)->post('/orders', [
            'team_id' => $teamAziz->id,
            'order_date' => '2026-12-12',
            'cs_user_id' => $viona->id,
            'advertiser_user_id' => $raden->id,
            'customer_name' => 'Siti Retur Sync',
            'customer_phone' => '081234569988',
            'product_bundle_id' => $bundleCoffiy5s->id, // 0.50 box -> 0 whole + 5 sachets
            'courier_id' => $jne->id,
            'tracking_number' => 'JNE-SYNC-999',
            'payment_method_id' => $cod->id,
            'shipping_cost' => 45000,
            'shipping_status' => 'return',
            'closing_type' => 'F',
        ])->assertRedirect();

        $this->actingAs($owner)
            ->withSession(['active_team_id' => $teamAziz->id])
            ->post('/returns/sync-from-orders')
            ->assertRedirect();

        $synced = ReturnShipment::withoutGlobalScopes()->where('tracking_number', 'JNE-SYNC-999')->firstOrFail();
        $this->assertEquals(0.50, (float) $synced->total_box);
        $this->assertSame(5, (int) $synced->sachets);
        $this->assertEquals(90000.00, (float) $synced->profit_loss);
        $this->assertNotNull($synced->order_id);

        // 5. CSV export works and returns text/csv
        $this->actingAs($owner)
            ->get('/returns/export?year=2026')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // 6. Owner can delete
        $this->actingAs($owner)
            ->delete("/returns/{$record->id}")
            ->assertRedirect();
        $this->assertDatabaseMissing('return_shipments', ['id' => $record->id]);
    }

    public function test_return_tracker_ai_parse_xlsx_upload_and_batch_store_workflow(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('email', 'owner@gmail.com')->firstOrFail();
        $teamAziz = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $csIlhamBerry = User::where('email', 'cs-ilham@gmail.com')->firstOrFail();
        $viona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $raden = User::where('email', 'adv-raden@gmail.com')->firstOrFail();
        $jne = Courier::where('code', 'jne')->firstOrFail();
        $cod = PaymentMethod::where('code', 'COD')->firstOrFail();
        $bundleDvn1 = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();

        // Create an order so AI return parsing can auto-link by tracking number
        $this->actingAs($owner)->post('/orders', [
            'team_id' => $teamAziz->id,
            'order_date' => '2026-12-10',
            'cs_user_id' => $viona->id,
            'advertiser_user_id' => $raden->id,
            'customer_name' => 'Rina Marlina',
            'customer_phone' => '081234567700',
            'product_bundle_id' => $bundleDvn1->id,
            'courier_id' => $jne->id,
            'tracking_number' => 'JNE-AI-555',
            'payment_method_id' => $cod->id,
            'shipping_cost' => 45000,
            'shipping_status' => 'return',
            'closing_type' => 'F',
        ])->assertRedirect();

        // 1. Deterministic text parse links order and computes metrics
        $localRes = $this->actingAs($owner)->postJson('/returns/ai-parse', [
            'mode' => 'local',
            'team_id' => $teamAziz->id,
            'raw_text' => "Resi: JNE-AI-555\nTgl Return: 2026-12-15\nCustomer: Rina Marlina\nProduk: Coffiy 5 sachet\nPIC: Viona\nOngkir: 45000\nAlasan: COD ditolak\nStatus: Proses dikembalikan",
        ]);

        $localRes->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('source', 'local_parser')
            ->assertJsonPath('entries.0.tracking_number', 'JNE-AI-555')
            ->assertJsonPath('entries.0.total_box', 0.5)
            ->assertJsonPath('entries.0.profit_loss', 90000);

        $this->assertNotNull($localRes->json('entries.0.order_id'));

        // 2. 9Router AI parse works with mocked HTTP response
        \Illuminate\Support\Facades\Http::fake([
            '*' => \Illuminate\Support\Facades\Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'returns' => [[
                                'tracking_number' => 'JNE-AI-777',
                                'order_ref' => 'TRD20261215999',
                                'order_date' => '2026-12-11',
                                'return_reported_date' => '2026-12-15',
                                'customer_name' => 'Hendra Wijaya',
                                'product_label' => 'Erojan',
                                'whole_boxes' => 2,
                                'sachets' => 0,
                                'pic_name' => 'Raden',
                                'division' => 'Advertiser',
                                'closing_type' => 'O',
                                'shipping_cost' => 50000,
                                'return_shipping_cost' => 50000,
                                'return_reason' => 'Customer tolak/batal',
                                'return_status' => 'sampai_gudang_jakarta',
                            ]],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $aiRes = $this->actingAs($owner)->postJson('/returns/ai-parse', [
            'mode' => 'ai',
            'team_id' => $teamAziz->id,
            'raw_text' => 'Paket Hendra Wijaya resi JNE-AI-777 Erojan 2 box ditolak customer',
        ]);

        $aiRes->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('source', '9router_ai')
            ->assertJsonPath('entries.0.customer_name', 'Hendra Wijaya')
            ->assertJsonPath('entries.0.return_status', 'sampai_gudang_jakarta')
            ->assertJsonPath('entries.0.profit_loss', 100000);

        // 3. Real Excel file upload (Tracker_Return_Aziz_Team.xlsx) parses 24 rows cleanly
        $xlsxPath = base_path('Tracker_Return_Aziz_Team.xlsx');
        if (file_exists($xlsxPath)) {
            $upload = new \Illuminate\Http\UploadedFile(
                $xlsxPath,
                'Tracker_Return_Aziz_Team.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $xlsxRes = $this->actingAs($owner)->post('/returns/ai-parse', [
                'mode' => 'local',
                'team_id' => $teamAziz->id,
                'file' => $upload,
            ]);

            $xlsxRes->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('source', 'xlsx_parser');
            $this->assertCount(24, $xlsxRes->json('entries'));
        }

        // 4. Batch store creates records and skips duplicate on repeat upload
        $batchEntries = array_merge($localRes->json('entries'), $aiRes->json('entries'));
        $this->actingAs($owner)
            ->post('/returns/batch-store', [
                'skip_existing' => true,
                'entries' => $batchEntries,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('return_shipments', [
            'team_id' => $teamAziz->id,
            'tracking_number' => 'JNE-AI-555',
            'return_status' => 'proses_dikembalikan',
        ]);
        $this->assertDatabaseHas('return_shipments', [
            'team_id' => $teamAziz->id,
            'tracking_number' => 'JNE-AI-777',
            'return_status' => 'sampai_gudang_jakarta',
        ]);

        // Repeating batchStore skips duplicates cleanly (count stays 2)
        $this->actingAs($owner)
            ->post('/returns/batch-store', [
                'skip_existing' => true,
                'entries' => $batchEntries,
            ])
            ->assertRedirect();
        $this->assertSame(2, ReturnShipment::withoutGlobalScopes()->count());

        // 5. Cross-team member (TIM-BERRY) cannot batch import into TIM-AZIZ (403)
        $this->actingAs($csIlhamBerry)
            ->post('/returns/batch-store', [
                'entries' => $batchEntries,
            ])
            ->assertForbidden();
    }
}
