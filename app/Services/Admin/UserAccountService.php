<?php

namespace App\Services\Admin;

use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class UserAccountService
{
    public function __construct(
        protected ActivityLogger $activityLogger,
    ) {}

    /**
     * @return array<int, array{key: string, label: string, description: string, requires_team: bool}>
     */
    public function rolePresets(): array
    {
        return [
            [
                'key' => 'advertiser',
                'label' => 'Advertiser (Adv)',
                'description' => 'Pengiklan modal tim (tagihan tarif JD), order ditangani CS tim',
                'requires_team' => true,
            ],
            [
                'key' => 'advertiser_cs',
                'label' => 'Advertiser + CS Mandiri',
                'description' => 'Pengiklan sekaligus menangani chat WA & input order sendiri',
                'requires_team' => true,
            ],
            [
                'key' => 'junior_dealer',
                'label' => 'Junior Dealer (JD)',
                'description' => 'Pengiklan modal sendiri dengan tarif JD & pencairan profit',
                'requires_team' => true,
            ],
            [
                'key' => 'cs',
                'label' => 'Customer Service (CS)',
                'description' => 'Penanganan chat WA Business, report chat harian, & input order',
                'requires_team' => true,
            ],
            [
                'key' => 'finance',
                'label' => 'Finance Tim',
                'description' => 'Validasi order, rekonsiliasi COD, spend iklan, & gaji CS tim',
                'requires_team' => true,
            ],
            [
                'key' => 'leader',
                'label' => 'Ketua Tim / Dealer',
                'description' => 'Pemimpin operasional tim dengan tarif khusus Ketua/Upline',
                'requires_team' => true,
            ],
            [
                'key' => 'accounting',
                'label' => 'Akuntansi (Lintas Tim)',
                'description' => 'Akses pemantauan keuangan & laporan lintas seluruh tim',
                'requires_team' => false,
            ],
            [
                'key' => 'owner',
                'label' => 'Super Admin (Owner)',
                'description' => 'Akses penuh seluruh tim, master data, akun, dan hak akses menu',
                'requires_team' => false,
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function presetKeys(): array
    {
        return array_column($this->rolePresets(), 'key');
    }

    public function presetRequiresTeam(string $preset): bool
    {
        foreach ($this->rolePresets() as $item) {
            if ($item['key'] === $preset) {
                return $item['requires_team'];
            }
        }

        return true;
    }

    public function inferPresetForUser(User $user, ?TeamUser $primaryMembership): string
    {
        if ($user->global_role === 'owner') {
            return 'owner';
        }
        if ($user->global_role === 'accounting') {
            return 'accounting';
        }
        if (! $primaryMembership) {
            return 'cs';
        }
        if ($primaryMembership->team_role === 'leader') {
            return 'leader';
        }
        if ($primaryMembership->team_role === 'finance' || $primaryMembership->is_finance) {
            return 'finance';
        }
        if ($primaryMembership->is_junior_dealer) {
            return 'junior_dealer';
        }
        if ($primaryMembership->is_advertiser && $primaryMembership->is_cs) {
            return 'advertiser_cs';
        }
        if ($primaryMembership->is_advertiser || $primaryMembership->team_role === 'advertiser') {
            return 'advertiser';
        }

        return 'cs';
    }

    /**
     * Map preset + optional advanced overrides into normalized users.global_role and team_user attributes.
     *
     * @param  array<string, mixed>  $data
     * @return array{global_role: string, membership: array<string, mixed>|null}
     */
    public function resolveRoleMapping(array $data): array
    {
        $preset = (string) ($data['role_preset'] ?? 'cs');
        $teamId = isset($data['team_id']) && $data['team_id'] !== null && $data['team_id'] !== ''
            ? (int) $data['team_id']
            : null;

        if ($preset === 'owner') {
            return [
                'global_role' => 'owner',
                'membership' => $teamId ? [
                    'team_id' => $teamId,
                    'team_role' => 'leader',
                    'is_advertiser' => (bool) ($data['is_advertiser'] ?? false),
                    'is_junior_dealer' => false,
                    'is_cs' => (bool) ($data['is_cs'] ?? false),
                    'is_finance' => false,
                    'handling_mode' => $data['handling_mode'] ?? 'shared_cs',
                    'daily_box_target' => round((float) ($data['daily_box_target'] ?? 0), 2),
                ] : null,
            ];
        }

        if ($preset === 'accounting') {
            return [
                'global_role' => 'accounting',
                'membership' => $teamId ? [
                    'team_id' => $teamId,
                    'team_role' => 'finance',
                    'is_advertiser' => false,
                    'is_junior_dealer' => false,
                    'is_cs' => false,
                    'is_finance' => true,
                    'handling_mode' => null,
                    'daily_box_target' => 0.0,
                ] : null,
            ];
        }

        $defaults = match ($preset) {
            'advertiser' => [
                'team_role' => 'advertiser',
                'is_advertiser' => true,
                'is_junior_dealer' => false,
                'is_cs' => false,
                'is_finance' => false,
                'handling_mode' => 'shared_cs',
            ],
            'advertiser_cs' => [
                'team_role' => 'advertiser',
                'is_advertiser' => true,
                'is_junior_dealer' => false,
                'is_cs' => true,
                'is_finance' => false,
                'handling_mode' => 'self_cs',
            ],
            'junior_dealer' => [
                'team_role' => 'advertiser',
                'is_advertiser' => true,
                'is_junior_dealer' => true,
                'is_cs' => false,
                'is_finance' => false,
                'handling_mode' => 'shared_cs',
            ],
            'finance' => [
                'team_role' => 'finance',
                'is_advertiser' => false,
                'is_junior_dealer' => false,
                'is_cs' => false,
                'is_finance' => true,
                'handling_mode' => null,
            ],
            'leader' => [
                'team_role' => 'leader',
                'is_advertiser' => true,
                'is_junior_dealer' => false,
                'is_cs' => false,
                'is_finance' => false,
                'handling_mode' => 'shared_cs',
            ],
            default => [
                'team_role' => 'cs',
                'is_advertiser' => false,
                'is_junior_dealer' => false,
                'is_cs' => true,
                'is_finance' => false,
                'handling_mode' => 'shared_cs',
            ],
        };

        $useAdvanced = (bool) ($data['use_advanced_flags'] ?? false);
        $isAdvertiser = $useAdvanced && array_key_exists('is_advertiser', $data)
            ? (bool) $data['is_advertiser']
            : $defaults['is_advertiser'];
        $isJuniorDealer = $useAdvanced && array_key_exists('is_junior_dealer', $data)
            ? (bool) $data['is_junior_dealer']
            : $defaults['is_junior_dealer'];
        $isCs = $useAdvanced && array_key_exists('is_cs', $data)
            ? (bool) $data['is_cs']
            : $defaults['is_cs'];
        $isFinance = $useAdvanced && array_key_exists('is_finance', $data)
            ? (bool) $data['is_finance']
            : $defaults['is_finance'];

        // Junior Dealer is always also an advertiser
        if ($isJuniorDealer) {
            $isAdvertiser = true;
        }

        $handlingMode = ! empty($data['handling_mode'])
            ? (string) $data['handling_mode']
            : ($isAdvertiser && $isCs ? 'self_cs' : $defaults['handling_mode']);

        return [
            'global_role' => 'member',
            'membership' => $teamId ? [
                'team_id' => $teamId,
                'team_role' => $defaults['team_role'],
                'is_advertiser' => $isAdvertiser,
                'is_junior_dealer' => $isJuniorDealer,
                'is_cs' => $isCs,
                'is_finance' => $isFinance,
                'handling_mode' => $handlingMode,
                'daily_box_target' => round((float) ($data['daily_box_target'] ?? 0), 2),
            ] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAccount(User $actor, array $data, ?Request $request = null): User
    {
        $mapping = $this->resolveRoleMapping($data);
        $aliases = $this->parseAliases($data['aliases'] ?? null);
        $email = strtolower(trim((string) $data['email']));

        $user = DB::transaction(function () use ($data, $email, $aliases, $mapping): User {
            $user = User::create([
                'name' => trim((string) $data['name']),
                'email' => $email,
                'password' => (string) $data['password'],
                'global_role' => $mapping['global_role'],
                'cs_code' => filled($data['cs_code'] ?? null) ? trim((string) $data['cs_code']) : null,
                'aliases_json' => ! empty($aliases) ? $aliases : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();

            if ($mapping['membership'] !== null) {
                $m = $mapping['membership'];
                TeamUser::create([
                    'team_id' => $m['team_id'],
                    'user_id' => $user->id,
                    'team_role' => $m['team_role'],
                    'is_advertiser' => $m['is_advertiser'],
                    'is_junior_dealer' => $m['is_junior_dealer'],
                    'is_cs' => $m['is_cs'],
                    'is_finance' => $m['is_finance'],
                    'daily_box_target' => $m['daily_box_target'],
                    'handling_mode' => $m['handling_mode'],
                    'joined_at' => now()->toDateString(),
                    'is_active' => true,
                ]);
            }

            return $user;
        });

        $teamName = $mapping['membership'] ? Team::find($mapping['membership']['team_id'])?->name : null;

        $this->activityLogger->log(
            'user_management',
            'user_created',
            "{$actor->name} membuat akun {$user->name} ({$user->email}) dengan peran {$data['role_preset']}"
                .($teamName ? " di {$teamName}" : ''),
            [
                'user' => $actor,
                'team_id' => $mapping['membership']['team_id'] ?? null,
                'subject' => $user,
                'subject_label' => "{$user->name} ({$user->email})",
                'after' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'global_role' => $user->global_role,
                    'cs_code' => $user->cs_code,
                    'is_active' => (bool) $user->is_active,
                    'role_preset' => $data['role_preset'],
                    'membership' => $mapping['membership'],
                ],
                'request' => $request,
            ]
        );

        return $user->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAccount(User $actor, User $target, array $data, ?Request $request = null): User
    {
        $mapping = $this->resolveRoleMapping($data);
        $nextActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : (bool) $target->is_active;
        $nextGlobalRole = $mapping['global_role'];

        $this->assertOwnerSafetyGuards($actor, $target, $nextGlobalRole, $nextActive);

        $before = [
            'name' => $target->name,
            'email' => $target->email,
            'global_role' => $target->global_role,
            'cs_code' => $target->cs_code,
            'is_active' => (bool) $target->is_active,
            'memberships' => $target->teamUsers()->where('is_active', true)->get([
                'team_id', 'team_role', 'is_advertiser', 'is_junior_dealer', 'is_cs', 'is_finance', 'handling_mode',
            ])->toArray(),
        ];

        $aliases = $this->parseAliases($data['aliases'] ?? null);
        $email = strtolower(trim((string) $data['email']));

        DB::transaction(function () use ($target, $data, $email, $aliases, $nextGlobalRole, $nextActive, $mapping): void {
            $target->update([
                'name' => trim((string) $data['name']),
                'email' => $email,
                'global_role' => $nextGlobalRole,
                'cs_code' => filled($data['cs_code'] ?? null) ? trim((string) $data['cs_code']) : null,
                'aliases_json' => ! empty($aliases) ? $aliases : null,
                'is_active' => $nextActive,
            ]);

            if ($mapping['membership'] !== null) {
                $m = $mapping['membership'];
                TeamUser::updateOrCreate(
                    ['team_id' => $m['team_id'], 'user_id' => $target->id],
                    [
                        'team_role' => $m['team_role'],
                        'is_advertiser' => $m['is_advertiser'],
                        'is_junior_dealer' => $m['is_junior_dealer'],
                        'is_cs' => $m['is_cs'],
                        'is_finance' => $m['is_finance'],
                        'daily_box_target' => $m['daily_box_target'],
                        'handling_mode' => $m['handling_mode'],
                        'joined_at' => now()->toDateString(),
                        'left_at' => null,
                        'is_active' => true,
                    ]
                );

                // Deactivate other team memberships when moving a team member to a different team
                TeamUser::where('user_id', $target->id)
                    ->where('team_id', '!=', $m['team_id'])
                    ->where('is_active', true)
                    ->update([
                        'is_active' => false,
                        'left_at' => now()->toDateString(),
                    ]);
            } elseif (in_array($nextGlobalRole, ['owner', 'accounting'], true)) {
                TeamUser::where('user_id', $target->id)
                    ->where('is_active', true)
                    ->update([
                        'is_active' => false,
                        'left_at' => now()->toDateString(),
                    ]);
            }
        });

        if (! $nextActive) {
            $this->purgeUserSessions($target->id);
        }

        $target->refresh();

        $this->activityLogger->log(
            'user_management',
            'user_updated',
            "{$actor->name} memperbarui akun {$target->name} ({$target->email})",
            [
                'user' => $actor,
                'team_id' => $mapping['membership']['team_id'] ?? null,
                'subject' => $target,
                'subject_label' => "{$target->name} ({$target->email})",
                'before' => $before,
                'after' => [
                    'name' => $target->name,
                    'email' => $target->email,
                    'global_role' => $target->global_role,
                    'cs_code' => $target->cs_code,
                    'is_active' => (bool) $target->is_active,
                    'role_preset' => $data['role_preset'] ?? null,
                    'membership' => $mapping['membership'],
                ],
                'request' => $request,
            ]
        );

        return $target;
    }

    public function resetPassword(User $actor, User $target, string $newPassword, ?Request $request = null): void
    {
        $target->update([
            'password' => $newPassword,
        ]);

        $exceptSessionId = ($target->id === $actor->id && $request?->hasSession())
            ? $request->session()->getId()
            : null;

        $this->purgeUserSessions($target->id, $exceptSessionId);

        $this->activityLogger->log(
            'user_management',
            'user_password_reset',
            "{$actor->name} menyetel ulang kata sandi akun {$target->name} ({$target->email})",
            [
                'user' => $actor,
                'subject' => $target,
                'subject_label' => "{$target->name} ({$target->email})",
                'meta' => ['sessions_revoked' => true],
                'request' => $request,
            ]
        );
    }

    public function toggleActive(User $actor, User $target, ?Request $request = null): User
    {
        $nextActive = ! (bool) $target->is_active;
        $this->assertOwnerSafetyGuards($actor, $target, (string) $target->global_role, $nextActive);

        $before = ['is_active' => (bool) $target->is_active];
        $target->update(['is_active' => $nextActive]);

        if (! $nextActive) {
            $this->purgeUserSessions($target->id);
        }

        $statusLabel = $nextActive ? 'diaktifkan' : 'dinonaktifkan';

        $this->activityLogger->log(
            'user_management',
            'user_status_toggled',
            "{$actor->name} mengubah status akun {$target->name} ({$target->email}) menjadi {$statusLabel}",
            [
                'user' => $actor,
                'subject' => $target,
                'subject_label' => "{$target->name} ({$target->email})",
                'before' => $before,
                'after' => ['is_active' => $nextActive],
                'request' => $request,
            ]
        );

        return $target->fresh();
    }

    protected function assertOwnerSafetyGuards(User $actor, User $target, string $nextGlobalRole, bool $nextActive): void
    {
        if ($target->id === $actor->id && (! $nextActive || $nextGlobalRole !== 'owner')) {
            throw ValidationException::withMessages([
                'role_preset' => 'Anda tidak dapat menonaktifkan atau menurunkan peran Super Admin milik akun sendiri.',
            ]);
        }

        $isLosingActiveOwner = $target->isOwner() && $target->is_active && (! $nextActive || $nextGlobalRole !== 'owner');
        if ($isLosingActiveOwner) {
            $otherActiveOwners = User::where('global_role', 'owner')
                ->where('is_active', true)
                ->where('id', '!=', $target->id)
                ->count();

            if ($otherActiveOwners === 0) {
                throw ValidationException::withMessages([
                    'role_preset' => 'Minimal harus selalu ada 1 akun Super Admin (Owner) yang aktif di sistem.',
                ]);
            }
        }
    }

    /**
     * @return array<int, string>
     */
    protected function parseAliases(mixed $raw): array
    {
        if (is_array($raw)) {
            $items = $raw;
        } else {
            $items = preg_split('/[,;\r\n]+/', (string) $raw) ?: [];
        }

        $clean = [];
        foreach ($items as $item) {
            $trimmed = trim((string) $item);
            if ($trimmed !== '') {
                $clean[$trimmed] = true;
            }
        }

        return array_keys($clean);
    }

    protected function purgeUserSessions(int $userId, ?string $exceptSessionId = null): void
    {
        if (! Schema::hasTable('sessions')) {
            return;
        }

        DB::table('sessions')
            ->where('user_id', $userId)
            ->when($exceptSessionId !== null, fn ($q) => $q->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}

