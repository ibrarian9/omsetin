<?php

namespace Tests\Feature;

use App\Actions\Imports\ImportAccountantReportXlsxAction;
use App\Models\Courier;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\User;
use App\Services\NineRouterOrderParserService;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use ReflectionMethod;
use Tests\TestCase;

class TimAzizProvisionCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_provision_command_creates_adv_vira_gilang_and_couriers_safely_and_idempotently(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        // Simulate production DB before adding Pos Indonesia & Shopee, Vira/Gilang Adv, or new Biolingzhi bundles
        Courier::whereIn('code', ['pos', 'shopee'])->delete();
        Courier::where('code', 'gosend')->update(['is_active' => false]);
        User::whereIn('email', ['adv-vira@gmail.com', 'adv-gilang@gmail.com'])->forceDelete();
        ProductBundle::whereIn('code', [
            '1-BOX-DVN-1-BOX-BIOLINGZHI',
            '2-BOTOL-EROJAN-1-BOX-BIOLINGZHI',
            '1-BOX-SGLOW-1-BOX-BIOLINGZHI',
        ])->forceDelete();
        Product::where('sku', 'DVN-BOX')->update(['current_stock' => 777]);

        $existingCsViraId = User::where('email', 'cs-vira@gmail.com')->value('id');
        $this->assertNotNull($existingCsViraId);

        // 1. First run creates accounts & activates/adds couriers
        $this->artisan('omsetin:provision-tim-aziz', [
            '--vira-password' => 'ViraProd2026!',
            '--gilang-password' => 'GilangProd2026!',
        ])->assertSuccessful();

        $team = Team::where('code', 'TIM-AZIZ')->with('activeMembers')->firstOrFail();

        $vira = $team->activeMembers->firstWhere('email', 'adv-vira@gmail.com');
        $gilang = $team->activeMembers->firstWhere('email', 'adv-gilang@gmail.com');

        $this->assertNotNull($vira);
        $this->assertNotNull($gilang);
        $this->assertTrue(Hash::check('ViraProd2026!', (string) $vira->password));
        $this->assertTrue(Hash::check('GilangProd2026!', (string) $gilang->password));

        foreach ([$vira, $gilang] as $adv) {
            $this->assertSame('member', $adv->global_role);
            $this->assertTrue((bool) $adv->is_active);
            $this->assertNotNull($adv->email_verified_at);
            $this->assertSame('advertiser', $adv->pivot->team_role);
            $this->assertTrue((bool) $adv->pivot->is_advertiser);
            $this->assertFalse((bool) $adv->pivot->is_junior_dealer);
            $this->assertTrue((bool) $adv->pivot->is_cs);
            $this->assertSame('self_cs', $adv->pivot->handling_mode);
            $this->assertTrue((bool) $adv->pivot->is_active);
        }

        // Historical cs-vira@gmail.com remains untouched
        $this->assertDatabaseHas('users', [
            'id' => $existingCsViraId,
            'email' => 'cs-vira@gmail.com',
        ]);

        // Couriers exist and are active
        foreach (['gosend' => 'GoSend', 'pos' => 'Pos Indonesia', 'shopee' => 'Shopee'] as $code => $name) {
            $courier = Courier::where('code', $code)->first();
            $this->assertNotNull($courier, "Kurir {$code} wajib ada.");
            $this->assertSame($name, $courier->name);
            $this->assertTrue((bool) $courier->is_active);
        }

        // 2. Re-running without --reset-password preserves custom passwords
        $this->artisan('omsetin:provision-tim-aziz')->assertSuccessful();
        $this->assertTrue(Hash::check('ViraProd2026!', (string) $vira->fresh()->password));
        $this->assertTrue(Hash::check('GilangProd2026!', (string) $gilang->fresh()->password));

        // 3. Adv Vira & Gilang can access order creation and see couriers + new Biolingzhi bundles in dropdown
        $expectedBundles = [
            '1-BOX-DVN-1-BOX-BIOLINGZHI' => [
                'name' => '1 Box DVN + 1 Box Biolingzhi',
                'selling_price' => 1498000.00,
                'total_box' => 2.00,
                'pv' => 432,
                'junior_dealer_cogs' => 800000.00,
                'entry_dealer_cogs' => 743000.00,
                'items' => ['DVN-BOX' => 1, 'BIOLINGZHI-BTL' => 1],
            ],
            '2-BOTOL-EROJAN-1-BOX-BIOLINGZHI' => [
                'name' => '2 Botol Erojan + 1 Box Biolingzhi',
                'selling_price' => 1950000.00,
                'total_box' => 3.00,
                'pv' => 496,
                'junior_dealer_cogs' => 1096600.00,
                'entry_dealer_cogs' => 1009600.00,
                'items' => ['EROJAN-BOX' => 2, 'BIOLINGZHI-BTL' => 1],
            ],
            '1-BOX-SGLOW-1-BOX-BIOLINGZHI' => [
                'name' => '1 Box Sglow + 1 Box Biolingzhi',
                'selling_price' => 1489000.00,
                'total_box' => 2.00,
                'pv' => 427,
                'junior_dealer_cogs' => 776000.00,
                'entry_dealer_cogs' => 719000.00,
                'items' => ['SGLOW-BOX' => 1, 'BIOLINGZHI-BTL' => 1],
            ],
        ];

        // Existing product stock in production must never be overwritten
        $this->assertSame(777, (int) Product::where('sku', 'DVN-BOX')->value('current_stock'));

        foreach ($expectedBundles as $code => $spec) {
            $bundle = ProductBundle::where('code', $code)->with('items.product')->first();
            $this->assertNotNull($bundle, "Paket {$code} wajib ada.");
            $this->assertSame($spec['name'], $bundle->name);
            $this->assertEqualsWithDelta($spec['selling_price'], (float) $bundle->selling_price, 0.01);
            $this->assertEqualsWithDelta($spec['total_box'], (float) $bundle->total_box, 0.01);
            $this->assertSame($spec['pv'], (int) $bundle->pv);
            $this->assertEqualsWithDelta($spec['junior_dealer_cogs'], (float) $bundle->junior_dealer_cogs, 0.01);
            $this->assertEqualsWithDelta($spec['entry_dealer_cogs'], (float) $bundle->entry_dealer_cogs, 0.01);
            $this->assertTrue((bool) $bundle->is_active);
            $this->assertNotNull($bundle->eligible_bonus_product_id);

            $actualItems = $bundle->items
                ->mapWithKeys(fn ($item) => [$item->product->sku => (int) $item->qty])
                ->all();
            ksort($actualItems);
            $expectedItems = $spec['items'];
            ksort($expectedItems);
            $this->assertSame($expectedItems, $actualItems);
        }

        foreach ([$vira, $gilang] as $adv) {
            $this->actingAs($adv)
                ->get(route('orders.create'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('couriers', function ($couriers) {
                        $codes = collect($couriers)->pluck('code')->all();

                        return in_array('gosend', $codes, true)
                            && in_array('pos', $codes, true)
                            && in_array('shopee', $codes, true);
                    })
                    ->where('bundles', function ($bundles) {
                        $codes = collect($bundles)->pluck('code')->all();

                        return in_array('1-BOX-DVN-1-BOX-BIOLINGZHI', $codes, true)
                            && in_array('2-BOTOL-EROJAN-1-BOX-BIOLINGZHI', $codes, true)
                            && in_array('1-BOX-SGLOW-1-BOX-BIOLINGZHI', $codes, true);
                    })
                );

            $this->actingAs($adv)
                ->get(route('cs-activity.wa.workspace'))
                ->assertOk();
        }

        // 4. Both AI order parser & Excel importer match GoSend, Pos Indonesia, Shopee & new Biolingzhi bundles
        $allCouriers = Courier::where('is_active', true)->get();
        $allBundles = ProductBundle::where('is_active', true)->get();

        $orderParser = app(NineRouterOrderParserService::class);
        $parserMethod = new ReflectionMethod($orderParser, 'matchCourier');
        $this->assertSame('gosend', $parserMethod->invoke($orderParser, 'GOSEND INSTANT', $allCouriers)?->code);
        $this->assertSame('pos', $parserMethod->invoke($orderParser, 'POS INDONESIA COD', $allCouriers)?->code);
        $this->assertSame('shopee', $parserMethod->invoke($orderParser, 'SHOPEE COD', $allCouriers)?->code);
        $this->assertSame('shopee', $parserMethod->invoke($orderParser, 'SHOOPE', $allCouriers)?->code);

        $bundleMatchMethod = new ReflectionMethod($orderParser, 'matchBundle');
        $this->assertSame('1-BOX-DVN-1-BOX-BIOLINGZHI', $bundleMatchMethod->invoke($orderParser, '1 box dvn + 1 box biolingzhi', $allBundles)?->code);
        $this->assertSame('2-BOTOL-EROJAN-1-BOX-BIOLINGZHI', $bundleMatchMethod->invoke($orderParser, '2 botol erojan + 1 box biolingzhi', $allBundles)?->code);
        $this->assertSame('1-BOX-SGLOW-1-BOX-BIOLINGZHI', $bundleMatchMethod->invoke($orderParser, '1 box sglow + 1 box biolingzhi', $allBundles)?->code);

        $xlsxImport = app(ImportAccountantReportXlsxAction::class);
        $importMethod = new ReflectionMethod($xlsxImport, 'matchCourier');
        $this->assertSame('gosend', $importMethod->invoke($xlsxImport, 'GoSend', $allCouriers)?->code);
        $this->assertSame('pos', $importMethod->invoke($xlsxImport, 'Pos Indonesia', $allCouriers)?->code);
        $this->assertSame('shopee', $importMethod->invoke($xlsxImport, 'Shopee', $allCouriers)?->code);
    }
}

