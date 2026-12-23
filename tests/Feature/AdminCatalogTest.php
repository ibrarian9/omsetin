<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\User;
use App\Services\NineRouterOrderParserService;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use ReflectionMethod;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_owner_can_access_and_mutate_admin_catalog(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $accounting = User::where('global_role', 'accounting')->firstOrFail();
        $cs = User::where('email', 'cs-ilham@gmail.com')->firstOrFail();
        $bundle = ProductBundle::firstOrFail();
        $product = Product::firstOrFail();

        $this->actingAs($owner)
            ->get(route('admin.catalog.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Catalog')
                ->has('bundles')
                ->has('products')
                ->has('summary')
            );

        foreach ([$accounting, $cs] as $nonOwner) {
            $this->actingAs($nonOwner)->get(route('admin.catalog.index'))->assertForbidden();
            $this->actingAs($nonOwner)->post(route('admin.catalog.bundles.store'), [
                'name' => 'Paket Uji',
                'code' => 'PAKET-UJI',
                'selling_price' => 500000,
                'junior_dealer_cogs' => 300000,
                'entry_dealer_cogs' => 250000,
                'total_box' => 1,
                'pv' => 100,
            ])->assertForbidden();
            $this->actingAs($nonOwner)->patch(route('admin.catalog.bundles.toggle', $bundle))->assertForbidden();
            $this->actingAs($nonOwner)->delete(route('admin.catalog.bundles.destroy', $bundle))->assertForbidden();
            $this->actingAs($nonOwner)->post(route('admin.catalog.products.store'), [
                'sku' => 'TEST-SKU',
                'name' => 'Test Produk',
                'type' => 'main',
                'box_equivalent' => 1,
                'pv' => 100,
                'base_selling_price' => 500000,
                'junior_dealer_cogs' => 300000,
                'entry_dealer_cogs' => 250000,
                'current_stock' => 50,
            ])->assertForbidden();
            $this->actingAs($nonOwner)->patch(route('admin.catalog.products.toggle', $product))->assertForbidden();
            $this->actingAs($nonOwner)->delete(route('admin.catalog.products.destroy', $product))->assertForbidden();
        }
    }

    public function test_owner_crud_bundles_and_products_propagates_to_orders_and_protects_historical_data(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $dvn = Product::where('sku', 'DVN-BOX')->firstOrFail();

        // 1. Create a new Base SKU
        $this->actingAs($owner)
            ->post(route('admin.catalog.products.store'), [
                'sku' => 'blz-pro-btl',
                'name' => 'Biolingzhi Pro Botol',
                'type' => 'main',
                'box_equivalent' => 1.0,
                'pv' => 210,
                'base_selling_price' => 550000,
                'junior_dealer_cogs' => 320000,
                'entry_dealer_cogs' => 290000,
                'current_stock' => 250,
                'min_stock_alert' => 20,
                'is_active' => true,
            ])
            ->assertRedirect();

        $blzPro = Product::where('sku', 'BLZ-PRO-BTL')->firstOrFail();
        $this->assertSame('Biolingzhi Pro Botol', $blzPro->name);
        $this->assertSame(210, (int) $blzPro->pv);
        $this->assertSame(250, (int) $blzPro->current_stock);

        // 2. Create a new Bundle composed of DVN-BOX + BLZ-PRO-BTL
        $this->actingAs($owner)
            ->post(route('admin.catalog.bundles.store'), [
                'name' => '1 Box DVN + 1 Botol Biolingzhi Pro',
                'code' => '1-box-dvn-1-blz-pro',
                'selling_price' => 1549000,
                'junior_dealer_cogs' => 831000,
                'entry_dealer_cogs' => 771000,
                'total_box' => 2.0,
                'pv' => 475,
                'default_promo_cost' => 0,
                'is_active' => true,
                'items' => [
                    ['product_id' => $dvn->id, 'qty' => 1],
                    ['product_id' => $blzPro->id, 'qty' => 1],
                ],
            ])
            ->assertRedirect();

        $bundle = ProductBundle::where('code', '1-BOX-DVN-1-BLZ-PRO')->with('items')->firstOrFail();
        $this->assertSame(2, $bundle->items->count());
        $this->assertEqualsWithDelta(1549000, (float) $bundle->selling_price, 0.01);
        $this->assertSame(475, (int) $bundle->pv);

        // Immediately visible in /orders/create dropdown and AI parser
        $this->actingAs($owner)
            ->get(route('orders.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('bundles', fn ($bundles) => collect($bundles)->contains('code', '1-BOX-DVN-1-BLZ-PRO'))
            );

        $parser = app(NineRouterOrderParserService::class);
        $matchMethod = new ReflectionMethod($parser, 'matchBundle');
        $matched = $matchMethod->invoke($parser, '1 box dvn + 1 botol biolingzhi pro', ProductBundle::where('is_active', true)->get());
        $this->assertSame($bundle->id, $matched?->id);

        // 3. Cannot delete Base SKU while referenced by a bundle
        $this->actingAs($owner)
            ->delete(route('admin.catalog.products.destroy', $blzPro))
            ->assertSessionHasErrors('catalog');
        $this->assertDatabaseHas('products', ['id' => $blzPro->id]);

        // 4. Update bundle price & toggle inactive hides it from /orders/create
        $this->actingAs($owner)
            ->patch(route('admin.catalog.bundles.update', $bundle), [
                'name' => '1 Box DVN + 1 Botol Biolingzhi Pro Promo',
                'code' => '1-BOX-DVN-1-BLZ-PRO',
                'selling_price' => 1499000,
                'junior_dealer_cogs' => 831000,
                'entry_dealer_cogs' => 771000,
                'total_box' => 2.0,
                'pv' => 480,
                'is_active' => true,
                'items' => [
                    ['product_id' => $dvn->id, 'qty' => 1],
                    ['product_id' => $blzPro->id, 'qty' => 1],
                ],
            ])
            ->assertRedirect();
        $this->assertEqualsWithDelta(1499000, (float) $bundle->fresh()->selling_price, 0.01);

        $this->actingAs($owner)
            ->patch(route('admin.catalog.bundles.toggle', $bundle))
            ->assertRedirect();
        $this->assertFalse($bundle->fresh()->is_active);

        $this->actingAs($owner)
            ->get(route('orders.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('bundles', fn ($bundles) => ! collect($bundles)->contains('code', '1-BOX-DVN-1-BLZ-PRO'))
            );

        // 5. Deleting unused bundle succeeds, then deleting now-unreferenced product succeeds
        $this->actingAs($owner)
            ->delete(route('admin.catalog.bundles.destroy', $bundle))
            ->assertRedirect();
        $this->assertDatabaseMissing('product_bundles', ['id' => $bundle->id]);

        $this->actingAs($owner)
            ->delete(route('admin.catalog.products.destroy', $blzPro))
            ->assertRedirect();
        $this->assertDatabaseMissing('products', ['id' => $blzPro->id]);

        // 6. Deleting a bundle referenced by historical order_items is blocked
        $usedBundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $team = Team::firstOrFail();
        $courier = Courier::firstOrFail();
        $payment = PaymentMethod::firstOrFail();
        $customer = Customer::create([
            'owned_by_team_id' => $team->id,
            'name' => 'Buyer Catalog Lock',
            'phone_normalized' => '6281288881111',
        ]);
        $order = Order::create([
            'team_id' => $team->id,
            'order_number' => 'ORD-CAT-LOCK-1',
            'order_date' => '2026-12-23',
            'customer_id' => $customer->id,
            'cs_user_id' => $owner->id,
            'created_by_user_id' => $owner->id,
            'closing_type' => 'O',
            'courier_id' => $courier->id,
            'shipping_status' => 'terkirim',
            'payment_method_id' => $payment->id,
            'gross_revenue' => 999000,
            'cogs_total' => 481000,
            'shipping_cost' => 15000,
            'payment_fee_amount' => 0,
            'promo_other_cost' => 0,
            'total_box' => 1,
            'total_pv' => 265,
            'gross_profit' => 503000,
            'pending_payout_amount' => 0,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $dvn->id,
            'product_bundle_id' => $usedBundle->id,
            'item_label' => $usedBundle->name,
            'qty' => 1,
            'box_qty' => 1,
            'unit_pv' => 265,
            'subtotal_pv' => 265,
            'unit_selling_price' => 999000,
            'unit_cogs_price' => 481000,
            'subtotal_revenue' => 999000,
            'subtotal_cogs' => 481000,
        ]);

        $this->actingAs($owner)
            ->delete(route('admin.catalog.bundles.destroy', $usedBundle))
            ->assertSessionHasErrors('catalog');
        $this->assertDatabaseHas('product_bundles', ['id' => $usedBundle->id]);
    }

    public function test_admin_users_and_menu_access_eliminate_n_plus_one_queries(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);
        $owner = User::where('global_role', 'owner')->firstOrFail();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($owner)->get(route('admin.users.index'))->assertOk();
        $usersQueries = count(DB::getQueryLog());

        DB::flushQueryLog();
        $this->actingAs($owner)->get(route('admin.menu-access.index'))->assertOk();
        $menuQueries = count(DB::getQueryLog());

        DB::disableQueryLog();

        // Previously 40+ queries (2 per user); now constant O(1) regardless of user count
        $this->assertLessThanOrEqual(12, $usersQueries, "Expected <= 12 queries on /admin/users, got {$usersQueries}");
        $this->assertLessThanOrEqual(12, $menuQueries, "Expected <= 12 queries on /admin/menu-access, got {$menuQueries}");
    }
}

