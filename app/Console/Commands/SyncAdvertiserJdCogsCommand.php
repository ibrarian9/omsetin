<?php

namespace App\Console\Commands;

use App\Actions\Orders\RecalculateAdvertiserJdCogsAction;
use Illuminate\Console\Command;

class SyncAdvertiserJdCogsCommand extends Command
{
    protected $signature = 'orders:sync-advertiser-jd-cogs
                            {--team= : Sinkronkan hanya untuk team_id tertentu}
                            {--dry-run : Simulasikan perubahan tanpa menyimpan ke database}';

    protected $description = 'Sinkronkan order Advertiser non-leader agar memakai tarif Tagihan JD (junior_dealer_cogs) dan rebuild snapshot harian';

    public function handle(RecalculateAdvertiserJdCogsAction $action): int
    {
        $rawTeam = $this->option('team');
        $teamId = ($rawTeam !== null && $rawTeam !== '') ? (int) $rawTeam : null;
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->warn('Mode DRY-RUN aktif: tidak ada perubahan database yang disimpan.');
        }

        $stats = $action->execute($teamId, $dryRun);

        $this->table(
            ['Metrik', 'Nilai'],
            [
                ['Order diperiksa', (string) $stats['inspected_orders']],
                ['Order disesuaikan ke Tagihan JD', (string) $stats['updated_orders']],
                ['OrderItem diperbarui', (string) $stats['updated_items']],
                ['Snapshot harian terpengaruh', (string) $stats['rebuilt_snapshots']],
                ['Total HPP Sebelum', 'Rp ' . number_format($stats['old_cogs_sum'], 0, ',', '.')],
                ['Total HPP Sesudah (JD)', 'Rp ' . number_format($stats['new_cogs_sum'], 0, ',', '.')],
            ]
        );

        return self::SUCCESS;
    }
}

