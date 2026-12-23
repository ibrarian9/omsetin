<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MenuAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MenuAccessController extends Controller
{
    public function index(Request $request, MenuAccessService $menuAccess): Response
    {
        $actor = $request->user();
        if (!$actor || !$actor->isOwner()) {
            abort(403, 'Hanya Super Admin (Owner) yang dapat mengatur pembatasan menu.');
        }

        $roles = $menuAccess->roleDefinitions();
        $roleLabelMap = collect($roles)->pluck('label', 'key')->all();
        $roleMenus = $menuAccess->allConfiguredRoleMenus();

        $ledTeamIdsByUser = [];
        foreach (app(\App\Services\ReferenceDataCache::class)->activeTeams() as $t) {
            if ($t->leader_user_id) {
                $ledTeamIdsByUser[(int) $t->leader_user_id][] = (int) $t->id;
            }
        }

        $users = User::query()
            ->with([
                'menuPermission:id,user_id,allowed_menus_json',
                'teamUsers' => fn ($q) => $q->where('is_active', true)->with('team:id,code,name'),
            ])
            ->where('global_role', '!=', 'owner')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'global_role', 'cs_code', 'is_active'])
            ->map(function (User $u) use ($menuAccess, $roleLabelMap, $roleMenus, $ledTeamIdsByUser): array {
                $roleKey = $menuAccess->resolveEffectiveRoleKeyFromLoaded(
                    $u,
                    $u->teamUsers,
                    $ledTeamIdsByUser[(int) $u->id] ?? []
                );
                $roleLabel = $roleLabelMap[$roleKey] ?? ($roleKey === 'unassigned' ? 'Belum Tergabung Tim' : $roleKey);
                $hasOverride = $u->menuPermission !== null;
                $customMenus = $hasOverride
                    ? $menuAccess->sanitizeMenuKeys((array) ($u->menuPermission->allowed_menus_json ?? []))
                    : null;
                $effectiveMenus = $hasOverride
                    ? $customMenus
                    : ($roleMenus[$roleKey] ?? $menuAccess->defaultMenusForRole($roleKey));

                $teams = $u->teamUsers->map(fn ($tu) => [
                    'team_id' => $tu->team_id,
                    'name' => $tu->team?->name ?? 'Tim',
                    'code' => $tu->team?->code ?? '-',
                    'team_role' => $tu->team_role,
                ])->values()->all();

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'global_role' => $u->global_role,
                    'cs_code' => $u->cs_code,
                    'is_active' => (bool) $u->is_active,
                    'effective_role_key' => $roleKey,
                    'effective_role_label' => $roleLabel,
                    'teams' => $teams,
                    'has_custom_override' => $hasOverride,
                    'custom_allowed_menus' => $customMenus,
                    'effective_allowed_menus' => $effectiveMenus,
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Admin/MenuAccess', [
            'menus' => $menuAccess->menuDefinitions(),
            'roles' => $roles,
            'roleMenus' => $roleMenus,
            'users' => $users,
            'initialTab' => $request->query('tab') === 'users' ? 'users' : 'roles',
            'initialSearch' => (string) $request->query('search', ''),
        ]);
    }

    public function updateRole(Request $request, string $roleKey, MenuAccessService $menuAccess): RedirectResponse
    {
        $actor = $request->user();
        if (!$actor || !$actor->isOwner()) {
            abort(403, 'Hanya Super Admin (Owner) yang dapat mengubah pembatasan menu.');
        }

        if (!in_array($roleKey, MenuAccessService::ROLE_KEYS, true)) {
            abort(404, 'Peran tidak ditemukan.');
        }

        $validated = $request->validate([
            'allowed_menus' => ['present', 'array'],
            'allowed_menus.*' => ['string', Rule::in($menuAccess->allMenuKeys())],
        ]);

        $saved = $menuAccess->updateRoleMenus($actor, $roleKey, $validated['allowed_menus'], $request);
        $roleLabel = collect($menuAccess->roleDefinitions())->firstWhere('key', $roleKey)['label'] ?? $roleKey;

        return back()->with('success', "Akses menu untuk peran {$roleLabel} diperbarui (" . count($saved) . ' menu diizinkan).');
    }

    public function updateUser(Request $request, User $user, MenuAccessService $menuAccess): RedirectResponse
    {
        $actor = $request->user();
        if (!$actor || !$actor->isOwner()) {
            abort(403, 'Hanya Super Admin (Owner) yang dapat mengubah pembatasan menu user.');
        }

        if ($user->isOwner()) {
            throw ValidationException::withMessages([
                'mode' => 'Akun Super Admin (Owner) selalu memiliki akses penuh ke seluruh menu.',
            ]);
        }

        $validated = $request->validate([
            'mode' => ['required', Rule::in(['inherit', 'custom'])],
            'allowed_menus' => ['nullable', 'array'],
            'allowed_menus.*' => ['string', Rule::in($menuAccess->allMenuKeys())],
        ]);

        if ($validated['mode'] === 'inherit') {
            $menuAccess->updateUserMenus($actor, $user, null, $request);

            return back()->with('success', "Akses menu {$user->name} dikembalikan mengikuti pengaturan perannya.");
        }

        $saved = $menuAccess->updateUserMenus($actor, $user, $validated['allowed_menus'] ?? [], $request);

        return back()->with('success', "Pembatasan khusus untuk {$user->name} disimpan (" . count($saved) . ' menu diizinkan).');
    }
}

