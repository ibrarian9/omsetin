<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class TimAzizProductionProvisionSeeder extends Seeder
{
    /**
     * Siapkan akun Adv Vira & Adv Gilang (CS Mandiri pada TIM-AZIZ)
     * serta jasa pengiriman GoSend, Pos Indonesia, dan Shopee secara aman
     * tanpa menghapus transaksi, sesi WA, atau akun lain di production.
     */
    public function run(): void
    {
        $exitCode = Artisan::call('omsetin:provision-tim-aziz');

        if ($exitCode !== 0) {
            throw new \RuntimeException('Gagal menjalankan omsetin:provision-tim-aziz dari TimAzizProductionProvisionSeeder.');
        }

        if ($this->command) {
            $output = trim(Artisan::output());
            if ($output !== '') {
                $this->command->line($output);
            }
        }
    }
}

