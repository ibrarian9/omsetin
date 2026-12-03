<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class IlhamAccountSeeder extends Seeder
{
    /**
     * Siapkan akun Super Admin (owner) dan CS Ilham (WA Business & ID Chat AI saja)
     * secara aman tanpa menghapus data transaksi, sesi WA, atau akun lain.
     */
    public function run(): void
    {
        $ownerEmail = trim((string) env('OMSETIN_OWNER_EMAIL', 'owner@gmail.com')) ?: 'owner@gmail.com';
        $ownerPassword = trim((string) env('OMSETIN_OWNER_PASSWORD', 'baiklah09')) ?: 'baiklah09';
        $ilhamEmail = trim((string) env('OMSETIN_ILHAM_EMAIL', 'cs-ilham@gmail.com')) ?: 'cs-ilham@gmail.com';
        $ilhamPassword = trim((string) env('OMSETIN_ILHAM_PASSWORD', 'exel123')) ?: 'exel123';

        $exitCode = Artisan::call('omsetin:provision-accounts', [
            '--owner-email' => $ownerEmail,
            '--owner-password' => $ownerPassword,
            '--ilham-email' => $ilhamEmail,
            '--ilham-password' => $ilhamPassword,
            '--ilham-wa-only' => '1',
        ]);

        if ($exitCode !== 0) {
            throw new \RuntimeException('Gagal menjalankan omsetin:provision-accounts dari IlhamAccountSeeder.');
        }

        if ($this->command) {
            $output = trim(Artisan::output());
            if ($output !== '') {
                $this->command->line($output);
            }
        }
    }
}

