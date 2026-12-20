<?php

namespace App\Console\Commands;

use App\Models\Courier;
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

    protected $description = 'Siapkan akun Adv Vira & Adv Gilang (CS Mandiri, Tim Abdul Aziz) serta kurir GoSend, Pos Indonesia, dan Shopee secara aman untuk production.';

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

        [$team, $accountResults, $courierResults] = DB::transaction(function () use ($accountSpecs, $courierSpecs, $resetPassword): array {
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

            return [$team, $accountResults, $courierResults];
        });

        $this->info("Provisioning Tim Abdul Aziz ({$team->code}) & jasa pengiriman selesai tanpa menghapus data existing.");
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

