<?php

namespace Tests\Feature;

use App\Actions\Imports\ImportAccountantReportXlsxAction;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use ReflectionMethod;
use Tests\TestCase;

class AdminCouriersTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_owner_can_access_and_mutate_admin_couriers(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $accounting = User::where('global_role', 'accounting')->firstOrFail();
        $cs = User::where('email', 'cs-ilham@gmail.com')->firstOrFail();
        $courier = Courier::firstOrFail();

        $this->actingAs($owner)
            ->get(route('admin.couriers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Couriers')
                ->has('couriers')
                ->has('summary')
            );

        foreach ([$accounting, $cs] as $nonOwner) {
            $this->actingAs($nonOwner)->get(route('admin.couriers.index'))->assertForbidden();
            $this->actingAs($nonOwner)->post(route('admin.couriers.store'), [
                'name' => 'POS Indonesia',
                'code' => 'pos',
                'default_return_shipping_multiplier' => 2,
            ])->assertForbidden();
            $this->actingAs($nonOwner)->patch(route('admin.couriers.toggle', $courier))->assertForbidden();
            $this->actingAs($nonOwner)->delete(route('admin.couriers.destroy', $courier))->assertForbidden();
        }
    }

    public function test_owner_crud_couriers_propagates_to_order_dropdowns_and_protects_historical_orders(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);
        $owner = User::where('global_role', 'owner')->firstOrFail();

        // 1. Create new courier -> immediately available in order creation dropdowns
        $this->actingAs($owner)
            ->post(route('admin.couriers.store'), [
                'name' => 'AnterAja',
                'code' => 'ANTERAJA-NEW',
                'default_return_shipping_multiplier' => 2.0,
                'tracking_url_template' => 'https://anteraja.id/tracking/{tracking_number}',
                'is_active' => true,
            ])
            ->assertRedirect();

        $anteraja = Courier::where('code', 'anteraja-new')->firstOrFail();
        $this->assertSame('AnterAja', $anteraja->name);
        $this->assertTrue($anteraja->is_active);

        $this->actingAs($owner)
            ->get(route('orders.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('couriers', fn ($couriers) => collect($couriers)->contains('code', 'anteraja-new'))
            );

        // 2. Dynamic matcher in Excel import recognizes the new courier
        $action = app(ImportAccountantReportXlsxAction::class);
        $method = new ReflectionMethod($action, 'matchCourier');
        $matched = $method->invoke($action, 'AnterAja Reguler', Courier::all());
        $this->assertSame($anteraja->id, $matched?->id);

        // 3. Deactivating hides courier from active dropdowns
        $this->actingAs($owner)
            ->patch(route('admin.couriers.toggle', $anteraja))
            ->assertRedirect();
        $this->assertFalse($anteraja->fresh()->is_active);

        $this->actingAs($owner)
            ->get(route('orders.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('couriers', fn ($couriers) => ! collect($couriers)->contains('code', 'anteraja-new'))
            );

        // 4. Deleting an unused courier succeeds
        $this->actingAs($owner)
            ->delete(route('admin.couriers.destroy', $anteraja))
            ->assertRedirect();
        $this->assertDatabaseMissing('couriers', ['id' => $anteraja->id]);

        // 5. Deleting a courier referenced by an order is blocked safely
        $jne = Courier::where('code', 'jne')->firstOrFail();
        $team = Team::firstOrFail();
        $customer = Customer::create([
            'owned_by_team_id' => $team->id,
            'name' => 'Buyer Courier Lock',
            'phone_normalized' => '6281299990001',
        ]);
        $payment = PaymentMethod::firstOrFail();

        Order::create([
            'team_id' => $team->id,
            'order_number' => 'ORD-COUR-LOCK-1',
            'order_date' => '2026-12-20',
            'customer_id' => $customer->id,
            'cs_user_id' => $owner->id,
            'created_by_user_id' => $owner->id,
            'closing_type' => 'O',
            'courier_id' => $jne->id,
            'shipping_status' => 'terkirim',
            'payment_method_id' => $payment->id,
            'gross_revenue' => 500000,
            'cogs_total' => 250000,
            'shipping_cost' => 15000,
            'payment_fee_amount' => 0,
            'promo_other_cost' => 0,
            'total_box' => 1,
            'gross_profit' => 235000,
            'pending_payout_amount' => 0,
        ]);

        $this->actingAs($owner)
            ->delete(route('admin.couriers.destroy', $jne))
            ->assertSessionHasErrors('courier');
        $this->assertDatabaseHas('couriers', ['id' => $jne->id]);
    }

    public function test_cannot_deactivate_last_remaining_active_courier(): void
    {
        $owner = User::factory()->create(['global_role' => 'owner']);
        $onlyCourier = Courier::create([
            'code' => 'only-one',
            'name' => 'Kurir Tunggal',
            'default_return_shipping_multiplier' => 2,
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->patch(route('admin.couriers.toggle', $onlyCourier))
            ->assertSessionHasErrors('courier');

        $this->assertTrue($onlyCourier->fresh()->is_active);
    }
}

