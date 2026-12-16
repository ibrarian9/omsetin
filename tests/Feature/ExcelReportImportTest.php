<?php

namespace Tests\Feature;

use App\Models\AdDailyMetric;
use App\Models\DailyFinancialSnapshot;
use App\Models\Order;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\UserAndTeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ExcelReportImportTest extends TestCase
{
    use RefreshDatabase;

    protected function makeUploadedXlsx(string $filename): UploadedFile
    {
        $sourcePath = base_path($filename);
        $this->assertFileExists($sourcePath, "Fixture Excel tidak ditemukan: {$sourcePath}");

        $tmpPath = tempnam(sys_get_temp_dir(), 'xlsx_test_');
        copy($sourcePath, $tmpPath);

        return new UploadedFile(
            $tmpPath,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    public function test_excel_import_page_renders_for_authorized_user(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);
        $owner = User::where('global_role', 'owner')->firstOrFail();

        $this->actingAs($owner)
            ->get(route('orders.excel-import'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Orders/ExcelImport')
                ->has('teams')
                ->has('adPlatforms')
                ->where('permissions.can_import_ad_metrics', true)
                ->where('permissions.can_import_products', true)
            );
    }

    public function test_full_report_akuntan_aziz_terbaru_xlsx_imports_all_portions_and_skips_duplicates_on_reupload(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $azizLeader = User::where('email', 'de-aziz@gmail.com')->firstOrFail();

        // 1. Preview on empty DB: detects November2026 (269 orders, 30 ads) + Desember 2026 (80 orders, 13 ads)
        $previewRes = $this->actingAs($owner)
            ->post(route('orders.excel-import.preview'), [
                'file' => $this->makeUploadedXlsx('Report Akuntan Aziz Terbaru.xlsx'),
                'team_id' => $team->id,
                'advertiser_user_id' => $azizLeader->id,
                'import_orders' => 1,
                'import_ad_metrics' => 1,
                'import_products' => 1,
            ]);

        $previewRes->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('summary.orders.total', 349)
            ->assertJsonPath('summary.orders.new', 349)
            ->assertJsonPath('summary.orders.duplicate', 0)
            ->assertJsonPath('summary.orders.invalid', 0)
            ->assertJsonPath('summary.ad_metrics.total', 43)
            ->assertJsonPath('summary.ad_metrics.new', 43)
            ->assertJsonPath('summary.ad_metrics.duplicate', 0);

        // Ensure preview is strictly read-only
        $this->assertSame(0, Order::withoutGlobalScopes()->where('team_id', $team->id)->count());
        $this->assertSame(0, AdDailyMetric::withoutGlobalScopes()->where('team_id', $team->id)->count());

        // 2. Execute partial import for Desember 2026 ONLY first
        $decRes = $this->actingAs($owner)
            ->post(route('orders.excel-import.execute'), [
                'file' => $this->makeUploadedXlsx('Report Akuntan Aziz Terbaru.xlsx'),
                'team_id' => $team->id,
                'advertiser_user_id' => $azizLeader->id,
                'selected_sheets' => ['Desember 2026'],
                'import_orders' => 1,
                'import_ad_metrics' => 1,
                'import_products' => 1,
            ]);

        $decRes->assertOk()
            ->assertJsonPath('executed', true)
            ->assertJsonPath('summary.orders.imported', 80)
            ->assertJsonPath('summary.orders.duplicate', 0)
            ->assertJsonPath('summary.ad_metrics.imported', 13);

        $this->assertSame(80, Order::withoutGlobalScopes()->where('team_id', $team->id)->count());
        $this->assertSame(13, AdDailyMetric::withoutGlobalScopes()->where('team_id', $team->id)->count());

        // 3. Upload FULL workbook again (Nov + Dec): Dec 80 orders + 13 ads auto-skipped, ONLY Nov 269 orders + 30 ads imported!
        $fullRes = $this->actingAs($owner)
            ->post(route('orders.excel-import.execute'), [
                'file' => $this->makeUploadedXlsx('Report Akuntan Aziz Terbaru.xlsx'),
                'team_id' => $team->id,
                'advertiser_user_id' => $azizLeader->id,
                'import_orders' => 1,
                'import_ad_metrics' => 1,
                'import_products' => 1,
            ]);

        $fullRes->assertOk()
            ->assertJsonPath('summary.orders.total', 349)
            ->assertJsonPath('summary.orders.imported', 269)
            ->assertJsonPath('summary.orders.duplicate', 80)
            ->assertJsonPath('summary.ad_metrics.imported', 30)
            ->assertJsonPath('summary.ad_metrics.duplicate', 13);

        $this->assertSame(349, Order::withoutGlobalScopes()->where('team_id', $team->id)->count());
        $this->assertSame(43, AdDailyMetric::withoutGlobalScopes()->where('team_id', $team->id)->count());
        $this->assertGreaterThan(0, DailyFinancialSnapshot::withoutGlobalScopes()->where('team_id', $team->id)->count());

        // Verify PV and active metrics were computed properly
        $novActivePv = (int) Order::withoutGlobalScopes()
            ->where('team_id', $team->id)
            ->whereBetween('order_date', ['2026-11-01', '2026-11-30'])
            ->where('shipping_status', '!=', 'return')
            ->sum('total_pv');
        $this->assertSame(81133, $novActivePv);

        // 4. Upload FULL workbook a third time: 100% skipped (0 imported, 349 order duplicates, 43 ad duplicates)!
        $reuploadRes = $this->actingAs($owner)
            ->post(route('orders.excel-import.execute'), [
                'file' => $this->makeUploadedXlsx('Report Akuntan Aziz Terbaru.xlsx'),
                'team_id' => $team->id,
                'advertiser_user_id' => $azizLeader->id,
                'import_orders' => 1,
                'import_ad_metrics' => 1,
                'import_products' => 1,
            ]);

        $reuploadRes->assertOk()
            ->assertJsonPath('summary.orders.imported', 0)
            ->assertJsonPath('summary.orders.duplicate', 349)
            ->assertJsonPath('summary.ad_metrics.imported', 0)
            ->assertJsonPath('summary.ad_metrics.duplicate', 43);

        $this->assertSame(349, Order::withoutGlobalScopes()->where('team_id', $team->id)->count());
        $this->assertSame(43, AdDailyMetric::withoutGlobalScopes()->where('team_id', $team->id)->count());
    }

    public function test_contoh_xlsx_maps_space_closing_types_cod_matched_and_fallback_cs(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $azizLeader = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $fallbackCs = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $res = $this->actingAs($owner)
            ->post(route('orders.excel-import.execute'), [
                'file' => $this->makeUploadedXlsx('contoh.xlsx'),
                'team_id' => $team->id,
                'advertiser_user_id' => $azizLeader->id,
                'fallback_cs_user_id' => $fallbackCs->id,
                'selected_sheets' => ['AGUSTUS ERO+COFFIY'],
                'import_orders' => 1,
                'import_ad_metrics' => 1,
                'import_products' => 1,
            ]);

        $res->assertOk()
            ->assertJsonPath('summary.orders.total', 148)
            ->assertJsonPath('summary.orders.invalid', 1) // Row 119 Raymond in Excel has blank phone cell
            ->assertJsonPath('summary.orders.imported', 147)
            ->assertJsonPath('summary.ad_metrics.imported', 31);

        // Verify 'R DB' mapped to 'R_DB' and Dana=1 mapped to reconciliation_status='matched'
        $this->assertGreaterThan(
            0,
            Order::withoutGlobalScopes()->where('team_id', $team->id)->where('closing_type', 'R_DB')->count()
        );
        $this->assertGreaterThan(
            0,
            Order::withoutGlobalScopes()->where('team_id', $team->id)->where('reconciliation_status', 'matched')->count()
        );
        $this->assertDatabaseHas('ad_daily_metrics', [
            'team_id' => $team->id,
            'campaign_name' => 'Melangkah',
        ]);
    }

    public function test_cs_cannot_import_into_unauthorized_team_and_other_cs_rows_are_blocked(): void
    {
        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $csViona = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $teamAziz = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $teamBerry = Team::where('code', 'TIM-BERRY')->firstOrFail();

        // Cross-team upload blocked with 403
        $this->actingAs($csViona)
            ->post(route('orders.excel-import.preview'), [
                'file' => $this->makeUploadedXlsx('Report Akuntan Aziz Terbaru.xlsx'),
                'team_id' => $teamBerry->id,
            ])
            ->assertForbidden();

        // Within own team, CS locked to self only gets her own rows as 'new' and other CS rows flagged 'invalid'
        $ownTeamPreview = $this->actingAs($csViona)
            ->post(route('orders.excel-import.preview'), [
                'file' => $this->makeUploadedXlsx('Report Akuntan Aziz Terbaru.xlsx'),
                'team_id' => $teamAziz->id,
                'selected_sheets' => ['Desember 2026'],
            ]);

        $ownTeamPreview->assertOk();
        $summary = $ownTeamPreview->json('summary.orders');
        $this->assertGreaterThan(0, $summary['new']);
        $this->assertGreaterThan(0, $summary['invalid']);
        $this->assertSame(80, $summary['total']);
    }

    public function test_legacy_shifted_column_workbooks_parse_orders_and_ppn_inclusive_ads(): void
    {
        if (! file_exists(base_path('Orderan Closing Aziz 2025.xlsx'))) {
            $this->markTestSkipped('Fixture Orderan Closing Aziz 2025.xlsx tidak tersedia.');
        }

        $this->seed([MasterDataSeeder::class, UserAndTeamSeeder::class]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $azizLeader = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $fallbackCs = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $res = $this->actingAs($owner)
            ->post(route('orders.excel-import.preview'), [
                'file' => $this->makeUploadedXlsx('Orderan Closing Aziz 2025.xlsx'),
                'team_id' => $team->id,
                'advertiser_user_id' => $azizLeader->id,
                'fallback_cs_user_id' => $fallbackCs->id,
                'selected_sheets' => ['desember2025'],
                'import_orders' => 1,
                'import_ad_metrics' => 1,
                'import_products' => 1,
            ]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('summary.orders.total', 393)
            ->assertJsonPath('summary.ad_metrics.total', 31)
            ->assertJsonPath('preview.ad_metrics.0.account_label', 'Iklan Harian + Ppn')
            ->assertJsonPath('preview.ad_metrics.0.total_spend_with_tax', 3822383)
            ->assertJsonPath('preview.ad_metrics.0.total_chats', 41)
            ->assertJsonPath('preview.ad_metrics.0.tax_percent', 1);
    }
}
