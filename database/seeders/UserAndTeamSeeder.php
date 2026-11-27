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

        // Hapus akun dummy lama bila ada (saat db:seed tanpa migrate:fresh)
        User::whereIn('email', [
            'dimas.ads@example.com',
            'fajar.ads@example.com',
            'raka.ads@example.com',
            'bagas.ads@example.com',
            'nabilla@example.com',
            'vio@example.com',
            'ega@example.com',
        ])->delete();

        // 1. Akun Eksekutif & Akuntansi Sistem
        User::updateOrCreate(
            ['email' => 'owner@example.com'],
            ['name' => 'Owner Utama', 'password' => $defaultPassword, 'global_role' => 'owner', 'cs_code' => 'OWNER', 'is_active' => true]
        );

        User::updateOrCreate(
            ['email' => 'accounting@example.com'],
            ['name' => 'Tim Akuntansi', 'password' => $defaultPassword, 'global_role' => 'accounting', 'cs_code' => 'ACC', 'is_active' => true]
        );

        Team::where('code', '!=', 'TIM-AZIZ')->update(['is_active' => false]);

        // 2. Ketua Tim / Dealer Utama: Abdul Aziz (Tarif: Entry Dealer, memakai 3 CS aktif: Viona, Via, Yolan)
        $azizUser = User::updateOrCreate(
            ['email' => 'aziz@example.com'],
            [
                'name' => 'Abdul Aziz',
                'password' => $defaultPassword,
                'global_role' => 'member',
                'cs_code' => 'AZIZ',
                'aliases_json' => ['abdul aziz', 'aziz', 'Aziz'],
                'is_active' => true,
            ]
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
                'email' => 'mela@example.com',
                'code' => 'MELA',
                'aliases' => ['mela', 'Mela'],
                'is_junior_dealer' => true, // JD (Modal Sendiri, pakai CS khusus Dinda)
                'is_cs' => false,
                'handling_mode' => 'dedicated_cs',
                'daily_order_target' => 5,
                'box_target' => 5.00,
            ],
            [
                'name' => 'Nabila (DVN Main)',
                'email' => 'nabila@example.com',
                'code' => 'NABILA',
                'aliases' => ['nabila', 'Nabila', 'nabila dvn', 'dvn main', 'nabilla'],
                'is_junior_dealer' => false, // Advertiser Modal Tim + CS Mandiri
                'is_cs' => true,
                'handling_mode' => 'self_cs',
                'daily_order_target' => 5,
                'box_target' => 5.00,
            ],
            [
                'name' => 'Raden (Coffiy Main)',
                'email' => 'raden@example.com',
                'code' => 'RADEN',
                'aliases' => ['raden', 'Raden', 'raden coffiy', 'coffiy main'],
                'is_junior_dealer' => false, // Advertiser Modal Tim + CS Mandiri
                'is_cs' => true,
                'handling_mode' => 'self_cs',
                'daily_order_target' => 5,
                'box_target' => 5.00,
            ],
            [
                'name' => 'Ibra (Erojan Main)',
                'email' => 'ibra@example.com',
                'code' => 'IBRA',
                'aliases' => ['ibra', 'Ibra', 'ibra erojan', 'erojan main'],
                'is_junior_dealer' => false, // Advertiser Modal Tim + CS Mandiri
                'is_cs' => true,
                'handling_mode' => 'self_cs',
                'daily_order_target' => 5,
                'box_target' => 5.00,
            ],
            [
                'name' => 'Lembayung (DVN Main)',
                'email' => 'lembayung@example.com',
                'code' => 'LEMBAYUNG',
                'aliases' => ['lembayung', 'Lembayung', 'lembayung dvn'],
                'is_junior_dealer' => false, // Advertiser Modal Tim + CS Mandiri
                'is_cs' => true,
                'handling_mode' => 'self_cs',
                'daily_order_target' => 5,
                'box_target' => 5.00,
            ],
        ];

        foreach ($advertisers as $advItem) {
            $advUser = User::updateOrCreate(
                ['email' => $advItem['email']],
                [
                    'name' => $advItem['name'],
                    'password' => $defaultPassword,
                    'global_role' => 'member',
                    'cs_code' => $advItem['code'],
                    'aliases_json' => $advItem['aliases'],
                    'is_active' => true,
                ]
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
            ['name' => 'Viona', 'email' => 'viona@example.com', 'code' => 'VIONA', 'aliases' => ['viona', 'Viona'], 'daily_target' => 6, 'box_target' => 6.00, 'handling_mode' => 'shared_cs', 'is_active' => true],
            ['name' => 'Via', 'email' => 'via@example.com', 'code' => 'VIA', 'aliases' => ['via', 'Via'], 'daily_target' => 6, 'box_target' => 6.00, 'handling_mode' => 'shared_cs', 'is_active' => true],
            ['name' => 'Yolan', 'email' => 'yolan@example.com', 'code' => 'YOLAN', 'aliases' => ['yolan', 'Yolan'], 'daily_target' => 6, 'box_target' => 6.00, 'handling_mode' => 'shared_cs', 'is_active' => true],
            ['name' => 'Dinda', 'email' => 'dinda@example.com', 'code' => 'DINDA', 'aliases' => ['dinda', 'Dinda'], 'daily_target' => 5, 'box_target' => 5.00, 'handling_mode' => 'dedicated_cs', 'is_active' => true],
            ['name' => 'Vira', 'email' => 'vira@example.com', 'code' => 'VIRA', 'aliases' => ['vira', 'Vira'], 'daily_target' => 0, 'box_target' => 0.00, 'handling_mode' => 'shared_cs', 'is_active' => false],
        ];

        foreach ($csList as $csItem) {
            $csUser = User::updateOrCreate(
                ['email' => $csItem['email']],
                [
                    'name' => $csItem['name'],
                    'password' => $defaultPassword,
                    'global_role' => 'member',
                    'cs_code' => $csItem['code'],
                    'aliases_json' => $csItem['aliases'],
                    'is_active' => true,
                ]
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

        // Replace seluruh keanggotaan TIM-AZIZ agar tidak ada sisa anggota dummy
        DB::transaction(function () use ($team, $membersSync) {
            $team->members()->sync($membersSync);
        });
    }
}
