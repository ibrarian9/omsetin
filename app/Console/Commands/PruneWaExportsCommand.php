<?php

namespace App\Console\Commands;

use App\Models\CsWaChatExport;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Removes expired plaintext WhatsApp export .txt files from local storage while preserving DB metadata/leads.
 */
class PruneWaExportsCommand extends Command
{
    protected $signature = 'wa:prune-exports
                            {--days=90 : Hapus file .txt arsip export WA yang lebih lama dari jumlah hari ini}
                            {--dry-run : Tampilkan jumlah file yang akan dihapus tanpa menghapusnya}';

    protected $description = 'Bersihkan arsip file .txt export chat WA yang sudah melewati masa retensi.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $dryRun = (bool) $this->option('dry-run');
        $cutoffDate = Carbon::now((string) config('app.timezone', 'Asia/Jakarta'))
            ->subDays($days)
            ->toDateString();

        $deletedFiles = 0;
        $updatedRows = 0;

        CsWaChatExport::withoutGlobalScopes()
            ->whereNotNull('txt_storage_path')
            ->where('txt_storage_path', '!=', '')
            ->whereDate('export_date', '<', $cutoffDate)
            ->orderBy('id')
            ->chunkById(200, function ($exports) use ($dryRun, &$deletedFiles, &$updatedRows): void {
                foreach ($exports as $export) {
                    $path = trim((string) $export->txt_storage_path);
                    if ($path === '') {
                        continue;
                    }

                    $exists = Storage::disk('local')->exists($path);
                    if ($dryRun) {
                        if ($exists) {
                            $deletedFiles++;
                        }
                        $updatedRows++;

                        continue;
                    }

                    if ($exists && Storage::disk('local')->delete($path)) {
                        $deletedFiles++;
                    }

                    $export->update(['txt_storage_path' => null]);
                    $updatedRows++;
                }
            });

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $this->info("{$prefix}Retensi < {$cutoffDate}: {$deletedFiles} file .txt dihapus, {$updatedRows} baris export diperbarui.");

        return self::SUCCESS;
    }
}

