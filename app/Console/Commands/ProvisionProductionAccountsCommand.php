<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Models\User;
use App\Models\UserMenuPermission;
use App\Services\MenuAccessService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ProvisionProductionAccountsCommand extends Command
{
    protected $signature = 'omsetin:provision-accounts
        {--owner-email=owner@gmail.com : Email akun Super Admin (Owner)}
        {--owner-name=Owner Utama : Nama tampilan Super Admin}
        {--owner-password= : Password akun Super Admin (opsional, akan diminta aman bila kosong)}
        {--ilham-email=cs-ilham@gmail.com : Email akun CS Ilham}
        {--ilham-password= : Password akun CS Ilham (opsional, akan diminta aman bila kosong)}
        {--ilham-wa-only=1 : Batasi menu Ilham hanya WA Business & ID Chat AI (1=ya, 0=ikuti peran)}';

    protected $description = 'Siapkan akun Super Admin dan CS Ilham (Tim Bg Berry) secara aman tanpa menimpa data lain di production.';

    public function handle(MenuAccessService $menuAccess): int
    {
        $ownerEmail = strtolower(trim((string) $this->option('owner-email')));
        $ownerName = trim((string) $this->option('owner-name')) ?: 'Owner Utama';
        $ilhamEmail = strtolower(trim((string) $this->option('ilham-email')));
        $restrictIlhamWaOnly = filter_var($this->option('ilham-wa-only'), FILTER_VALIDATE_BOOLEAN);

        $ownerPassword = $this->resolveSecretOption('owner-password', 'OMSETIN_OWNER_PASSWORD', "Masukkan password Super Admin ({$ownerEmail})");
        $ilhamPassword = $this->resolveSecretOption('ilham-password', 'OMSETIN_ILHAM_PASSWORD', "Masukkan password CS Ilham ({$ilhamEmail})");

        if ($ownerPassword === null || $ilhamPassword === null) {
            $this->error('Password Super Admin dan CS Ilham wajib diisi (minimal 6 karakter).');

            return self::FAILURE;
        }

        if (mb_strlen($ownerPassword) < 6 || mb_strlen($ilhamPassword) < 6) {
            $this->error('Demi keamanan production, panjang password minimal 6 karakter.');

            return self::FAILURE;
        }

        [$owner, $ilham, $berryTeam, $ilhamMenus] = DB::transaction(function () use (
            $menuAccess,
            $ownerEmail,
            $ownerName,
            $ownerPassword,
            $ilhamEmail,
            $ilhamPassword,
            $restrictIlhamWaOnly
        ) {
            $owner = $this->upsertAccount($ownerEmail, [
                'name' => $ownerName,
                'password' => Hash::make($ownerPassword),
                'global_role' => 'owner',
                'cs_code' => 'OWNER',
                'is_active' => true,
            ], preserveExistingName: true);

            // Pastikan Super Admin selalu memiliki akses penuh tanpa override
            UserMenuPermission::where('user_id', $owner->id)->delete();

            $berryTeam = Team::firstOrCreate(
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
            if (! $berryTeam->is_active) {
                $berryTeam->update(['is_active' => true]);
            }

            $ilham = $this->upsertAccount($ilhamEmail, [
                'name' => 'Ilham',
                'password' => Hash::make($ilhamPassword),
                'global_role' => 'member',
                'cs_code' => 'ILHAM',
                'aliases_json' => ['ilham', 'Ilham', 'ilham cs'],
                'is_active' => true,
            ], preserveExistingName: false);

            $berryTeam->members()->syncWithoutDetaching([
                $ilham->id => [
                    'team_role' => 'cs',
                    'is_advertiser' => false,
                    'is_junior_dealer' => false,
                    'is_cs' => true,
                    'is_finance' => false,
                    'daily_order_target' => 6,
                    'daily_box_target' => 6.00,
                    'handling_mode' => 'shared_cs',
                    'joined_at' => now()->toDateString(),
                    'is_active' => true,
                ],
            ]);

            $ilhamMenus = $restrictIlhamWaOnly
                ? $menuAccess->updateUserMenus($owner, $ilham, ['cs_wa_ai'])
                : $menuAccess->updateUserMenus($owner, $ilham, null);

            return [$owner, $ilham, $berryTeam, $ilhamMenus];
        });

        $menuLabels = array_map(fn (string $key) => $menuAccess->menuLabel($key), $ilhamMenus);

        $this->info('Akun Super Admin & CS Ilham berhasil disiapkan secara aman.');
        $this->table(
            ['Akun', 'Email', 'Peran / Tim', 'Akses Menu'],
            [
                ['Super Admin', $owner->email, 'Owner (Akses Penuh)', 'Semua Menu (' . count($menuAccess->allMenuKeys()) . ')'],
                ['CS Ilham', $ilham->email, "CS • {$berryTeam->name} ({$berryTeam->code})", implode(', ', $menuLabels)],
            ]
        );

        return self::SUCCESS;
    }

    /**
     * Create, restore, or update an account safely without replacing unrelated records.
     *
     * @param array<string, mixed> $attributes
     */
    protected function upsertAccount(string $email, array $attributes, bool $preserveExistingName): User
    {
        $user = User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user) {
            if ($user->trashed()) {
                $user->restore();
            }
            $updateData = $attributes;
            if ($preserveExistingName && filled($user->name)) {
                unset($updateData['name']);
            }
            $user->fill($updateData);
            if (! $user->email_verified_at) {
                $user->email_verified_at = now();
            }
            $user->save();

            return $user;
        }

        $user = new User(array_merge($attributes, ['email' => $email]));
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    protected function resolveSecretOption(string $optionName, string $envKey, string $promptLabel): ?string
    {
        $value = $this->option($optionName);
        if (! is_string($value) || trim($value) === '') {
            $serverVal = $_SERVER[$envKey] ?? $_ENV[$envKey] ?? getenv($envKey);
            $value = (is_string($serverVal) && trim($serverVal) !== '') ? $serverVal : null;
        }

        if ($value === null && $this->input->isInteractive()) {
            $value = $this->secret($promptLabel);
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }
}
