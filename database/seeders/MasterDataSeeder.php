<?php

namespace Database\Seeders;

use App\Models\AdPlatform;
use App\Models\Courier;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use Illuminate\Database\Seeder;

class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Ekspedisi / Kurir
        $couriers = [
            ['code' => 'jne', 'name' => 'JNE Express', 'tracking_url_template' => 'https://www.jne.co.id/id/tracking/trace/{tracking_number}', 'default_return_shipping_multiplier' => 2.00],
            ['code' => 'jnt', 'name' => 'J&T Express', 'tracking_url_template' => 'https://www.jet.co.id/track?awb={tracking_number}', 'default_return_shipping_multiplier' => 2.00],
            ['code' => 'lion', 'name' => 'Lion Parcel', 'tracking_url_template' => 'https://lionparcel.com/track/{tracking_number}', 'default_return_shipping_multiplier' => 2.00],
            ['code' => 'spx', 'name' => 'SPX Express', 'tracking_url_template' => 'https://spx.co.id/track?tracking_number={tracking_number}', 'default_return_shipping_multiplier' => 2.00],
            ['code' => 'ninja', 'name' => 'Ninja Xpress', 'tracking_url_template' => 'https://www.ninjaxpress.co/id-id/tracking?id={tracking_number}', 'default_return_shipping_multiplier' => 2.00],
            ['code' => 'sicepat', 'name' => 'SiCepat Ekspres', 'tracking_url_template' => 'https://www.sicepat.com/checkAwb/{tracking_number}', 'default_return_shipping_multiplier' => 2.00],
            ['code' => 'sameday', 'name' => 'SameDay Delivery', 'tracking_url_template' => 'https://cekresi.com/?noresi={tracking_number}', 'default_return_shipping_multiplier' => 1.00, 'is_active' => true],
            ['code' => 'gosend', 'name' => 'GoSend', 'tracking_url_template' => 'https://cekresi.com/?noresi={tracking_number}', 'default_return_shipping_multiplier' => 1.00, 'is_active' => true],
            ['code' => 'pos', 'name' => 'Pos Indonesia', 'tracking_url_template' => 'https://www.posindonesia.co.id/id/tracking/{tracking_number}', 'default_return_shipping_multiplier' => 2.00, 'is_active' => true],
            ['code' => 'shopee', 'name' => 'Shopee', 'tracking_url_template' => 'https://spx.co.id/track?tracking_number={tracking_number}', 'default_return_shipping_multiplier' => 2.00, 'is_active' => true],
        ];
        foreach ($couriers as $courier) {
            Courier::updateOrCreate(['code' => $courier['code']], $courier);
        }

        // 2. Metode Pembayaran & Aturan Biaya (COD Fee 3% + PPN 11% dari fee = 3.33% sesuai sheet contoh)
        $paymentMethods = [
            ['code' => 'COD', 'name' => 'Cash On Delivery (COD)', 'fee_percent' => 0.0300, 'tax_on_fee_percent' => 0.1100, 'requires_payout_reconciliation' => true],
            ['code' => 'TRANSFER', 'name' => 'Transfer Bank Manual', 'fee_percent' => 0.0000, 'tax_on_fee_percent' => 0.0000, 'requires_payout_reconciliation' => false],
            ['code' => 'CC', 'name' => 'Kartu Kredit (CC)', 'fee_percent' => 0.0300, 'tax_on_fee_percent' => 0.0000, 'requires_payout_reconciliation' => false],
            ['code' => 'TIKTOK', 'name' => 'TikTok Shop Settlement', 'fee_percent' => 0.0000, 'tax_on_fee_percent' => 0.0000, 'requires_payout_reconciliation' => true],
        ];
        foreach ($paymentMethods as $pm) {
            PaymentMethod::updateOrCreate(['code' => $pm['code']], $pm);
        }

        // 3. Platform Iklan Berbayar (PPN Iklan Default 1% sesuai sheet contoh)
        $adPlatforms = [
            ['code' => 'meta_ads', 'name' => 'Meta Ads (Facebook & Instagram)', 'default_tax_percent' => 1.00],
            ['code' => 'tiktok_ads', 'name' => 'TikTok Ads', 'default_tax_percent' => 1.00],
            ['code' => 'google_ads', 'name' => 'Google Ads', 'default_tax_percent' => 1.00],
        ];
        foreach ($adPlatforms as $platform) {
            AdPlatform::updateOrCreate(['code' => $platform['code']], $platform);
        }

        // 4. Master Produk Dasar (Base SKU Gudang) mengacu ke sheet Produkv2 (Junior Dealer, Entry Dealer, & PV per unit)
        $products = [
            ['sku' => 'DVN-BOX', 'name' => 'DVN Collagen Drink Box', 'type' => 'main', 'box_equivalent' => 1.00, 'pv' => 265, 'base_selling_price' => 999000.00, 'base_cogs_price' => 481000.00, 'junior_dealer_cogs' => 511000.00, 'entry_dealer_cogs' => 481000.00, 'current_stock' => 1500],
            ['sku' => 'SGLOW-BOX', 'name' => 'Sglow Box', 'type' => 'main', 'box_equivalent' => 1.00, 'pv' => 260, 'base_selling_price' => 990000.00, 'base_cogs_price' => 457000.00, 'junior_dealer_cogs' => 487000.00, 'entry_dealer_cogs' => 457000.00, 'current_stock' => 1500],
            ['sku' => 'EROJAN-BOX', 'name' => 'Erojan Botol', 'type' => 'main', 'box_equivalent' => 1.00, 'pv' => 199, 'base_selling_price' => 769000.00, 'base_cogs_price' => 373800.00, 'junior_dealer_cogs' => 403800.00, 'entry_dealer_cogs' => 373800.00, 'current_stock' => 1500],
            ['sku' => 'NOVIA-BOX', 'name' => 'Novia Box', 'type' => 'main', 'box_equivalent' => 1.00, 'pv' => 260, 'base_selling_price' => 990000.00, 'base_cogs_price' => 466000.00, 'junior_dealer_cogs' => 496000.00, 'entry_dealer_cogs' => 466000.00, 'current_stock' => 1500],
            ['sku' => 'COFFIY-BOX', 'name' => 'Coffiy Box', 'type' => 'main', 'box_equivalent' => 1.00, 'pv' => 171, 'base_selling_price' => 659000.00, 'base_cogs_price' => 354000.00, 'junior_dealer_cogs' => 384000.00, 'entry_dealer_cogs' => 354000.00, 'current_stock' => 1500],
            ['sku' => 'COFFIY-5S', 'name' => '5S Coffiy (Sachet)', 'type' => 'main', 'box_equivalent' => 0.50, 'pv' => 93, 'base_selling_price' => 359000.00, 'base_cogs_price' => 187500.00, 'junior_dealer_cogs' => 202500.00, 'entry_dealer_cogs' => 187500.00, 'current_stock' => 2000],
            ['sku' => 'COFFIY-1S', 'name' => '1S Coffiy (Sachet)', 'type' => 'main', 'box_equivalent' => 0.10, 'pv' => 26, 'base_selling_price' => 99000.00, 'base_cogs_price' => 40000.00, 'junior_dealer_cogs' => 50000.00, 'entry_dealer_cogs' => 40000.00, 'current_stock' => 3000],
            ['sku' => 'BIOLINGZHI-BTL', 'name' => 'Biolingzhi Botol', 'type' => 'main', 'box_equivalent' => 1.00, 'pv' => 167, 'base_selling_price' => 499000.00, 'base_cogs_price' => 262000.00, 'junior_dealer_cogs' => 289000.00, 'entry_dealer_cogs' => 262000.00, 'current_stock' => 1500],
            ['sku' => 'MERCH-TUMBLER', 'name' => 'Tumbler Eksklusif (Bonus Merchandise)', 'type' => 'merchandise', 'box_equivalent' => 0.00, 'pv' => 0, 'base_selling_price' => 0.00, 'base_cogs_price' => 30000.00, 'junior_dealer_cogs' => 30000.00, 'entry_dealer_cogs' => 30000.00, 'current_stock' => 800],
            ['sku' => 'MERCH-SCARF', 'name' => 'Scarf Eksklusif (Bonus Merchandise)', 'type' => 'merchandise', 'box_equivalent' => 0.00, 'pv' => 0, 'base_selling_price' => 0.00, 'base_cogs_price' => 25000.00, 'junior_dealer_cogs' => 25000.00, 'entry_dealer_cogs' => 25000.00, 'current_stock' => 800],
        ];

        $productModels = [];
        foreach ($products as $p) {
            $productModels[$p['sku']] = Product::updateOrCreate(['sku' => $p['sku']], $p);
        }

        $tumblerId = $productModels['MERCH-TUMBLER']->id;

        // 5. Katalog Lengkap Sheet Produkv2 (Report Akuntan Aziz Terbaru.xlsx) dengan 100% PV terisi:
        //    [code, name, selling_price (Omset), total_box, pv, junior_dealer_cogs (Advertiser/JD), entry_dealer_cogs (Ketua Tim)]
        $catalog = [
            ['1-BOX-DVN', '1 Box DVN', 999000, 1.00, 265, 511000, 481000],
            ['2-BOX-DVN', '2 Box DVN', 1998000, 2.00, 530, 1022000, 962000],
            ['3-BOX-DVN', '3 Box DVN', 2997000, 3.00, 795, 1533000, 1443000],
            ['2-BOX-DVN-2-BOX-SGLOW', '2 Box DVN + 2 Box Sglow', 3803000, 4.00, 960, 1996000, 1876000],
            ['1-EROJAN', '1 Botol Erojan', 769000, 1.00, 199, 403800, 373800],
            ['2-BOTOL-EROJAN', '2 Botol Erojan', 1451000, 2.00, 329, 807600, 747600],
            ['3-BOTOL-EROJAN', '3 Botol Erojan', 2133000, 3.00, 479, 1211400, 1121400],
            ['1-SC-COFFIY', '1 SC Coffiy', 99000, 0.10, 26, 50000, 40000],
            ['2-SC-COFFIY', '2 SC Coffiy', 186800, 0.20, 42, 100000, 80000],
            ['3-SC-COFFIY', '3 SC Coffiy', 274600, 0.30, 62, 150000, 120000],
            ['5S-COFFIY', '5 SC Coffiy', 359000, 0.50, 93, 202500, 187500],
            ['1-BOX-COFFIY', '1 Box Coffiy', 659000, 1.00, 171, 384000, 354000],
            ['2-BOX-COFFIY', '2 Box Coffiy', 1245000, 2.00, 342, 768000, 708000],
            ['3-BOX-COFFIY', '3 Box Coffiy', 1830000, 3.00, 513, 1152000, 1062000],
            ['6-BOX-COFFIY', '6 Box Coffiy', 3585000, 6.00, 1026, 2304000, 2124000],
            ['1-BOX-SGLOW', '1 Box Sglow', 990000, 1.00, 260, 487000, 457000],
            ['2-BOX-SGLOW', '2 Box Sglow', 1805000, 2.00, 430, 974000, 914000],
            ['3-BOX-SGLOW', '3 Box Sglow', 2614500, 3.00, 795, 1461000, 1371000],
            ['1-BOX-NOVIA', '1 Box Novia', 990000, 1.00, 260, 496000, 466000],
            ['2-BOX-NOVIA', '2 Box Novia', 1805000, 2.00, 430, 992000, 932000],
            ['1-BOTOL-BIOLINGZHI', '1 Botol Biolingzhi', 499000, 1.00, 167, 289000, 262000],
            ['2-BOTOL-BIOLINGZHI', '2 Botol Biolingzhi', 939000, 2.00, 334, 578000, 524000],
            ['3-BOTOL-BIOLINGZHI', '3 Botol Biolingzhi', 1379000, 3.00, 501, 867000, 786000],
            ['1-BOTOL-EROJAN-1-BOX-COFFIY', '1 Botol Erojan + 1 Box Coffiy', 1178000, 2.00, 305, 688800, 623800],
            ['1-BOTOL-EROJAN-1-BOX-COFFIY-NORM', '1 Botol Erojan + 1 Box Coffiy norm', 1428000, 2.00, 305, 787800, 727800],
            ['1-BOTOL-EROJAN-2-BOX-COFFIY', '1 Botol Erojan + 2 Box Coffiy', 2014000, 3.00, 476, 1171800, 1081800],
            ['1-BOTOL-EROJAN-1-SC-COFFIY', '1 Botol Erojan + 1 Sc Coffiy', 838000, 1.00, 217, 453800, 403800],
            ['1-BOTOL-EROJAN-1-SC-COFFIY-NORM', '1 Botol Erojan + 1 SC Coffiy norm', 868000, 1.00, 217, 453800, 413800],
            ['1-BOTOL-EROJAN-2-SC-COFFIY', '1 Botol Erojan + 2 Sc Coffiy', 955800, 1.20, 241, 503800, 453800],
            ['1-BOTOL-EROJAN-3-SC-COFFIY', '1 Botol Erojan + 3 Sc Coffiy', 967000, 4.00, 261, 553800, 493800],
            ['1-BOTOL-EROJAN-5-SC-COFFIY', '1 Botol Erojan + 5 Sc Coffiy', 993000, 1.00, 257, 606300, 508800],
            ['2-BOTOL-EROJAN-1-BOX-COFFIY', '2 Botol Erojan + 1 Box Coffiy', 1860000, 3.00, 435, 1092600, 997600],
            ['2-BOTOL-EROJAN-1-BOX-COFFIY-NORMAL', '2 Botol Erojan + 1 Box Coffiy Normal', 2110000, 3.00, 435, 1191600, 1101600],
            ['2-BOTOL-EROJAN-1-SC-COFFIY', '2 Botol Erojan + 1 Sc Coffiy', 1520000, 2.00, 355, 857600, 787600],
            ['2-BOTOL-EROJAN-5-SC-COFFIY', '2 Botol Erojan + 5 Sc Coffiy', 1675000, 2.00, 387, 1010100, 935100],
            ['2-BOTOL-EROJAN-1-BOX-COFFIY-TUMBLER', '2 Botol Erojan + 1 Box Coffiy + Tumbler', 2198000, 3.00, 435, 1191600, 1127600],
            ['2-BOTOL-EROJAN-2-BOX-COFFIY', '2 Botol Erojan + 2 Box Coffiy', 2519000, 4.00, 606, 1476600, 1351600],
            ['3-BOTOL-EROJAN-1-BOX-COFFIY', '3 Botol Erojan + 1 Box Coffiy', 2542000, 4.00, 585, 1496400, 1371400],
            ['3-BOTOL-EROJAN-2-BOX-COFFIY', '3 Botol Erojan + 2 Box Coffiy', 3201000, 5.00, 756, 1880400, 1725400],
            ['3-BOTOL-EROJAN-3-BOX-COFFIY', '3 Botol Erojan + 3 Box Coffiy', 3360000, 6.00, 756, 2066400, 1871400],
            ['3-BOTOL-EROJAN-1-SC-COFFIY', '3 Botol Erojan + 1 Sc Coffiy', 2202000, 3.00, 479, 1261400, 1161400],
            ['3-BOTOL-EROJAN-5-SC-COFFIY', '3 Botol Erojan + 5 Sc Coffiy', 2357000, 3.00, 537, 1413900, 1308900],
            ['1-BOTOL-EROJAN-1-BOX-COFFIY-1-BOTOL-BIOLINGZHI', '1 Botol Erojan + 1 Box Coffiy + 1 Botol Biolingzhi', 1677000, 3.00, 472, 977800, 885800],
            ['2-BOTOL-EROJAN-1-BOX-DVN-1-BOX-BIOLINGZHI', '2 Botol Erojan + 1 Box DVN + 1 Box Biolingzhi', 2949000, 4.00, 761, 1607600, 1490600],
            ['2-BOTOL-EROJAN-1-BOX-COFFIY-1-BOX-SGLOW', '2 Botol Erojan + 1 Box Coffiy + 1 Box Sglow', 2850000, 4.00, 695, 1579600, 1454600],
            ['1-BOTOL-EROJAN-1-BOX-COFFIY-1-BLZ-PRO-1-BOX-NOVIA', '1 Botol Erojan + 1 Box Coffiy + 1 BLZ PRO + 1 Box Novia', 2667000, 4.00, 732, 1473800, 1351800],
            ['1-BOTOL-EROJAN-1-BOX-COFFIY-1-BOX-NOVIA', '1 Botol Erojan + 1 Box Coffiy + 1 Box Novia', 2168000, 3.00, 565, 1184800, 1089800],
            ['1-BOTOL-EROJAN-1-BOX-COFFIY-1-BOX-SGLOW', '1 Botol Erojan + 1 Box Coffiy + 1 Box Sglow', 2168000, 3.00, 565, 1175800, 1080800],
            ['1-BOTOL-EROJAN-1-BOX-SGLOW', '1 Botol Erojan + 1 Box Sglow', 1759000, 2.00, 459, 890800, 830800],
            ['1-BOTOL-EROJAN-1-BOTOL-BIOLINGZHI-1-BOX-NOVIA', '1 Botol Erojan + 1 Botol Biolingzhi + 1 Box Novia', 2339000, 3.00, 618, 1188800, 1101800],
            ['1-BOTOL-EROJAN-1-BOX-NOVIA', '1 Botol Erojan + 1 Box Novia', 1759000, 2.00, 459, 899800, 839800],
            ['1-BOTOL-EROJAN-1-BOTOL-BIOLINGZHI', '1 Botol Erojan + 1 Botol Biolingzhi', 1268000, 2.00, 358, 692800, 635800],
            ['1-BOTOL-EROJAN-2-BOTOL-BIOLINGZHI', '1 Botol Erojan + 2 Botol Biolingzhi', 1708000, 3.00, 525, 981800, 897800],
            ['2-BOTOL-EROJAN-1-BOX-BIOLINGZHI', '2 Botol Erojan + 1 Box Biolingzhi', 1950000, 3.00, 496, 1096600, 1009600],
            ['2-BOTOL-EROJAN-2-BOX-BIOLINGZHI', '2 Botol Erojan + 2 Box Biolingzhi', 2390000, 4.00, 663, 1385600, 1271600],
            ['1-BOX-DVN-1-BOX-BIOLINGZHI', '1 Box DVN + 1 Box Biolingzhi', 1498000, 2.00, 432, 800000, 743000],
            ['1-BOX-SGLOW-1-BOX-BIOLINGZHI', '1 Box Sglow + 1 Box Biolingzhi', 1489000, 2.00, 427, 776000, 719000],
            ['1-DVN-1-EROJAN', '1 Botol Erojan + 1 Box DVN', 1768000, 2.00, 464, 914800, 854800],
            ['DISC-1-BOX-DVN', 'Disc 1 Box DVN', 974000, 1.00, 265, 511000, 481000],
            ['DISC-2-BOX-DVN', 'Disc 2 Box DVN', 1948000, 2.00, 530, 1022000, 962000],
            ['DISC-1-BOX-SGLOW', 'Disc 1 Box Sglow', 965000, 1.00, 260, 487000, 457000],
            ['DISC-2-BOX-SGLOW', 'Disc 2 Box Sglow', 1755000, 2.00, 430, 974000, 914000],
            ['DISC-1-BOX-NOVIA', 'Disc 1 Box Novia', 965000, 1.00, 260, 496000, 466000],
            ['DISC-2-BOX-NOVIA', 'Disc 2 Box Novia', 1755000, 2.00, 430, 992000, 932000],
            ['DISC-1-BOX-DVN-1-BOX-SGLOW', 'Disc 1 Box DVN + 1 Box Sglow', 1939000, 2.00, 511, 998000, 938000],
            ['DISC-1-BOX-DVN-1-BOX-NOVIA', 'Disc 1 Box DVN + 1 Box Novia', 1939000, 2.00, 525, 1007000, 947000],
            ['DISC-1-BOTOL-EROJAN-1-BOX-SGLOW', 'Disc 1 Botol Erojan + 1 Box Sglow', 1709000, 2.00, 445, 890800, 830800],
            ['DISC-1-BOTOL-EROJAN', 'Disc 1 Botol Erojan', 744000, 1.00, 199, 403800, 373800],
            ['DISC-2-BOTOL-EROJAN', 'Disc 2 Botol Erojan', 1426000, 2.00, 329, 807600, 747600],
            ['DISC-3-BOTOL-EROJAN', 'Disc 3 Botol Erojan', 2083000, 3.00, 479, 1211400, 1121400],
            ['DISC-1-BOX-COFFIY', 'Disc 1 Box Coffiy', 634000, 1.00, 171, 384000, 354000],
            ['DISC-2-BOX-COFFIY', 'Disc 2 Box Coffiy', 1220000, 2.00, 342, 768000, 708000],
            ['DISC-3-BOX-COFFIY', 'Disc 3 Box Coffiy', 1780000, 3.00, 513, 1152000, 1062000],
            ['2-DVN-1-SGLOW', '2 Box DVN + 1 Box Sglow', 2988000, 3.00, 790, 1509000, 1419000],
            ['1-DVN-1-SGLOW', '1 Box DVN + 1 Box Sglow', 1989000, 2.00, 511, 998000, 938000],
            ['1-DVN-1-NOVIA', '1 Box DVN + 1 Box Novia', 1989000, 2.00, 525, 1007000, 947000],
            ['1-BOX-SGLOW-1-BOX-NOVIA', '1 Box Sglow + 1 Box Novia', 1980000, 2.00, 520, 983000, 923000],
            ['2-BOX-DVN-1-BOX-SGLOW-1-BOX-NOVIA', '2 Box DVN + 1 Box Sglow + 1 Box Novia', 3978000, 4.00, 1050, 2005000, 1885000],
            ['2-BOX-SGLOW-1-BOX-DVN-1-BOX-NOVIA', '2 Box Sglow + 1 Box DVN + 1 Box Novia', 3794000, 4.00, 944, 1981000, 1861000],
        ];

        foreach ($catalog as [$code, $name, $selling, $box, $pv, $junior, $entry]) {
            $bundle = ProductBundle::updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'selling_price' => $selling,
                    'cogs_price' => $entry,
                    'junior_dealer_cogs' => $junior,
                    'entry_dealer_cogs' => $entry,
                    'total_box' => $box,
                    'pv' => $pv,
                    'eligible_bonus_product_id' => ($box >= 2.00 || str_contains(strtolower($name), 'tumbler')) ? $tumblerId : null,
                    'is_active' => true,
                ]
            );

            $this->syncBundleItems($bundle, $name, $productModels);
        }
    }

    /**
     * Parse bundle components from bundle name and sync product_bundle_items.
     */
    protected function syncBundleItems(ProductBundle $bundle, string $name, array $productModels): void
    {
        $parts = explode('+', $name);
        $qtyBySku = [];

        foreach ($parts as $part) {
            $lower = strtolower(trim($part));
            $qty = 1;
            if (preg_match('/(\d+)/', $lower, $m)) {
                $qty = (int) $m[1];
            }

            $sku = null;
            if (str_contains($lower, 'dvn')) {
                $sku = 'DVN-BOX';
            } elseif (str_contains($lower, 'erojan')) {
                $sku = 'EROJAN-BOX';
            } elseif (str_contains($lower, 'sglow')) {
                $sku = 'SGLOW-BOX';
            } elseif (str_contains($lower, 'novia')) {
                $sku = 'NOVIA-BOX';
            } elseif (str_contains($lower, 'biolingzhi') || str_contains($lower, 'blz')) {
                $sku = 'BIOLINGZHI-BTL';
            } elseif (str_contains($lower, 'tumbler')) {
                $sku = 'MERCH-TUMBLER';
            } elseif (str_contains($lower, 'coffiy')) {
                if (str_contains($lower, '5 sc') || str_contains($lower, '5s')) {
                    $sku = 'COFFIY-5S';
                    $qty = 1;
                } elseif (str_contains($lower, 'sc')) {
                    $sku = 'COFFIY-1S';
                } else {
                    $sku = 'COFFIY-BOX';
                }
            }

            if ($sku && isset($productModels[$sku])) {
                $qtyBySku[$sku] = ($qtyBySku[$sku] ?? 0) + max(1, $qty);
            }
        }

        foreach ($qtyBySku as $sku => $qty) {
            ProductBundleItem::updateOrCreate(
                [
                    'product_bundle_id' => $bundle->id,
                    'product_id' => $productModels[$sku]->id,
                ],
                ['qty' => $qty]
            );
        }
    }
}
