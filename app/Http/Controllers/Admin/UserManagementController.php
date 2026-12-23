<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use App\Services\Admin\UserAccountService;
use App\Services\MenuAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserManagementController extends Controller
{
    public function __construct(
        protected UserAccountService $userAccounts,
        protected MenuAccessService $menuAccess,
    ) {}

    public function index(Request $request): Response
    {
        $this->ensureOwner($request);

        $roleLabelMap = collect($this->menuAccess->roleDefinitions())->pluck('label', 'key')->all();
        $roleLabelMap['owner'] = 'Super Admin (Owner)';
        $roleLabelMap['unassigned'] = 'Belum Tergabung Tim';

        $teams = app(\App\Services\ReferenceDataCache::class)->activeTeams();
        $ledTeamIdsByUser = [];
        foreach ($teams as $t) {
            if ($t->leader_user_id) {
                $ledTeamIdsByUser[(int) $t->leader_user_id][] = (int) $t->id;
            }
        }

        $users = User::query()
            ->with([
                'teamUsers' => fn ($q) => $q->where('is_active', true)->with('team:id,code,name')->orderBy('id'),
            ])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get([
                'id', 'name', 'email', 'global_role', 'cs_code', 'aliases_json',
                'is_active', 'google_id', 'password', 'created_at',
            ])
            ->map(function (User $u) use ($roleLabelMap, $ledTeamIdsByUser): array {
                $primary = $u->teamUsers->first();
                $roleKey = $this->menuAccess->resolveEffectiveRoleKeyFromLoaded(
                    $u,
                    $u->teamUsers,
                    $ledTeamIdsByUser[(int) $u->id] ?? []
                );
                $roleLabel = $roleLabelMap[$roleKey] ?? $roleKey;

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'global_role' => $u->global_role,
                    'cs_code' => $u->cs_code,
                    'aliases' => array_values((array) ($u->aliases_json ?? [])),
                    'is_active' => (bool) $u->is_active,
                    'has_google' => filled($u->google_id),
                    'has_password' => filled($u->password),
                    'effective_role_key' => $roleKey,
                    'effective_role_label' => $roleLabel,
                    'role_preset' => $this->userAccounts->inferPresetForUser($u, $primary),
                    'primary_membership' => $primary ? [
                        'team_id' => (int) $primary->team_id,
                        'team_name' => $primary->team?->name ?? 'Tim',
                        'team_code' => $primary->team?->code ?? '-',
                        'team_role' => $primary->team_role,
                        'is_advertiser' => (bool) $primary->is_advertiser,
                        'is_junior_dealer' => (bool) $primary->is_junior_dealer,
                        'is_cs' => (bool) $primary->is_cs,
                        'is_finance' => (bool) $primary->is_finance,
                        'handling_mode' => $primary->handling_mode,
                        'daily_box_target' => (float) ($primary->daily_box_target ?? 0),
                    ] : null,
                    'teams_summary' => $u->teamUsers->map(fn ($tu) => [
                        'team_id' => (int) $tu->team_id,
                        'name' => $tu->team?->name ?? 'Tim',
                        'code' => $tu->team?->code ?? '-',
                        'team_role' => $tu->team_role,
                    ])->values()->all(),
                    'created_at' => $u->created_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();

        $teamsPayload = $teams->map(fn ($t) => [
            'id' => $t->id,
            'code' => $t->code,
            'name' => $t->name,
        ])->values();

        $total = count($users);
        $active = count(array_filter($users, fn ($u) => $u['is_active']));
        $advertisers = count(array_filter($users, fn ($u) => in_array($u['effective_role_key'], ['advertiser', 'junior_dealer'], true) || ($u['primary_membership']['is_advertiser'] ?? false)));
        $csCount = count(array_filter($users, fn ($u) => $u['effective_role_key'] === 'cs' || ($u['primary_membership']['is_cs'] ?? false)));

        return Inertia::render('Admin/Users', [
            'users' => $users,
            'teams' => $teamsPayload,
            'rolePresets' => $this->userAccounts->rolePresets(),
            'summary' => [
                'total' => $total,
                'active' => $active,
                'inactive' => $total - $active,
                'advertisers' => $advertisers,
                'cs' => $csCount,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $this->ensureOwner($request);
        $validated = $this->validateUserPayload($request, isCreate: true);

        $created = $this->userAccounts->createAccount($actor, $validated, $request);

        return back()->with('success', "Akun {$created->name} ({$created->email}) berhasil dibuat dan langsung siap digunakan.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $actor = $this->ensureOwner($request);
        $validated = $this->validateUserPayload($request, isCreate: false, ignoreUser: $user);

        $updated = $this->userAccounts->updateAccount($actor, $user, $validated, $request);

        return back()->with('success', "Data akun {$updated->name} berhasil diperbarui.");
    }

    public function updatePassword(Request $request, User $user): RedirectResponse
    {
        $actor = $this->ensureOwner($request);

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed'],
        ], [
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        $this->userAccounts->resetPassword($actor, $user, (string) $validated['password'], $request);

        return back()->with('success', "Kata sandi untuk {$user->name} berhasil diperbarui dan sesi perangkat lain dikeluarkan.");
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        $actor = $this->ensureOwner($request);
        $updated = $this->userAccounts->toggleActive($actor, $user, $request);
        $label = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akun {$updated->name} berhasil {$label}.");
    }

    protected function ensureOwner(Request $request): User
    {
        $actor = $request->user();
        if (! $actor || ! $actor->isOwner()) {
            abort(403, 'Hanya Super Admin (Owner) yang dapat mengelola akun pengguna.');
        }

        return $actor;
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateUserPayload(Request $request, bool $isCreate, ?User $ignoreUser = null): array
    {
        $normalizedEmail = strtolower(trim((string) $request->input('email', '')));
        $request->merge(['email' => $normalizedEmail]);

        $preset = (string) $request->input('role_preset', 'cs');
        $requiresTeam = $this->userAccounts->presetRequiresTeam($preset);

        $rules = [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:150',
                Rule::unique('users', 'email')->ignore($ignoreUser?->id),
            ],
            'role_preset' => ['required', 'string', Rule::in($this->userAccounts->presetKeys())],
            'team_id' => $requiresTeam
                ? ['required', 'integer', 'exists:teams,id']
                : ['nullable', 'integer', 'exists:teams,id'],
            'cs_code' => ['nullable', 'string', 'max:30'],
            'aliases' => ['nullable', 'string', 'max:500'],
            'use_advanced_flags' => ['sometimes', 'boolean'],
            'is_advertiser' => ['sometimes', 'boolean'],
            'is_junior_dealer' => ['sometimes', 'boolean'],
            'is_cs' => ['sometimes', 'boolean'],
            'is_finance' => ['sometimes', 'boolean'],
            'handling_mode' => ['nullable', 'string', Rule::in(['shared_cs', 'dedicated_cs', 'self_cs'])],
            'daily_box_target' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'is_active' => ['sometimes', 'boolean'],
        ];

        if ($isCreate) {
            $rules['password'] = ['required', 'string', 'min:8', 'max:100'];
        }

        return $request->validate($rules, [
            'email.unique' => 'Email tersebut sudah terdaftar pada akun lain.',
            'team_id.required' => 'Pilih tim terlebih dahulu untuk peran ini.',
            'password.min' => 'Kata sandi awal minimal 8 karakter.',
        ]);
    }
}

