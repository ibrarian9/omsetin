<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\Courier;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiOrderStressTest extends TestCase
{
    use RefreshDatabase;

    private function buildWaOrderBlocks(int $count): string
    {
        $blocks = [];
        for ($i = 1; $i <= $count; $i++) {
            $phone = '0812' . str_pad((string) (8000000 + $i), 8, '0', STR_PAD_LEFT);
            $blocks[] = implode("\n", [
                'INPUT KE ID AZIZ',
                '',
                "✨Nama : Customer Stress {$i}",
                '✨Usia : ' . (22 + ($i % 40)) . ' tahun',
                "✨Alamat lengkap : Jl. Stress Uji Coba No. {$i}, RT 01 RW 02",
                'TELEPON DULU SEBELUM DI ANTAR',
                '✨Kecamatan: Sukmajaya',
                '✨Kabupaten/Kota : Kota Depok',
                '✨Provinsi : Jawa Barat',
                '✨Kode Pos : 16411',
                "✨No HP : {$phone}",
                '✨Transfer bank : COD',
                '✨Pesanan: 1 Box DVN',
                'J&T EXPRESS COD FREE ONGKIR Rp25.000',
                'Total Rp999.000',
                'Dimas Ads',
                'Nabilla',
                '(O) ' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                '25 November 2026',
            ]);
        }

        return implode("\n\n", $blocks);
    }

    private function buildFakeAiJson(int $count): string
    {
        $orders = [];
        for ($i = 1; $i <= $count; $i++) {
            $orders[] = [
                'team_code' => 'TIM-AZIZ',
                'order_date' => '2026-11-25',
                'advertiser_hint' => 'Dimas Ads',
                'cs_hint' => 'Nabilla',
                'customer_name' => "Customer Stress {$i}",
                'customer_phone' => '0812' . str_pad((string) (8000000 + $i), 8, '0', STR_PAD_LEFT),
                'customer_age' => 22 + ($i % 40),
                'customer_address' => "Jl. Stress Uji Coba No. {$i}, RT 01 RW 02",
                'customer_subdistrict' => 'Sukmajaya',
                'customer_city' => 'Kota Depok',
                'customer_province' => 'Jawa Barat',
                'customer_postal_code' => '16411',
                'shipping_notes' => 'TELEPON DULU SEBELUM DI ANTAR',
                'closing_type' => 'O',
                'product_hint' => '1 Box DVN',
                'courier_hint' => 'J&T EXPRESS',
                'payment_hint' => 'COD',
                'shipping_cost' => 25000,
                'promo_other_cost' => 0,
                'tracking_number' => null,
            ];
        }

        return json_encode(['orders' => $orders], JSON_UNESCAPED_UNICODE);
    }

    public function test_stress_single_prompt_local_extraction_handles_250_orders(): void
    {
        $this->seed([
            \Database\Seeders\MasterDataSeeder::class,
            \Database\Seeders\UserAndTeamSeeder::class,
        ]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $cs = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        $rawText = $this->buildWaOrderBlocks(250);

        $startedAt = hrtime(true);
        $response = $this->actingAs($owner)->postJson('/orders/ai-import/parse', [
            'raw_text' => $rawText,
            'mode' => 'local',
            'team_id' => $team->id,
            'default_cs_user_id' => $cs->id,
        ]);
        $elapsedMs = (hrtime(true) - $startedAt) / 1e6;

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('source', 'local_parser')
            ->assertJsonCount(250, 'orders');

        $this->assertLessThan(2000, $elapsedMs, "Ekstraksi lokal 250 order memakan {$elapsedMs} ms.");
    }

    public function test_stress_single_prompt_ai_mode_100_orders_and_truncated_output_fallback(): void
    {
        $this->seed([
            \Database\Seeders\MasterDataSeeder::class,
            \Database\Seeders\UserAndTeamSeeder::class,
        ]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $cs = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        AiSetting::create([
            'provider' => '9router',
            'base_url' => 'https://herbalcarebytasya.my.id/v1',
            'api_key' => 'sk-test-stress-key',
            'default_model' => 'ag/gemini-2.5-flash',
        ]);

        // 1. 100 order dalam 1 prompt AI (respons lengkap termock)
        $fakeFull100 = $this->buildFakeAiJson(100);
        $responseMode = 'full';
        $capturedPayloadBytes = 0;

        Http::fake(function ($request) use (&$responseMode, $fakeFull100, &$capturedPayloadBytes) {
            $capturedPayloadBytes = strlen(json_encode($request->data()));
            $content = $responseMode === 'full'
                ? $fakeFull100
                : substr($this->buildFakeAiJson(60), 0, 16000); // Simulasi batas ~4.096 output tokens

            return Http::response([
                'choices' => [['message' => ['content' => $content]]],
            ], 200);
        });

        $raw100 = $this->buildWaOrderBlocks(100);
        $resFull = $this->actingAs($owner)->postJson('/orders/ai-import/parse', [
            'raw_text' => $raw100,
            'mode' => 'ai',
            'team_id' => $team->id,
            'default_cs_user_id' => $cs->id,
        ]);

        $resFull->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('source', '9router_ai')
            ->assertJsonCount(100, 'orders');

        $this->assertGreaterThan(40000, $capturedPayloadBytes);

        // 2. Simulasi output AI terpotong di ~4K tokens untuk 60 order -> harus recover penuh via local_fallback
        $responseMode = 'truncated';
        $raw60 = $this->buildWaOrderBlocks(60);

        $resTruncated = $this->actingAs($owner)->postJson('/orders/ai-import/parse', [
            'raw_text' => $raw60,
            'mode' => 'ai',
            'team_id' => $team->id,
            'default_cs_user_id' => $cs->id,
        ]);

        $resTruncated->assertOk()
            ->assertJsonPath('used_fallback', true)
            ->assertJsonPath('source', 'local_fallback')
            ->assertJsonCount(60, 'orders');
    }

    public function test_stress_sequential_20_prompts_burst_parses_300_orders(): void
    {
        $this->seed([
            \Database\Seeders\MasterDataSeeder::class,
            \Database\Seeders\UserAndTeamSeeder::class,
        ]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->firstOrFail();
        $cs = User::where('email', 'cs-viona@gmail.com')->firstOrFail();

        AiSetting::create([
            'provider' => '9router',
            'base_url' => 'https://herbalcarebytasya.my.id/v1',
            'api_key' => 'sk-test-stress-key',
            'default_model' => 'ag/gemini-2.5-flash',
        ]);

        $fake15 = $this->buildFakeAiJson(15);
        Http::fake([
            '*' => Http::response(['choices' => [['message' => ['content' => $fake15]]]], 200),
        ]);

        $raw15 = $this->buildWaOrderBlocks(15);
        $totalOrders = 0;

        for ($p = 1; $p <= 20; $p++) {
            $res = $this->actingAs($owner)->postJson('/orders/ai-import/parse', [
                'raw_text' => $raw15,
                'mode' => 'ai',
                'team_id' => $team->id,
                'default_cs_user_id' => $cs->id,
            ]);
            $res->assertOk()->assertJsonPath('ok', true)->assertJsonCount(15, 'orders');
            $totalOrders += count($res->json('orders', []));
        }

        $this->assertSame(300, $totalOrders);
    }

    public function test_stress_batch_store_100_orders_preserves_advertiser_vs_jd_cogs_tiers(): void
    {
        $this->seed([
            \Database\Seeders\MasterDataSeeder::class,
            \Database\Seeders\UserAndTeamSeeder::class,
        ]);

        $owner = User::where('global_role', 'owner')->firstOrFail();
        $team = Team::where('code', 'TIM-AZIZ')->with('activeMembers')->firstOrFail();
        $leader = User::where('email', 'de-aziz@gmail.com')->firstOrFail();
        $advModalTim = User::where('email', 'adv-nabila@gmail.com')->firstOrFail();
        $jdMember = $team->activeMembers->first(fn ($m) => (bool) ($m->pivot?->is_junior_dealer ?? false));
        $this->assertNotNull($jdMember);

        $cs = User::where('email', 'cs-viona@gmail.com')->firstOrFail();
        $bundle = ProductBundle::where('code', '1-BOX-DVN')->firstOrFail();
        $courier = Courier::firstOrFail();
        $payment = PaymentMethod::where('code', 'COD')->firstOrFail();

        $rows = [];
        for ($i = 1; $i <= 100; $i++) {
            // Rotasi 3 peran: Ketua Tim, Advertiser (Modal Tim), Junior Dealer (Modal Sendiri)
            $advUserId = match ($i % 3) {
                0 => $leader->id,
                1 => $advModalTim->id,
                2 => $jdMember->id,
            };

            $rows[] = [
                'team_id' => $team->id,
                'order_date' => '2026-11-25',
                'customer_name' => "Stress Batch Customer {$i}",
                'customer_phone' => '0813' . str_pad((string) (7000000 + $i), 8, '0', STR_PAD_LEFT),
                'customer_age' => 33,
                'customer_address' => "Jl. Kapasitas No. {$i}",
                'customer_subdistrict' => 'Sukmajaya',
                'customer_city' => 'Kota Depok',
                'customer_province' => 'Jawa Barat',
                'customer_postal_code' => '16411',
                'cs_user_id' => $cs->id,
                'advertiser_user_id' => $advUserId,
                'closing_type' => 'O',
                'lead_source_code' => 'META-ADS',
                'product_bundle_id' => $bundle->id,
                'courier_id' => $courier->id,
                'payment_method_id' => $payment->id,
                'shipping_cost' => 20000,
                'promo_other_cost' => 0,
                'shipping_status' => 'terkirim',
            ];
        }

        $this->actingAs($owner)->post('/orders/batch-store', [
            'orders' => $rows,
        ])->assertRedirect('/orders');

        $inserted = Order::withoutGlobalScopes()
            ->where('order_date', '2026-11-25')
            ->where('customer_id', '>', 0)
            ->get();

        $this->assertGreaterThanOrEqual(100, $inserted->count());
        $this->assertSame(
            $inserted->count(),
            $inserted->pluck('order_number')->unique()->count(),
            'Seluruh nomor order hasil batch store harus unik tanpa bentrok.'
        );

        // Pastikan Ketua Tim = entry_dealer (belum_sampai), Advertiser = junior_dealer (belum_sampai), JD Modal Sendiri = junior_dealer (siap_cair)
        $advOrders = $inserted->where('advertiser_user_id', $advModalTim->id);
        $jdOrders = $inserted->where('advertiser_user_id', $jdMember->id);
        $leaderOrders = $inserted->where('advertiser_user_id', $leader->id);

        $this->assertTrue($leaderOrders->every(fn ($o) => $o->cogs_tier === 'entry_dealer' && (float) $o->cogs_total === 481000.0 && $o->jd_payout_status === 'belum_sampai'));
        $this->assertTrue($advOrders->every(fn ($o) => $o->cogs_tier === 'junior_dealer' && (float) $o->cogs_total === 511000.0 && $o->jd_payout_status === 'belum_sampai'));
        $this->assertTrue($jdOrders->every(fn ($o) => $o->cogs_tier === 'junior_dealer' && (float) $o->cogs_total === 511000.0 && $o->jd_payout_status === 'siap_cair'));
    }
}

