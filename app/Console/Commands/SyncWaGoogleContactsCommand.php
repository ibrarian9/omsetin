<?php

namespace App\Console\Commands;

use App\Actions\Cs\SyncWaContactsToGoogleAction;
use App\Models\CsGoogleContactAccount;
use App\Models\CsWhatsappSession;
use App\Services\WhatsAppBridgeService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

class SyncWaGoogleContactsCommand extends Command
{
    protected $signature = 'wa:sync-google-contacts
                            {--cs-user-id= : Jalankan hanya untuk cs_user_id tertentu}
                            {--days= : Override jumlah hari terakhir chat WA yang dicek (default mengikuti interval masing-masing CS)}
                            {--force : Abaikan interval auto_sync_interval_minutes}';

    protected $description = 'Sinkronisasi otomatis kontak WA Business yang belum disave ke Google Contacts';

    public function handle(
        WhatsAppBridgeService $bridge,
        SyncWaContactsToGoogleAction $syncAction
    ): int {
        if (! $bridge->isEnabled()) {
            $this->line('WA Bridge dinonaktifkan, melewati auto-sync Google Contacts.');

            return self::SUCCESS;
        }

        $query = CsGoogleContactAccount::query()
            ->with(['team', 'cs'])
            ->where('auto_sync_enabled', true);

        if ($this->option('cs-user-id')) {
            $query->where('cs_user_id', (int) $this->option('cs-user-id'));
        }

        $accounts = $query->get();
        if ($accounts->isEmpty()) {
            $this->line('Tidak ada akun Google Contacts dengan auto-sync aktif.');

            return self::SUCCESS;
        }

        $tz = (string) config('services.whatsapp_bridge.timezone', config('app.timezone', 'Asia/Jakarta'));
        $rawDays = $this->option('days');
        $explicitDays = ($rawDays !== null && $rawDays !== '') ? max(1, min(30, (int) $rawDays)) : null;
        $endDate = Carbon::now($tz)->toDateString();
        $force = (bool) $this->option('force');

        $totalSaved = 0;
        $processed = 0;
        $failed = 0;

        foreach ($accounts as $account) {
            if (! $force && ! $account->isDueForAutoSync()) {
                continue;
            }

            if (! $account->team || ! $account->cs) {
                continue;
            }

            $session = CsWhatsappSession::where('cs_user_id', $account->cs_user_id)->first();
            if (! $session || $session->status !== 'connected') {
                continue;
            }

            // Skip silently if WA Bridge is momentarily unreachable (do not overwrite account error state)
            $bridgeStatus = $bridge->getSessionStatus($session->session_key);
            if (! ($bridgeStatus['reachable'] ?? false) || ($bridgeStatus['status'] ?? '') !== 'connected') {
                continue;
            }

            $processed++;
            $accountDays = $explicitDays ?? min(30, max(2, (int) ceil(max(15, (int) $account->auto_sync_interval_minutes) / 1440) + 1));
            $startDate = Carbon::now($tz)->subDays($accountDays - 1)->toDateString();

            try {
                $result = $syncAction->sync(
                    null,
                    $account->team,
                    $account->cs,
                    $session,
                    $account,
                    [
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ],
                    'auto_schedule'
                );

                $saved = (int) ($result['saved_count'] ?? 0);
                $totalSaved += $saved;
                $this->info("CS {$account->cs->name} ({$account->google_email}): {$saved} kontak baru disimpan.");
            } catch (Throwable $e) {
                $failed++;
                $this->warn("CS {$account->cs->name} ({$account->google_email}) gagal: {$e->getMessage()}");
            }
        }

        $this->line("Selesai memproses {$processed} akun Google Contacts ({$totalSaved} kontak tersimpan, {$failed} gagal).");

        return $failed > 0 && $processed === $failed ? self::FAILURE : self::SUCCESS;
    }
}

