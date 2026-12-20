<?php

namespace Tests\Feature;

use App\Actions\Imports\ImportAccountantReportXlsxAction;
use App\Models\Courier;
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

        // Simulate production DB before adding Pos Indonesia & Shopee or Vira/Gilang Adv accounts
        Courier::whereIn('code', ['pos', 'shopee'])->delete();
        Courier::where('code', 'gosend')->update(['is_active' => false]);
        User::whereIn('email', ['adv-vira@gmail.com', 'adv-gilang@gmail.com'])->forceDelete();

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

        // 3. Adv Vira & Gilang can access order creation and see GoSend, Pos Indonesia, and Shopee in dropdown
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
                );

            $this->actingAs($adv)
                ->get(route('cs-activity.wa.workspace'))
                ->assertOk();
        }

        // 4. Both AI order parser & Excel importer match GoSend, Pos Indonesia, and Shopee accurately
        $allCouriers = Courier::where('is_active', true)->get();

        $orderParser = app(NineRouterOrderParserService::class);
        $parserMethod = new ReflectionMethod($orderParser, 'matchCourier');
        $this->assertSame('gosend', $parserMethod->invoke($orderParser, 'GOSEND INSTANT', $allCouriers)?->code);
        $this->assertSame('pos', $parserMethod->invoke($orderParser, 'POS INDONESIA COD', $allCouriers)?->code);
        $this->assertSame('shopee', $parserMethod->invoke($orderParser, 'SHOPEE COD', $allCouriers)?->code);
        $this->assertSame('shopee', $parserMethod->invoke($orderParser, 'SHOOPE', $allCouriers)?->code);

        $xlsxImport = app(ImportAccountantReportXlsxAction::class);
        $importMethod = new ReflectionMethod($xlsxImport, 'matchCourier');
        $this->assertSame('gosend', $importMethod->invoke($xlsxImport, 'GoSend', $allCouriers)?->code);
        $this->assertSame('pos', $importMethod->invoke($xlsxImport, 'Pos Indonesia', $allCouriers)?->code);
        $this->assertSame('shopee', $importMethod->invoke($xlsxImport, 'Shopee', $allCouriers)?->code);
    }
}

