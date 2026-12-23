<?php

namespace App\Console\Commands;

use App\Models\Courier;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\Team;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ProvisionTimAzizProductionCommand extends Command
{
    protected $signature = 'omsetin:provision-tim-aziz
        {--vira-email=adv-vira@gmail.com : Email akun Adv Vira (CS Mandiri)}
        {--gilang-email=adv-gilang@gmail.com : Email akun Adv Gilang (CS Mandiri)}
        {--vira-password= : Password akun Adv Vira (opsional; default memakai --default-password saat akun baru dibuat)}
        {--gilang-password= : Password akun Adv Gilang (opsional; default memakai --default-password saat akun baru dibuat)}
        {--default-password=password : Password awal jika akun belum ada dan password spesifik tidak diisi}
        {--reset-password : Timpa password akun yang sudah ada dengan password yang diberikan}';

    protected $description = 'Siapkan akun Adv Vira & Adv Gilang (CS Mandiri, Tim Abdul Aziz), kurir GoSend/Pos Indonesia/Shopee, dan katalog paket Biolingzhi secara aman untuk production.';

    public function handle(): int
    {
        $viraEmail = strtolower(trim((string) $this->option('vira-email'))) ?: 'adv-vira@gmail.com';
        $gilangEmail = strtolower(trim((string) $this->option('gilang-email'))) ?: 'adv-gilang@gmail.com';

        $defaultPassword = trim((string) $this->option('default-password'));
        $viraPassword = $this->resolvePasswordOption('vira-password', 'OMSETIN_VIRA_PASSWORD', $defaultPassword);
        $gilangPassword = $this->resolvePasswordOption('gilang-password', 'OMSETIN_GILANG_PASSWORD', $defaultPassword);
        $resetPassword = (bool) $this->option('reset-password');

        if (mb_strlen($viraPassword) < 6 || mb_strlen($gilangPassword) < 6) {
            $this->error('Demi keamanan production, panjang password minimal 6 karakter.');

            return self::FAILURE;
        }

        $accountSpecs = [
            [
                'name' => 'Vira',
                'email' => $viraEmail,
                'cs_code' => 'VIRA',
                'aliases' => ['vira', 'Vira', 'adv vira'],
                'password' => $viraPassword,
            ],
            [
                'name' => 'Gilang',
                'email' => $gilangEmail,
                'cs_code' => 'GILANG',
                'aliases' => ['gilang', 'Gilang', 'adv gilang'],
                'password' => $gilangPassword,
            ],
        ];

        $courierSpecs = [
            [
                'code' => 'gosend',
                'name' => 'GoSend',
                'tracking_url_template' => 'https://cekresi.com/?noresi={tracking_number}',
                'default_return_shipping_multiplier' => 1.00,
                'is_active' => true,
            ],
            [
                'code' => 'pos',
                'name' => 'Pos Indonesia',
                'tracking_url_template' => 'https://www.posindonesia.co.id/id/tracking/{tracking_number}',
                'default_return_shipping_multiplier' => 2.00,
                'is_active' => true,
            ],
            [
                'code' => 'shopee',
                'name' => 'Shopee',
                'tracking_url_template' => 'https://spx.co.id/track?tracking_number={tracking_number}',
                'default_return_shipping_multiplier' => 2.00,
                'is_active' => true,
            ],
        ];

        $bundleSpecs = [
            [
                'code' => '1-BOX-DVN-1-BOX-BIOLINGZHI',
                'name' => '1 Box DVN + 1 Box Biolingzhi',
                'selling_price' => 1498000.00,
                'total_box' => 2.00,
                'pv' => 432,
                'junior_dealer_cogs' => 800000.00,
                'entry_dealer_cogs' => 743000.00,
                'items' => ['DVN-BOX' => 1, 'BIOLINGZHI-BTL' => 1],
            ],
            [
                'code' => '2-BOTOL-EROJAN-1-BOX-BIOLINGZHI',
                'name' => '2 Botol Erojan + 1 Box Biolingzhi',
                'selling_price' => 1950000.00,
                'total_box' => 3.00,
                'pv' => 496,
                'junior_dealer_cogs' => 1096600.00,
                'entry_dealer_cogs' => 1009600.00,
                'items' => ['EROJAN-BOX' => 2, 'BIOLINGZHI-BTL' => 1],
            ],
            [
                'code' => '1-BOX-SGLOW-1-BOX-BIOLINGZHI',
                'name' => '1 Box Sglow + 1 Box Biolingzhi',
                'selling_price' => 1489000.00,
                'total_box' => 2.00,
                'pv' => 427,
                'junior_dealer_cogs' => 776000.00,
                'entry_dealer_cogs' => 719000.00,
                'items' => ['SGLOW-BOX' => 1, 'BIOLINGZHI-BTL' => 1],
            ],
        ];

        [$team, $accountResults, $courierResults, $bundleResults] = DB::transaction(function () use ($accountSpecs, $courierSpecs, $bundleSpecs, $resetPassword): array {
            $team = Team::firstOrCreate(
                ['code' => 'TIM-AZIZ'],
                [
                    'name' => 'Tim Abdul Aziz',
                    'leader_user_id' => null,
                    'min_members' => 4,
                    'max_members' => 20,
                    'monthly_revenue_target' => 500000000.00,
                    'monthly_box_target' => 500.00,
                    'is_active' => true,
                ]
            );

            if (! $team->is_active) {
                $team->update(['is_active' => true]);
            }

            $accountResults = [];
            $membersSync = [];

            foreach ($accountSpecs as $spec) {
                [$user, $status] = $this->upsertAdvSelfCsAccount($spec, $resetPassword);

                $membersSync[$user->id] = [
                    'team_role' => 'advertiser',
                    'is_advertiser' => true,
                    'is_junior_dealer' => false,
                    'is_cs' => true,
                    'is_finance' => false,
                    'daily_order_target' => 5,
                    'daily_box_target' => 5.00,
                    'handling_mode' => 'self_cs',
                    'joined_at' => now()->toDateString(),
                    'left_at' => null,
                    'is_active' => true,
                ];

                $accountResults[] = [
                    'name' => $user->name,
                    'email' => $user->email,
                    'cs_code' => $user->cs_code,
                    'role' => 'Advertiser + CS Mandiri (self_cs)',
                    'team' => "{$team->name} ({$team->code})",
                    'status' => $status,
                ];
            }

            $team->members()->syncWithoutDetaching($membersSync);

            $courierResults = [];
            foreach ($courierSpecs as $spec) {
                $existing = Courier::where('code', $spec['code'])->first();
                $status = $existing ? 'Diperbarui / Aktif' : 'Ditambahkan';

                $courier = Courier::updateOrCreate(
                    ['code' => $spec['code']],
                    [
                        'name' => $spec['name'],
                        'tracking_url_template' => $spec['tracking_url_template'],
                        'default_return_shipping_multiplier' => $spec['default_return_shipping_multiplier'],
                        'is_active' => true,
                    ]
                );

                $courierResults[] = [
                    'code' => $courier->code,
                    'name' => $courier->name,
                    'multiplier' => number_format((float) $courier->default_return_shipping_multiplier, 2) . 'x',
                    'status' => $status,
                ];
            }

            $baseProductDefaults = [
                'DVN-BOX' => [
                    'name' => 'DVN Collagen Drink Box',
                    'type' => 'main',
                    'box_equivalent' => 1.00,
                    'pv' => 265,
                    'base_selling_price' => 999000.00,
                    'base_cogs_price' => 481000.00,
                    'junior_dealer_cogs' => 511000.00,
                    'entry_dealer_cogs' => 481000.00,
                    'current_stock' => 1500,
                ],
                'EROJAN-BOX' => [
                    'name' => 'Erojan Botol',
                    'type' => 'main',
                    'box_equivalent' => 1.00,
                    'pv' => 199,
                    'base_selling_price' => 769000.00,
                    'base_cogs_price' => 373800.00,
                    'junior_dealer_cogs' => 403800.00,
                    'entry_dealer_cogs' => 373800.00,
                    'current_stock' => 1500,
                ],
                'SGLOW-BOX' => [
                    'name' => 'Sglow Box',
                    'type' => 'main',
                    'box_equivalent' => 1.00,
                    'pv' => 260,
                    'base_selling_price' => 990000.00,
                    'base_cogs_price' => 457000.00,
                    'junior_dealer_cogs' => 487000.00,
                    'entry_dealer_cogs' => 457000.00,
                    'current_stock' => 1500,
                ],
                'BIOLINGZHI-BTL' => [
                    'name' => 'Biolingzhi Botol',
                    'type' => 'main',
                    'box_equivalent' => 1.00,
                    'pv' => 167,
                    'base_selling_price' => 499000.00,
                    'base_cogs_price' => 262000.00,
                    'junior_dealer_cogs' => 289000.00,
                    'entry_dealer_cogs' => 262000.00,
                    'current_stock' => 1500,
                ],
                'MERCH-TUMBLER' => [
                    'name' => 'Tumbler Eksklusif (Bonus Merchandise)',
                    'type' => 'merchandise',
                    'box_equivalent' => 0.00,
                    'pv' => 0,
                    'base_selling_price' => 0.00,
                    'base_cogs_price' => 30000.00,
                    'junior_dealer_cogs' => 30000.00,
                    'entry_dealer_cogs' => 30000.00,
                    'current_stock' => 800,
                ],
            ];

            // Pastikan SKU dasar ada tanpa menimpa stok atau harga produk yang sudah ada di production
            $productModels = [];
            foreach ($baseProductDefaults as $sku => $attrs) {
                $existingProd = Product::withTrashed()->where('sku', $sku)->first();
                if ($existingProd) {
                    if ($existingProd->trashed()) {
                        $existingProd->restore();
                    }
                    $productModels[$sku] = $existingProd;
                } else {
                    $productModels[$sku] = Product::create(array_merge(['sku' => $sku], $attrs));
                }
            }

            $tumblerId = $productModels['MERCH-TUMBLER']->id ?? null;

            $bundleResults = [];
            foreach ($bundleSpecs as $spec) {
                $existingBundle = ProductBundle::withTrashed()->where('code', $spec['code'])->first();
                $status = $existingBundle ? 'Diperbarui / Aktif' : 'Ditambahkan';

                if ($existingBundle) {
                    if ($existingBundle->trashed()) {
                        $existingBundle->restore();
                    }
                    $existingBundle->fill([
                        'name' => $spec['name'],
                        'selling_price' => $spec['selling_price'],
                        'cogs_price' => $spec['entry_dealer_cogs'],
                        'junior_dealer_cogs' => $spec['junior_dealer_cogs'],
                        'entry_dealer_cogs' => $spec['entry_dealer_cogs'],
                        'total_box' => $spec['total_box'],
                        'pv' => $spec['pv'],
                        'eligible_bonus_product_id' => $spec['total_box'] >= 2.00 ? $tumblerId : null,
                        'is_active' => true,
                    ]);
                    $existingBundle->save();
                    $bundle = $existingBundle;
                } else {
                    $bundle = ProductBundle::create([
                        'code' => $spec['code'],
                        'name' => $spec['name'],
                        'selling_price' => $spec['selling_price'],
                        'cogs_price' => $spec['entry_dealer_cogs'],
                        'junior_dealer_cogs' => $spec['junior_dealer_cogs'],
                        'entry_dealer_cogs' => $spec['entry_dealer_cogs'],
                        'total_box' => $spec['total_box'],
                        'pv' => $spec['pv'],
                        'eligible_bonus_product_id' => $spec['total_box'] >= 2.00 ? $tumblerId : null,
                        'is_active' => true,
                    ]);
                }

                foreach ($spec['items'] as $sku => $qty) {
                    if (! isset($productModels[$sku])) {
                        continue;
                    }
                    ProductBundleItem::updateOrCreate(
                        [
                            'product_bundle_id' => $bundle->id,
                            'product_id' => $productModels[$sku]->id,
                        ],
                        ['qty' => $qty]
                    );
                }

                $bundleResults[] = [
                    'code' => $bundle->code,
                    'name' => $bundle->name,
                    'box' => number_format((float) $bundle->total_box, 2),
                    'pv' => (string) ((int) $bundle->pv),
                    'selling' => 'Rp ' . number_format((float) $bundle->selling_price, 0, ',', '.'),
                    'jd_cogs' => 'Rp ' . number_format((float) $bundle->junior_dealer_cogs, 0, ',', '.'),
                    'ed_cogs' => 'Rp ' . number_format((float) $bundle->entry_dealer_cogs, 0, ',', '.'),
                    'status' => $status,
                ];
            }

            return [$team, $accountResults, $courierResults, $bundleResults];
        });

        app(\App\Services\ReferenceDataCache::class)->forgetAll();

        $this->info("Provisioning Tim Abdul Aziz ({$team->code}), jasa pengiriman, & katalog paket selesai tanpa menghapus data existing.");
        $this->table(
            ['Nama', 'Email', 'Kode', 'Peran', 'Tim', 'Status'],
            array_map(fn (array $row) => [
                $row['name'],
                $row['email'],
                $row['cs_code'],
                $row['role'],
                $row['team'],
                $row['status'],
            ], $accountResults)
        );
        $this->table(
            ['Kode Kurir', 'Nama Ekspedisi', 'Return Multiplier', 'Status'],
            array_map(fn (array $row) => [
                $row['code'],
                $row['name'],
                $row['multiplier'],
                $row['status'],
            ], $courierResults)
        );
        $this->table(
            ['Kode Paket', 'Nama Paket', 'Box', 'PV', 'Harga Jual', 'HPP JD / Adv', 'HPP Ketua / ED', 'Status'],
            array_map(fn (array $row) => [
                $row['code'],
                $row['name'],
                $row['box'],
                $row['pv'],
                $row['selling'],
                $row['jd_cogs'],
                $row['ed_cogs'],
                $row['status'],
            ], $bundleResults)
        );

        return self::SUCCESS;
    }

    /**
     * @param  array{name: string, email: string, cs_code: string, aliases: array<int, string>, password: string}  $spec
     * @return array{0: User, 1: string}
     */
    protected function upsertAdvSelfCsAccount(array $spec, bool $resetPassword): array
    {
        $existing = User::withTrashed()->whereRaw('LOWER(email) = ?', [$spec['email']])->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }

            $existing->fill([
                'name' => $spec['name'],
                'global_role' => 'member',
                'cs_code' => $spec['cs_code'],
                'aliases_json' => $spec['aliases'],
                'is_active' => true,
            ]);

            if ($resetPassword) {
                $existing->password = Hash::make($spec['password']);
            }
            if (! $existing->email_verified_at) {
                $existing->email_verified_at = now();
            }
            $existing->save();

            return [$existing, $resetPassword ? 'Diperbarui (Password Direset)' : 'Diperbarui (Password Tetap)'];
        }

        $user = new User([
            'name' => $spec['name'],
            'email' => $spec['email'],
            'password' => Hash::make($spec['password']),
            'global_role' => 'member',
            'cs_code' => $spec['cs_code'],
            'aliases_json' => $spec['aliases'],
            'is_active' => true,
        ]);
        $user->email_verified_at = now();
        $user->save();

        return [$user, 'Baru Dibuat'];
    }

    protected function resolvePasswordOption(string $optionName, string $envKey, string $fallback): string
    {
        $value = $this->option($optionName);
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        $envValue = $_SERVER[$envKey] ?? $_ENV[$envKey] ?? getenv($envKey);
        if (is_string($envValue) && trim($envValue) !== '') {
            return trim($envValue);
        }

        return $fallback;
    }
}

