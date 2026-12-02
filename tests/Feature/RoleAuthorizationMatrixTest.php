<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AdDailyMetric;
use App\Models\Courier;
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

class RoleAuthorizationMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_and_ketua_tim_can_edit_and_delete_all_team_data_while_adv_jd_cs_cannot(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();
        $jdMela = User::where('email', 'adv-mela@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csDinda = User::where('email', 'cs-dinda@gmail.com')->firstOrFail();

        $bundle1 = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $bundle2 = ProductBundle::where('code', '2-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $codPayment = PaymentMethod::where('code', 'COD')->firstOrFail();
        $transferPayment = PaymentMethod::where('code', 'TRANSFER')->firstOrFail();

        // Create an order owned by Ibra (self CS)
        $this->actingAs($advIbra)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-27',
            'customer_name' => 'Buyer RBAC Test',
            'customer_phone' => '081233344455',
            'cs_user_id' => $advIbra->id,
            'advertiser_user_id' => $advIbra->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle1->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $codPayment->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertRedirect('/orders');

        $order = Order::withoutGlobalScopes()->where('team_id', $team->id)->latest('id')->firstOrFail();

        // Create an AdDailyMetric for Ibra
        $this->actingAs($advIbra)->post('/ads/daily-analysis', [
            'team_id' => $team->id,
            'metric_date' => '2026-11-27',
            'advertiser_user_id' => $advIbra->id,
            'spend_before_tax' => 300000,
            'tax_percent' => 1,
            'total_chats' => 20,
        ])->assertRedirect();

        $metric = AdDailyMetric::withoutGlobalScopes()->where('team_id', $team->id)->latest('id')->firstOrFail();

        // Create an order owned by Mela (JD) to verify cross-user isolation & self-service JD status/payout
        $this->actingAs($jdMela)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-27',
            'customer_name' => 'Buyer Mela JD RBAC',
            'customer_phone' => '081233344499',
            'cs_user_id' => $csDinda->id,
            'advertiser_user_id' => $jdMela->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle1->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $codPayment->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertRedirect('/orders');

        $melaOrder = Order::withoutGlobalScopes()->where('team_id', $team->id)->latest('id')->firstOrFail();

        // Adv, JD, and CS STILL CANNOT full-edit, change payment/checklist, or delete Orders & Ads
        foreach ([$advIbra, $jdMela, $csViona] as $restrictedUser) {
            $this->actingAs($restrictedUser)->patch("/orders/{$order->id}", [
                'order_date' => '2026-11-27',
                'customer_name' => 'Tampered Name',
                'customer_phone' => '081233344455',
                'cs_user_id' => $restrictedUser->id,
                'advertiser_user_id' => $restrictedUser->id,
                'closing_type' => 'O',
                'product_bundle_id' => $bundle2->id,
                'courier_id' => $courier->id,
                'payment_method_id' => $transferPayment->id,
                'shipping_cost' => 0,
                'shipping_status' => 'terkirim',
            ])->assertForbidden();

            $this->actingAs($restrictedUser)->patch("/orders/{$order->id}/payment-method", ['payment_method_id' => $transferPayment->id])->assertForbidden();
            $this->actingAs($restrictedUser)->patch("/orders/{$order->id}/checklist", ['field' => 'crm_order', 'value' => true])->assertForbidden();
            $this->actingAs($restrictedUser)->delete("/orders/{$order->id}")->assertForbidden();
            $this->actingAs($restrictedUser)->delete("/ads/daily-analysis/{$metric->id}")->assertForbidden();
        }

        // Cross-user & CS status/payout updates remain forbidden (403)
        $this->actingAs($jdMela)->patch("/orders/{$order->id}/status", ['shipping_status' => 'terkirim'])->assertForbidden();
        $this->actingAs($csViona)->patch("/orders/{$order->id}/status", ['shipping_status' => 'terkirim'])->assertForbidden();
        $this->actingAs($advIbra)->patch("/orders/{$melaOrder->id}/status", ['shipping_status' => 'terkirim'])->assertForbidden();
        $this->actingAs($advIbra)->patch('/orders/bulk-status', ['order_ids' => [$melaOrder->id], 'shipping_status' => 'terkirim'])->assertForbidden();
        $this->actingAs($advIbra)->post('/orders/mark-transferred', ['order_ids' => [$order->id]])->assertForbidden();
        $this->actingAs($jdMela)->post('/orders/mark-transferred', ['order_ids' => [$order->id]])->assertForbidden();
        $this->actingAs($csViona)->post('/orders/mark-transferred', ['order_ids' => [$melaOrder->id]])->assertForbidden();

        // Logged-in Advertiser (Ibra) CAN update shipping status on his OWN order in Daftar Order
        $this->actingAs($advIbra)->patch("/orders/{$order->id}/status", ['shipping_status' => 'terkirim'])->assertRedirect();
        $this->assertSame('terkirim', $order->fresh()->shipping_status);

        // Logged-in JD (Mela) CAN update shipping status (bulk/single) AND mark payout on her OWN JD order
        $this->actingAs($jdMela)->patch('/orders/bulk-status', [
            'order_ids' => [$melaOrder->id],
            'shipping_status' => 'terkirim',
        ])->assertRedirect();
        $this->assertSame('terkirim', $melaOrder->fresh()->shipping_status);
        $this->assertSame('siap_cair', $melaOrder->fresh()->jd_payout_status);

        $this->actingAs($jdMela)->post('/orders/mark-transferred', [
            'order_ids' => [$melaOrder->id],
            'transfer_reference' => 'JD-SELF-TF-01',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('sudah_tf', $melaOrder->fresh()->jd_payout_status);

        // 1. Finance Tim (Amel) CAN edit ALL data in TIM-AZIZ (even Ibra's order & ad spend)
        $this->actingAs($financeAmel)->patch("/orders/{$order->id}", [
            'order_date' => '2026-11-27',
            'customer_name' => 'Edited By Finance Amel',
            'customer_phone' => '081233344455',
            'cs_user_id' => $csDinda->id,
            'advertiser_user_id' => $jdMela->id,
            'closing_type' => 'R',
            'product_bundle_id' => $bundle2->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $transferPayment->id,
            'shipping_cost' => 20000,
            'shipping_status' => 'terkirim',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $order->refresh();
        $this->assertSame('Edited By Finance Amel', $order->customer->name);
        $this->assertSame((int) $jdMela->id, (int) $order->advertiser_user_id);
        $this->assertSame('junior_dealer', $order->cogs_tier);
        $this->assertSame('siap_cair', $order->jd_payout_status);
        $this->assertDatabaseHas('activity_logs', [
            'team_id' => $team->id,
            'user_id' => $financeAmel->id,
            'action' => 'order_updated',
        ]);

        // Finance Tim CAN overwrite/edit AdDailyMetric & verify
        $this->actingAs($financeAmel)->post('/ads/daily-analysis', [
            'team_id' => $team->id,
            'metric_date' => '2026-11-27',
            'advertiser_user_id' => $advIbra->id,
            'spend_before_tax' => 450000,
            'tax_percent' => 1,
            'total_chats' => 30,
        ])->assertRedirect();
        $this->assertEquals(450000.0, (float) $metric->fresh()->spend_before_tax);

        // 2. Ketua Tim (Abdul Aziz) CAN ALSO edit & delete ALL team data
        $this->actingAs($dealerAziz)->patch("/orders/{$order->id}/status", [
            'shipping_status' => 'dalam_proses',
        ])->assertRedirect();
        $this->assertSame('dalam_proses', $order->fresh()->shipping_status);

        $this->actingAs($dealerAziz)->delete("/ads/daily-analysis/{$metric->id}")->assertRedirect();
        $this->assertNull(AdDailyMetric::withoutGlobalScopes()->find($metric->id));
        $this->assertDatabaseHas('activity_logs', [
            'team_id' => $team->id,
            'user_id' => $dealerAziz->id,
            'action' => 'ad_spend_deleted',
        ]);

        // Finance Tim CAN delete ANY order in TIM-AZIZ
        $this->actingAs($financeAmel)->delete("/orders/{$order->id}")->assertRedirect();
        $this->assertSoftDeleted('orders', ['id' => $order->id]);
        $this->assertDatabaseHas('activity_logs', [
            'team_id' => $team->id,
            'user_id' => $financeAmel->id,
            'action' => 'order_deleted',
        ]);
    }

    public function test_adv_jd_and_cs_can_only_input_their_own_account_portion(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();
        $advNabila = User::where('email', 'adv-nabila@gmail.com')->firstOrFail();
        $jdMela = User::where('email', 'adv-mela@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csVia = User::where('email', 'cs-via@gmail.com')->firstOrFail();
        $csDinda = User::where('email', 'cs-dinda@gmail.com')->firstOrFail();

        $bundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $cod = PaymentMethod::where('code', 'COD')->firstOrFail();

        // --- A. Advertiser Self-CS (Ibra) ---
        // 1. Forbidden inputting order under Nabila or Viona
        $this->actingAs($advIbra)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-27',
            'customer_name' => 'Cross Adv Test',
            'customer_phone' => '081200011101',
            'cs_user_id' => $advIbra->id,
            'advertiser_user_id' => $advNabila->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertForbidden();

        $this->actingAs($advIbra)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-27',
            'customer_name' => 'Wrong CS Test',
            'customer_phone' => '081200011102',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $advIbra->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertForbidden();

        // 2. Forbidden inputting spend for Nabila or Tim Umum
        $this->actingAs($advIbra)->post('/ads/daily-analysis', [
            'team_id' => $team->id,
            'metric_date' => '2026-11-27',
            'advertiser_user_id' => $advNabila->id,
            'spend_before_tax' => 250000,
            'total_chats' => 10,
        ])->assertForbidden();

        $this->actingAs($advIbra)->post('/ads/daily-analysis', [
            'team_id' => $team->id,
            'metric_date' => '2026-11-27',
            'advertiser_user_id' => null,
            'spend_before_tax' => 250000,
            'total_chats' => 10,
        ])->assertForbidden();

        // 3. Allowed inputting new spend for himself, CANNOT overwrite existing date afterwards
        $this->actingAs($advIbra)->post('/ads/daily-analysis', [
            'team_id' => $team->id,
            'metric_date' => '2026-11-27',
            'advertiser_user_id' => $advIbra->id,
            'spend_before_tax' => 250000,
            'total_chats' => 12,
        ])->assertRedirect();

        $this->actingAs($advIbra)->post('/ads/daily-analysis', [
            'team_id' => $team->id,
            'metric_date' => '2026-11-27',
            'advertiser_user_id' => $advIbra->id,
            'spend_before_tax' => 999999,
            'total_chats' => 50,
        ])->assertForbidden();

        // --- B. Junior Dealer (Mela) ---
        // Can input her own order (with CS Dinda) & her own spend; blocked for Ibra
        $this->actingAs($jdMela)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-27',
            'customer_name' => 'Buyer JD Mela',
            'customer_phone' => '081200011103',
            'cs_user_id' => $csDinda->id,
            'advertiser_user_id' => $jdMela->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertRedirect('/orders');

        $this->actingAs($jdMela)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-27',
            'customer_name' => 'Fake Adv By Mela',
            'customer_phone' => '081200011104',
            'cs_user_id' => $csDinda->id,
            'advertiser_user_id' => $advIbra->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertForbidden();

        // --- C. Pure CS (Viona) ---
        // Allowed to input order under HER own cs_user_id; blocked for Via; blocked from Ads Spend
        $this->actingAs($csViona)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-27',
            'customer_name' => 'Buyer CS Viona',
            'customer_phone' => '081200011105',
            'cs_user_id' => $csViona->id,
            'advertiser_user_id' => $dealerAziz->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertRedirect('/orders');

        $this->actingAs($csViona)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-27',
            'customer_name' => 'Impersonate Via',
            'customer_phone' => '081200011106',
            'cs_user_id' => $csVia->id,
            'advertiser_user_id' => $dealerAziz->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertForbidden();

        $this->actingAs($csViona)->post('/ads/daily-analysis', [
            'team_id' => $team->id,
            'metric_date' => '2026-11-27',
            'advertiser_user_id' => $dealerAziz->id,
            'spend_before_tax' => 200000,
            'total_chats' => 10,
        ])->assertForbidden();

        // --- D. Unassigned External User ---
        $outsider = User::factory()->create(['global_role' => 'member']);
        $this->actingAs($outsider)->post('/orders', [
            'team_id' => $team->id,
            'order_date' => '2026-11-27',
            'customer_name' => 'Outsider Try',
            'customer_phone' => '081200011107',
            'cs_user_id' => $outsider->id,
            'closing_type' => 'O',
            'product_bundle_id' => $bundle->id,
            'courier_id' => $courier->id,
            'payment_method_id' => $cod->id,
            'shipping_cost' => 15000,
            'shipping_status' => 'dalam_proses',
        ])->assertForbidden();
    }

    public function test_cod_reconciliation_defaults_to_logged_in_adv_jd_or_dealer_while_cs_shows_all(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $owner = User::where('global_role', 'owner')->firstOrFail();
        $financeAmel = User::where('email', 'finance-aziz@gmail.com')->firstOrFail();
        $dealerAziz = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $jdMela = User::where('email', 'adv-mela@gmail.com')->firstOrFail();
        $advIbra = User::where('email', 'adv-ibra@gmail.com')->firstOrFail();
        $advNabila = User::where('email', 'adv-nabila@gmail.com')->firstOrFail();
        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $csDinda = User::where('email', 'cs-dinda@gmail.com')->firstOrFail();

        $bundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $cod = PaymentMethod::where('code', 'COD')->firstOrFail();

        // Create 1 unreconciled COD order each for Dealer (Aziz), JD (Mela), Adv (Ibra), Adv (Nabila)
        $this->actingAs($owner)->post('/orders/batch-store', [
            'orders' => [
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-27',
                    'customer_name' => 'COD Aziz',
                    'customer_phone' => '081299110001',
                    'cs_user_id' => $csViona->id,
                    'advertiser_user_id' => $dealerAziz->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $cod->id,
                    'shipping_cost' => 15000,
                    'shipping_status' => 'dalam_proses',
                ],
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-27',
                    'customer_name' => 'COD Mela',
                    'customer_phone' => '081299110002',
                    'cs_user_id' => $csDinda->id,
                    'advertiser_user_id' => $jdMela->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $cod->id,
                    'shipping_cost' => 15000,
                    'shipping_status' => 'dalam_proses',
                ],
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-27',
                    'customer_name' => 'COD Ibra',
                    'customer_phone' => '081299110003',
                    'cs_user_id' => $advIbra->id,
                    'advertiser_user_id' => $advIbra->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $cod->id,
                    'shipping_cost' => 15000,
                    'shipping_status' => 'dalam_proses',
                ],
                [
                    'team_id' => $team->id,
                    'order_date' => '2026-11-27',
                    'customer_name' => 'COD Nabila',
                    'customer_phone' => '081299110004',
                    'cs_user_id' => $advNabila->id,
                    'advertiser_user_id' => $advNabila->id,
                    'closing_type' => 'O',
                    'product_bundle_id' => $bundle->id,
                    'courier_id' => $courier->id,
                    'payment_method_id' => $cod->id,
                    'shipping_cost' => 15000,
                    'shipping_status' => 'dalam_proses',
                ],
            ],
        ])->assertRedirect('/orders');

        // 1. Dealer (Abdul Aziz) defaults to own COD orders, and can switch to 'all'
        $this->actingAs($dealerAziz)
            ->get('/finance/cod-reconciliation?start_date=2026-11-27&end_date=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Finance/CodReconciliation')
                ->where('filters.advertiser_id', (string) $dealerAziz->id)
                ->where('stats.totalOrders', 1)
                ->where('orders.data.0.advertiser_user_id', $dealerAziz->id)
            );

        $this->actingAs($dealerAziz)
            ->get('/finance/cod-reconciliation?start_date=2026-11-27&end_date=2026-11-27&advertiser_id=all')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('filters.advertiser_id', 'all')
                ->where('stats.totalOrders', 4)
            );

        // 2. JD (Mela) defaults to own COD orders
        $this->actingAs($jdMela)
            ->get('/finance/cod-reconciliation?start_date=2026-11-27&end_date=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('filters.advertiser_id', (string) $jdMela->id)
                ->where('stats.totalOrders', 1)
                ->where('orders.data.0.advertiser_user_id', $jdMela->id)
            );

        // 3. Adv Self-CS (Ibra) defaults to own COD orders
        $this->actingAs($advIbra)
            ->get('/finance/cod-reconciliation?start_date=2026-11-27&end_date=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('filters.advertiser_id', (string) $advIbra->id)
                ->where('stats.totalOrders', 1)
                ->where('orders.data.0.advertiser_user_id', $advIbra->id)
            );

        // 4. CS (Viona) is blocked from Rekon COD by default; when Super Admin grants 'finance_cod', CS sees ALL ('all')
        $this->actingAs($csViona)
            ->get('/finance/cod-reconciliation?start_date=2026-11-27&end_date=2026-11-27')
            ->assertForbidden();

        app(\App\Services\MenuAccessService::class)->updateUserMenus(
            $owner,
            $csViona,
            array_merge(app(\App\Services\MenuAccessService::class)->defaultMenusForRole('cs'), ['finance_cod'])
        );

        $this->actingAs($csViona)
            ->get('/finance/cod-reconciliation?start_date=2026-11-27&end_date=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('filters.advertiser_id', 'all')
                ->where('stats.totalOrders', 4)
            );

        // 5. Finance & Owner also default to showing ALL COD orders
        $this->actingAs($financeAmel)
            ->get('/finance/cod-reconciliation?start_date=2026-11-27&end_date=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('filters.advertiser_id', 'all')
                ->where('stats.totalOrders', 4)
            );

        $this->actingAs($owner)
            ->get('/finance/cod-reconciliation?start_date=2026-11-27&end_date=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('filters.advertiser_id', 'all')
                ->where('stats.totalOrders', 4)
            );
    }
}

