<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserAndTeamSeeder extends Seeder
{
    public function run(): void
    {
        $defaultPassword = Hash::make('password');

        // Hapus akun lama berakhiran @example.com agar migrasi email profesional bersih saat db:seed
        User::where('email', 'like', '%@example.com')->delete();

        // Upgrade email Dealer Abdul Aziz jika database sebelumnya masih memakai adv-aziz@gmail.com
        if (
            ($legacyAziz = User::where('email', 'adv-aziz@gmail.com')->first())
            && ! User::whereRaw('LOWER(email) = ?', ['de-aziz@gmail.com'])->where('id', '!=', $legacyAziz->id)->exists()
        ) {
            $legacyAziz->update(['email' => 'de-aziz@gmail.com']);
        }

        // 1. Akun Eksekutif & Akuntansi Sistem
        $this->upsertSeedUser(
            'owner@gmail.com',
            ['name' => 'Owner Utama', 'global_role' => 'owner', 'cs_code' => 'OWNER', 'is_active' => true],
            $defaultPassword
        );

        $this->upsertSeedUser(
            'accounting@gmail.com',
            ['name' => 'Tim Akuntansi', 'global_role' => 'accounting', 'cs_code' => 'ACC', 'is_active' => true],
            $defaultPassword
        );

        Team::whereNotIn('code', ['TIM-AZIZ', 'TIM-BERRY'])->update(['is_active' => false]);

        // 2. Dealer Utama: Abdul Aziz (Tarif: Entry Dealer, memakai 3 CS aktif: Viona, Via, Yolan)
        $azizUser = $this->upsertSeedUser(
            'de-aziz@gmail.com',
            [
                'name' => 'Abdul Aziz',
                'global_role' => 'member',
                'cs_code' => 'AZIZ',
                'aliases_json' => ['abdul aziz', 'aziz', 'Aziz'],
                'is_active' => true,
            ],
            $defaultPassword
        );

        $team = Team::updateOrCreate(
            ['code' => 'TIM-AZIZ'],
            [
                'name' => 'Tim Abdul Aziz',
                'leader_user_id' => $azizUser->id,
                'min_members' => 4,
                'max_members' => 20,
                'monthly_revenue_target' => 500000000.00,
                'monthly_box_target' => 500.00,
                'is_active' => true,
            ]
        );

        $membersSync = [
            $azizUser->id => [
                'team_role' => 'leader',
                'is_advertiser' => true,
                'is_junior_dealer' => false,
                'is_cs' => false,
                'daily_order_target' => 0,
                'daily_box_target' => 0.00,
                'handling_mode' => 'shared_cs',
                'joined_at' => '2025-03-01',
                'is_active' => true,
            ],
        ];

        // 3. Junior Dealer (JD - Modal Sendiri, Bisa Cair Profit) + Advertiser (Modal Tim - CS Mandiri)
        $advertisers = [
            [
                'name' => 'Mela',
                'email' => 'adv-mela@gmail.com',
                'code' => 'MELA',
                'aliases' => ['mela', 'Mela'],
                'is_junior_dealer' => true, // JD (Modal Sendiri, pakai CS khusus Dinda)
                'is_cs' => false,
                'handling_mode' => 'dedicated_cs',
                'daily_order_target' => 5,
                'box_target' => 5.00,
            ],
            [
                'name' => 'Nabila • DVN Main',
                'email' => 'adv-nabila@gmail.com',
                'code' => 'NABILA',
                'aliases' => ['nabila', 'Nabila', 'nabila dvn', 'dvn main', 'nabilla'],
                'is_junior_dealer' => false, // Advertiser Modal Tim + CS Mandiri
                'is_cs' => true,
                'handling_mode' => 'self_cs',
                'daily_order_target' => 5,
                'box_target' => 5.00,
            ],
            [
                'name' => 'Raden • Coffiy Main',
                'email' => 'adv-raden@gmail.com',
                'code' => 'RADEN',
                'aliases' => ['raden', 'Raden', 'raden coffiy', 'coffiy main'],
                'is_junior_dealer' => false, // Advertiser Modal Tim + CS Mandiri
                'is_cs' => true,
                'handling_mode' => 'self_cs',
                'daily_order_target' => 5,
                'box_target' => 5.00,
            ],
            [
                'name' => 'Ibra • Erojan Main',
                'email' => 'adv-ibra@gmail.com',
                'code' => 'IBRA',
                'aliases' => ['ibra', 'Ibra', 'ibra erojan', 'erojan main'],
                'is_junior_dealer' => false, // Advertiser Modal Tim + CS Mandiri
                'is_cs' => true,
                'handling_mode' => 'self_cs',
                'daily_order_target' => 5,
                'box_target' => 5.00,
            ],
            [
                'name' => 'Lembayung • DVN Main',
                'email' => 'adv-lembayung@gmail.com',
                'code' => 'LEMBAYUNG',
                'aliases' => ['lembayung', 'Lembayung', 'lembayung dvn'],
                'is_junior_dealer' => false, // Advertiser Modal Tim + CS Mandiri
                'is_cs' => true,
                'handling_mode' => 'self_cs',
                'daily_order_target' => 5,
                'box_target' => 5.00,
            ],
            [
                'name' => 'Vira',
                'email' => 'adv-vira@gmail.com',
                'code' => 'VIRA',
                'aliases' => ['vira', 'Vira', 'adv vira'],
                'is_junior_dealer' => false, // Advertiser Modal Tim + CS Mandiri (balas chat sendiri tanpa CS)
                'is_cs' => true,
                'handling_mode' => 'self_cs',
                'daily_order_target' => 5,
                'box_target' => 5.00,
            ],
            [
                'name' => 'Gilang',
                'email' => 'adv-gilang@gmail.com',
                'code' => 'GILANG',
                'aliases' => ['gilang', 'Gilang', 'adv gilang'],
                'is_junior_dealer' => false, // Advertiser Modal Tim + CS Mandiri (balas chat sendiri tanpa CS)
                'is_cs' => true,
                'handling_mode' => 'self_cs',
                'daily_order_target' => 5,
                'box_target' => 5.00,
            ],
        ];

        foreach ($advertisers as $advItem) {
            $advUser = $this->upsertSeedUser(
                $advItem['email'],
                [
                    'name' => $advItem['name'],
                    'global_role' => 'member',
                    'cs_code' => $advItem['code'],
                    'aliases_json' => $advItem['aliases'],
                    'is_active' => true,
                ],
                $defaultPassword
            );

            $membersSync[$advUser->id] = [
                'team_role' => 'advertiser',
                'is_advertiser' => true,
                'is_junior_dealer' => $advItem['is_junior_dealer'],
                'is_cs' => $advItem['is_cs'],
                'daily_order_target' => $advItem['daily_order_target'],
                'daily_box_target' => $advItem['box_target'],
                'handling_mode' => $advItem['handling_mode'],
                'joined_at' => '2025-03-01',
                'is_active' => true,
            ];
        }

        // 4. CS Tim:
        //    - CS Abdul Aziz (shared_cs, aktif): Viona, Via, Yolan
        //    - CS Mela (dedicated_cs, aktif): Dinda
        //    - CS Historis sheet November2026 (non-aktif di dropdown): Vira (12 transaksi di Excel November2026)
        $csList = [
            ['name' => 'Viona', 'email' => 'cs-viona@gmail.com', 'code' => 'VIONA', 'aliases' => ['viona', 'Viona'], 'daily_target' => 6, 'box_target' => 6.00, 'handling_mode' => 'shared_cs', 'is_active' => true],
            ['name' => 'Via', 'email' => 'cs-via@gmail.com', 'code' => 'VIA', 'aliases' => ['via', 'Via'], 'daily_target' => 6, 'box_target' => 6.00, 'handling_mode' => 'shared_cs', 'is_active' => true],
            ['name' => 'Yolan', 'email' => 'cs-yolan@gmail.com', 'code' => 'YOLAN', 'aliases' => ['yolan', 'Yolan'], 'daily_target' => 6, 'box_target' => 6.00, 'handling_mode' => 'shared_cs', 'is_active' => true],
            ['name' => 'Dinda', 'email' => 'cs-dinda@gmail.com', 'code' => 'DINDA', 'aliases' => ['dinda', 'Dinda'], 'daily_target' => 5, 'box_target' => 5.00, 'handling_mode' => 'dedicated_cs', 'is_active' => true],
            ['name' => 'Vira', 'email' => 'cs-vira@gmail.com', 'code' => 'VIRA', 'aliases' => ['vira', 'Vira'], 'daily_target' => 0, 'box_target' => 0.00, 'handling_mode' => 'shared_cs', 'is_active' => false],
        ];

        foreach ($csList as $csItem) {
            $csUser = $this->upsertSeedUser(
                $csItem['email'],
                [
                    'name' => $csItem['name'],
                    'global_role' => 'member',
                    'cs_code' => $csItem['code'],
                    'aliases_json' => $csItem['aliases'],
                    'is_active' => true,
                ],
                $defaultPassword
            );

            $membersSync[$csUser->id] = [
                'team_role' => 'cs',
                'is_advertiser' => false,
                'is_junior_dealer' => false,
                'is_cs' => true,
                'daily_order_target' => $csItem['daily_target'],
                'daily_box_target' => $csItem['box_target'],
                'handling_mode' => $csItem['handling_mode'],
                'joined_at' => '2025-03-01',
                'is_active' => $csItem['is_active'],
            ];
        }

        // 5. Akun Finance Khusus Per-Tim (scope terbatas pada TIM-AZIZ)
        $financeUser = $this->upsertSeedUser(
            'finance-aziz@gmail.com',
            [
                'name' => 'Amel',
                'global_role' => 'member',
                'cs_code' => 'AMEL',
                'aliases_json' => ['amel', 'Amel', 'finance amel', 'finance aziz'],
                'is_active' => true,
            ],
            $defaultPassword
        );

        $membersSync[$financeUser->id] = [
            'team_role' => 'finance',
            'is_advertiser' => false,
            'is_junior_dealer' => false,
            'is_cs' => false,
            'is_finance' => true,
            'daily_order_target' => 0,
            'daily_box_target' => 0.00,
            'handling_mode' => 'finance',
            'joined_at' => '2025-03-01',
            'is_active' => true,
        ];

        // Pertahankan anggota kustom/manual sambil memperbarui role akun inti TIM-AZIZ
        DB::transaction(function () use ($team, $membersSync) {
            $team->members()->syncWithoutDetaching($membersSync);
        });

        // 6. Tim Bg Berry & Akun Dummy CS: Ilham
        $berryTeam = Team::updateOrCreate(
            ['code' => 'TIM-BERRY'],
            [
                'name' => 'Tim Bg Berry',
                'leader_user_id' => null,
                'min_members' => 1,
                'max_members' => 20,
                'monthly_revenue_target' => 0.00,
                'monthly_box_target' => 0.00,
                'is_active' => true,
            ]
        );

        $ilhamUser = $this->upsertSeedUser(
            'cs-ilham@gmail.com',
            [
                'name' => 'Ilham',
                'global_role' => 'member',
                'cs_code' => 'ILHAM',
                'aliases_json' => ['ilham', 'Ilham', 'ilham cs'],
                'is_active' => true,
            ],
            $defaultPassword
        );

        $berryTeam->members()->syncWithoutDetaching([
            $ilhamUser->id => [
                'team_role' => 'cs',
                'is_advertiser' => false,
                'is_junior_dealer' => false,
                'is_cs' => true,
                'is_finance' => false,
                'daily_order_target' => 6,
                'daily_box_target' => 6.00,
                'handling_mode' => 'shared_cs',
                'joined_at' => '2026-12-02',
                'is_active' => true,
            ],
        ]);

        // Pastikan seluruh akun internal hasil seeder bertanda email terverifikasi
        User::whereIn('id', array_merge(
            array_keys($membersSync),
            [$ilhamUser->id],
            User::whereIn('email', ['owner@gmail.com', 'accounting@gmail.com'])->pluck('id')->all()
        ))
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);
    }

    /**
     * Create or update a seeded user while preserving any existing custom password.
     *
     * @param array<string, mixed> $attributes
     */
    protected function upsertSeedUser(string $email, array $attributes, string $defaultPassword): User
    {
        $existing = User::withTrashed()->whereRaw('LOWER(email) = ?', [strtolower($email)])->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            $existing->fill($attributes);
            $existing->save();

            return $existing;
        }

        return User::create(array_merge($attributes, [
            'email' => $email,
            'password' => $defaultPassword,
        ]));
    }
}
