<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Courier;
use App\Models\DailyFinancialSnapshot;
use App\Models\JdPayoutRequest;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class OrdersBulkAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private function createOrderAs(User $actor, Team $team, array $overrides = []): Order
    {
        $bundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $paymentMethod = PaymentMethod::where('code', 'COD')->firstOrFail();

        $payload = array_merge([
            'team_id' => $team->id,
            'order_date' => '2026-12-01',
            'customer_name' => 'Budi Santoso',
            'customer_phone' => '0812' . random_int(10000000, 99999999),
            'customer_address' => 'Jl. Merpati No. 12 RT 03/05',
            'customer_subdistrict' => 'Coblong',
            'customer_city' => 'Bandung',
            'customer_province' => 'Jawa Barat',
            'customer_postal_code' => '40132',
            'cs_user_id' => $actor->id,
            'advertiser_user_id' => $actor->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $paymentMethod->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ], $overrides);

        $this->actingAs($actor)->post('/orders', $payload)->assertRedirect('/orders');

        return Order::withoutGlobalScopes()->where('team_id', $team->id)->latest('id')->firstOrFail();
    }

    public function test_orders_index_auto_filters_to_own_orders_for_jd_and_advertiser_while_keeping_all_for_cs_and_managers(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();
        $jdMela = User::where('email', 'adv-mela@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csDinda = User::where('email', 'cs-dinda@gmail.com')->firstOrFail();

        $ibraOrder = $this->createOrderAs($advIbra, $team, [
            'order_date' => '2026-12-01',
            'customer_name' => 'Pelanggan Ibra',
            'customer_phone' => '081111110001',
            'cs_user_id' => $advIbra->id,
            'advertiser_user_id' => $advIbra->id,
        ]);

        $melaOrder = $this->createOrderAs($jdMela, $team, [
            'order_date' => '2026-12-01',
            'customer_name' => 'Pelanggan Mela',
            'customer_phone' => '081111110002',
            'cs_user_id' => $csDinda->id,
            'advertiser_user_id' => $jdMela->id,
        ]);

        // Bare /orders without query params auto-defaults to self for Adv & JD, and 'all' for CS & Managers
        $this->actingAs($advIbra)->get('/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->where('filters.advertiser_id', (string) $advIbra->id)
                ->where('filters.defaulted_to_self', true)
                ->where('orders.data.0.id', $ibraOrder->id)
            );

        // Date-scoped without advertiser_id still auto-defaults to self + sends customer full address payload for Detail modal
        $this->actingAs($advIbra)->get('/orders?start_date=2026-12-01&end_date=2026-12-01')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->where('filters.advertiser_id', (string) $advIbra->id)
                ->where('filters.defaulted_to_self', true)
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $ibraOrder->id)
                ->where('orders.data.0.customer.address_detail', 'Jl. Merpati No. 12 RT 03/05')
                ->where('orders.data.0.customer.city', 'Bandung')
                ->where('orders.data.0.customer.province', 'Jawa Barat')
            );

        // Advertiser can explicitly override back to 'all'
        $this->actingAs($advIbra)->get('/orders?advertiser_id=all&start_date=2026-12-01&end_date=2026-12-01')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->where('filters.advertiser_id', 'all')
                ->has('orders.data', 2)
            );

        // Junior Dealer (JD) auto-defaults to own advertiser_user_id (both bare and date-scoped)
        $this->actingAs($jdMela)->get('/orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->where('filters.advertiser_id', (string) $jdMela->id)
                ->where('filters.defaulted_to_self', true)
                ->where('orders.data.0.id', $melaOrder->id)
            );

        $this->actingAs($jdMela)->get('/orders?start_date=2026-12-01&end_date=2026-12-01')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->where('filters.advertiser_id', (string) $jdMela->id)
                ->where('filters.defaulted_to_self', true)
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $melaOrder->id)
            );

        // JD can explicitly override back to 'all'
        $this->actingAs($jdMela)->get('/orders?advertiser_id=all&start_date=2026-12-01&end_date=2026-12-01')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->where('filters.advertiser_id', 'all')
                ->has('orders.data', 2)
            );

        // CS, Finance Tim, and Ketua Tim/Dealer default to 'all'
        foreach ([$csViona, $financeAmel, $dealerAziz] as $teamWideViewer) {
            $this->actingAs($teamWideViewer)->get('/orders?start_date=2026-12-01&end_date=2026-12-01')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Orders/Index')
                    ->where('filters.advertiser_id', 'all')
                    ->where('filters.defaulted_to_self', false)
                    ->has('orders.data', 2)
                );
        }
    }

    public function test_authorized_managers_can_bulk_update_status_and_bulk_delete_while_non_managers_are_forbidden(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();
        $jdMela = User::where('email', 'adv-mela@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csDinda = User::where('email', 'cs-dinda@gmail.com')->firstOrFail();

        $bundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $codPayment = PaymentMethod::where('code', 'COD')->firstOrFail();

        $order1 = $this->createOrderAs($jdMela, $team, [
            'order_date' => '2026-12-02',
            'customer_name' => 'Bulk Customer 1',
            'customer_phone' => '081222220001',
            'cs_user_id' => $csDinda->id,
            'advertiser_user_id' => $jdMela->id,
        ]);
        $order2 = $this->createOrderAs($advIbra, $team, [
            'order_date' => '2026-12-02',
            'customer_name' => 'Bulk Customer 2',
            'customer_phone' => '081222220002',
            'cs_user_id' => $advIbra->id,
            'advertiser_user_id' => $advIbra->id,
        ]);
        $order3 = $this->createOrderAs($csViona, $team, [
            'order_date' => '2026-12-02',
            'customer_name' => 'Bulk Customer 3',
            'customer_phone' => '081222220003',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $advIbra->id,
        ]);

        // Adv, JD, CS cannot bulk status update or bulk delete
        foreach ([$advIbra, $jdMela, $csViona] as $restrictedUser) {
            $this->actingAs($restrictedUser)->patch('/orders/bulk-status', [
                'order_ids' => [$order1->id, $order2->id],
                'shipping_status' => 'terkirim',
            ])->assertForbidden();

            $this->actingAs($restrictedUser)->post('/orders/bulk-destroy', [
                'order_ids' => [$order1->id, $order2->id],
            ])->assertForbidden();
        }

        // Finance Tim can bulk update status to terkirim
        $this->actingAs($financeAmel)->patch('/orders/bulk-status', [
            'order_ids' => [$order1->id, $order2->id],
            'shipping_status' => 'terkirim',
            'shipping_notes' => 'Diterima oleh satpam gudang',
        ])->assertRedirect();

        $order1->refresh();
        $order2->refresh();
        $this->assertSame('terkirim', $order1->shipping_status);
        $this->assertSame('siap_cair', $order1->jd_payout_status);
        $this->assertSame('Diterima oleh satpam gudang', $order1->shipping_notes);
        $this->assertSame('terkirim', $order2->shipping_status);

        $this->assertDatabaseHas('activity_logs', [
            'team_id' => $team->id,
            'action' => 'order_bulk_status_updated',
        ]);

        // Ketua Tim / Dealer can bulk delete 2 orders
        $this->actingAs($dealerAziz)->post('/orders/bulk-destroy', [
            'order_ids' => [$order1->id, $order2->id],
        ])->assertRedirect();

        $this->assertSoftDeleted('orders', ['id' => $order1->id]);
        $this->assertSoftDeleted('orders', ['id' => $order2->id]);
        $this->assertDatabaseHas('orders', ['id' => $order3->id, 'deleted_at' => null]);

        $this->assertDatabaseHas('activity_logs', [
            'team_id' => $team->id,
            'action' => 'order_bulk_deleted',
        ]);

        // Creating new orders (single + batch) on the SAME date after deleting must NEVER collide on order_number
        $newOrderAfterDelete = $this->createOrderAs($dealerAziz, $team, [
            'order_date' => '2026-12-02',
            'customer_name' => 'Order Pasca Hapus Massal',
            'customer_phone' => '081222220004',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $advIbra->id,
        ]);

        $this->actingAs($dealerAziz)->post('/orders/batch-store', [
            'orders' => [
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-12-02',
                    'customer_name' => 'Batch Pasca Hapus 1',
                    'customer_phone' => '081222220005',
                    'cs_user_id' => $csViona->id,
                    'advertiser_user_id' => $advIbra->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $codPayment->id,
                    'shipping_cost' => 12000,
                    'shipping_status' => 'dalam_proses',
                ],
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-12-02',
                    'customer_name' => 'Batch Pasca Hapus 2',
                    'customer_phone' => '081222220006',
                    'cs_user_id' => $csViona->id,
                    'advertiser_user_id' => $jdMela->id,
                    'closing_type' => 'R',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $codPayment->id,
                    'shipping_cost' => 12000,
                    'shipping_status' => 'dalam_proses',
                ],
            ],
        ])->assertRedirect('/orders');

        $allNumbers = Order::withTrashed()
            ->whereDate('order_date', '2026-12-02')
            ->pluck('order_number')
            ->all();

        $this->assertCount(6, $allNumbers);
        $this->assertCount(6, array_unique($allNumbers));
        $this->assertNotSame($order3->order_number, $newOrderAfterDelete->order_number);
    }

    public function test_order_show_bonus_shipments_all_inertia_views_and_primary_routes_are_healthy(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $otherTeam = Team::where('code', '!=', 'TIM-AZIZ')->first() ?? Team::create([
            'code' => 'TIM-OTHER',
            'name' => 'Tim Pembanding',
            'is_active' => true,
        ]);

        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();

        $order = $this->createOrderAs($advIbra, $team, [
            'customer_name' => 'Detail Page Customer',
            'customer_phone' => '081299998888',
            'customer_address' => 'Komplek Griya Indah Blok B2',
            'customer_subdistrict' => 'Kebayoran Baru',
            'customer_city' => 'Jakarta Selatan',
            'customer_province' => 'DKI Jakarta',
            'customer_postal_code' => '12110',
        ]);

        // Order Show renders address details cleanly
        $this->actingAs($advIbra)->get("/orders/{$order->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Show')
                ->where('order.id', $order->id)
                ->where('order.customer.address_detail', 'Komplek Griya Indah Blok B2')
                ->where('order.customer.subdistrict', 'Kebayoran Baru')
                ->where('order.customer.postal_code', '12110')
            );

        // Finance Bonus Shipments renders without missing Vue error
        $this->actingAs($financeAmel)->get('/finance/bonus-shipments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Finance/BonusShipments'));

        // Other team member cannot view TIM-AZIZ order show page (BelongsToTeam global scope => 404 or 403)
        $outsider = User::factory()->create();
        $otherTeam->members()->attach($outsider->id, [
            'team_role' => 'advertiser',
            'is_active' => true,
        ]);
        $showOtherResponse = $this->actingAs($outsider)->get("/orders/{$order->id}");
        $this->assertTrue(in_array($showOtherResponse->getStatusCode(), [403, 404], true));

        // Primary GET routes return 200 OK for Ketua Tim / Dealer
        $routesToCheck = [
            '/dashboard',
            '/teams',
            "/teams/{$team->id}",
            '/performance/teams',
            '/performance/members',
            '/analytics/products-regions',
            '/cs-activity',
            '/advertiser-jd',
            '/orders',
            '/orders?tab=daily',
            '/orders/create',
            '/orders/batch-create',
            '/orders/ai-import',
            "/orders/{$order->id}",
            '/ads/daily-analysis',
            '/finance/cod-reconciliation',
            '/finance/bonus-shipments',
            '/products',
            '/tutorial',
            '/activity-logs',
            '/profile',
        ];

        foreach ($routesToCheck as $uri) {
            $this->actingAs($dealerAziz)
                ->get($uri)
                ->assertOk();
        }

        // Verify every Inertia::render('...') target in Controllers resolves to a real .vue component
        $controllersDir = app_path('Http/Controllers');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($controllersDir));
        $renderedComponents = [];

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $content = file_get_contents($file->getPathname());
                if (preg_match_all("/Inertia::render\(\s*'([^']+)'/", $content, $matches)) {
                    foreach ($matches[1] as $componentName) {
                        $renderedComponents[$componentName] = $file->getPathname();
                    }
                }
            }
        }

        $this->assertNotEmpty($renderedComponents);
        foreach ($renderedComponents as $componentName => $controllerPath) {
            $vuePath = resource_path("js/Pages/{$componentName}.vue");
            $this->assertFileExists($vuePath, "Missing Inertia Vue page [{$vuePath}] referenced in [{$controllerPath}]");
        }
    }

    public function test_table_sorting_on_orders_dashboard_and_cod_reconciliation_and_invalid_column_fallback(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();

        $lowProfitOrder = $this->createOrderAs($dealerAziz, $team, [
            'order_date' => '2026-12-05',
            'customer_name' => 'Zainal Terakhir',
            'customer_phone' => '081333330001',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $advIbra->id,
            'shipping_cost' => 45000,
        ]);

        $highProfitOrder = $this->createOrderAs($dealerAziz, $team, [
            'order_date' => '2026-12-05',
            'customer_name' => 'Andi Pertama',
            'customer_phone' => '081333330002',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $advIbra->id,
            'shipping_cost' => 5000,
        ]);

        // 1. Orders sorting by gross_profit asc puts higher-shipping/lower-profit order first
        $this->actingAs($dealerAziz)->get('/orders?start_date=2026-12-05&end_date=2026-12-05&sort_by=gross_profit&sort_dir=asc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->where('filters.sort_by', 'gross_profit')
                ->where('filters.sort_dir', 'asc')
                ->where('orders.data.0.id', $lowProfitOrder->id)
                ->where('orders.data.1.id', $highProfitOrder->id)
            );

        // 2. Orders sorting by customer_name asc puts Andi before Zainal
        $this->actingAs($dealerAziz)->get('/orders?start_date=2026-12-05&end_date=2026-12-05&sort_by=customer_name&sort_dir=asc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.sort_by', 'customer_name')
                ->where('orders.data.0.id', $highProfitOrder->id)
                ->where('orders.data.1.id', $lowProfitOrder->id)
            );

        // 3. Invalid sort column falls back safely to order_date desc
        $this->actingAs($dealerAziz)->get('/orders?sort_by=drop_table_hack&sort_dir=bogus')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.sort_by', 'order_date')
                ->where('filters.sort_dir', 'desc')
            );

        // 4. Dashboard sorting by gross_profit asc & fallback
        $this->actingAs($dealerAziz)->get('/dashboard?sort_by=gross_profit&sort_dir=asc')
            ->assertOk()
            ->assertInertia(function (Assert $page) {
                $page->component('Dashboard/Index')
                    ->where('filters.sort_by', 'gross_profit')
                    ->where('filters.sort_dir', 'asc')
                    ->where('recentOrders.data', function ($rows) {
                        $items = $rows->toArray();
                        $this->assertGreaterThanOrEqual(2, count($items));
                        return (float) $items[0]['gross_profit'] <= (float) $items[1]['gross_profit'];
                    });
            });

        $this->actingAs($dealerAziz)->get('/dashboard?sort_by=bad_col&sort_dir=bad_dir')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.sort_by', 'order_date')
                ->where('filters.sort_dir', 'desc')
            );

        // 5. COD Reconciliation sorting by pending_payout_amount asc & fallback
        $this->actingAs($financeAmel)->get('/finance/cod-reconciliation?start_date=2026-12-05&end_date=2026-12-05&status=all&sort_by=pending_payout_amount&sort_dir=asc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Finance/CodReconciliation')
                ->where('filters.sort_by', 'pending_payout_amount')
                ->where('filters.sort_dir', 'asc')
                ->where('orders.data.0.id', $lowProfitOrder->id)
                ->where('orders.data.1.id', $highProfitOrder->id)
            );

        $this->actingAs($financeAmel)->get('/finance/cod-reconciliation?sort_by=bad_col&sort_dir=bad_dir')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.sort_by', 'order_date')
                ->where('filters.sort_dir', 'desc')
            );
    }

    public function test_soft_deleted_orders_are_excluded_from_orders_dashboard_and_snapshots(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $activeOrder = $this->createOrderAs($dealerAziz, $team, [
            'order_date' => '2026-12-06',
            'customer_name' => 'Order Aktif Snapshot',
            'customer_phone' => '081333330001',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $advIbra->id,
            'shipping_status' => 'terkirim',
        ]);

        $deletedOrder = $this->createOrderAs($dealerAziz, $team, [
            'order_date' => '2026-12-06',
            'customer_name' => 'Order Dihapus Soft',
            'customer_phone' => '081333330002',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $advIbra->id,
            'shipping_status' => 'terkirim',
        ]);

        $this->actingAs($dealerAziz)->delete("/orders/{$deletedOrder->id}")->assertRedirect();
        $this->assertSoftDeleted('orders', ['id' => $deletedOrder->id]);

        $this->actingAs($dealerAziz)->get('/orders?start_date=2026-12-06&end_date=2026-12-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Orders/Index')
                ->where('stats.totalOrders', 1)
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $activeOrder->id)
            );

        $this->actingAs($dealerAziz)->get('/dashboard?start_date=2026-12-06&end_date=2026-12-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('summary.total_orders', 1)
                ->where('recentOrders.data', function ($rows) use ($deletedOrder) {
                    $ids = array_column($rows->toArray(), 'id');
                    return !in_array($deletedOrder->id, $ids, true);
                })
            );

        $snapshot = DailyFinancialSnapshot::where('team_id', $team->id)
            ->whereDate('snapshot_date', '2026-12-06')
            ->firstOrFail();

        $this->assertSame(1, (int) $snapshot->total_orders);
        $this->assertSame(1, (int) $snapshot->delivered_orders);
    }

    public function test_orders_and_dashboard_avoid_n_plus_one_queries(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        for ($i = 1; $i <= 3; $i++) {
            $this->createOrderAs($dealerAziz, $team, [
                'order_date' => '2026-12-07',
                'customer_name' => "Customer Warmup {$i}",
                'customer_phone' => '08144440' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'cs_user_id' => $csViona->id,
                'advertiser_user_id' => $advIbra->id,
            ]);
        }

        // Warmup session/user once before counting baseline queries
        $this->actingAs($dealerAziz)->get('/orders?start_date=2026-12-07&end_date=2026-12-07&per_page=50')->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($dealerAziz)->get('/orders?start_date=2026-12-07&end_date=2026-12-07&per_page=50')->assertOk();
        $ordersQueriesAt3 = count(DB::getQueryLog());
        DB::disableQueryLog();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($dealerAziz)->get('/dashboard?start_date=2026-12-07&end_date=2026-12-07&per_page=50')->assertOk();
        $dashboardQueriesAt3 = count(DB::getQueryLog());
        DB::disableQueryLog();

        for ($i = 4; $i <= 13; $i++) {
            $this->createOrderAs($dealerAziz, $team, [
                'order_date' => '2026-12-07',
                'customer_name' => "Customer Batch {$i}",
                'customer_phone' => '08144440' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'cs_user_id' => $csViona->id,
                'advertiser_user_id' => $advIbra->id,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($dealerAziz)->get('/orders?start_date=2026-12-07&end_date=2026-12-07&per_page=50')->assertOk();
        $ordersQueriesAt13 = count(DB::getQueryLog());
        DB::disableQueryLog();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($dealerAziz)->get('/dashboard?start_date=2026-12-07&end_date=2026-12-07&per_page=50')->assertOk();
        $dashboardQueriesAt13 = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual($ordersQueriesAt3 + 1, $ordersQueriesAt13);
        $this->assertLessThanOrEqual($dashboardQueriesAt3 + 1, $dashboardQueriesAt13);
    }

    public function test_jd_payout_mark_transferred_prevents_double_payout_request(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $jdMela = User::where('email', 'adv-mela@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $jdOrder = $this->createOrderAs($jdMela, $team, [
            'order_date' => '2026-12-08',
            'customer_name' => 'Pelanggan Pencairan JD',
            'customer_phone' => '081555550001',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $jdMela->id,
            'shipping_status' => 'terkirim',
        ]);

        $this->actingAs($dealerAziz)->post('/advertiser-jd/mark-transferred', [
            'order_ids' => [$jdOrder->id],
            'transfer_reference' => 'TRX-UNIQ-001',
        ])->assertRedirect();

        $jdOrder->refresh();
        $this->assertSame('sudah_tf', $jdOrder->jd_payout_status);
        $this->assertSame(1, JdPayoutRequest::withoutGlobalScopes()->where('advertiser_user_id', $jdMela->id)->count());

        // Attempting to transfer the exact same order a second time must fail validation cleanly
        $this->actingAs($dealerAziz)->post('/advertiser-jd/mark-transferred', [
            'order_ids' => [$jdOrder->id],
            'transfer_reference' => 'TRX-UNIQ-002',
        ])->assertSessionHasErrors('order_ids');

        $this->assertSame(1, JdPayoutRequest::withoutGlobalScopes()->where('advertiser_user_id', $jdMela->id)->count());
    }

    public function test_login_and_register_pages_render_dual_slide_props(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('canRegister', true)
            );

        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Register')
                ->where('canRegister', true)
                ->where('canResetPassword', true)
            );
    }

    public function test_sidebar_role_summary_uses_concise_role_names_without_extra_sentences(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $cases = [
            ['email' => 'owner@gmail.com', 'expected' => 'Owner'],
            ['email' => 'accounting@gmail.com', 'expected' => 'Akuntansi'],
            ['email' => 'de-aziz@gmail.com', 'expected' => 'Dealer'],
            ['email' => 'finance-aziz@gmail.com', 'expected' => 'Finance'],
            ['email' => 'adv-ibra@gmail.com', 'expected' => 'Advertiser'],
            ['email' => 'adv-mela@gmail.com', 'expected' => 'Junior Dealer'],
            ['email' => 'cs-viona@gmail.com', 'expected' => 'CS'],
        ];

        foreach ($cases as $case) {
            $user = User::where('email', $case['email'])->firstOrFail();
            $this->actingAs($user)->get('/dashboard')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('auth.permissions.role_summary', $case['expected'])
                );
        }
    }
}

