<?php

namespace App\Services;

use App\Models\RoleMenuPermission;
use App\Models\User;
use App\Models\UserMenuPermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class MenuAccessService
{
    public const ROLE_KEYS = [
        'accounting',
        'leader',
        'finance',
        'junior_dealer',
        'advertiser',
        'cs',
    ];

    /**
     * Master catalog of controllable application menus.
     *
     * @return array<int, array{key: string, label: string, group: string, route_name: string, description: string}>
     */
    public function menuDefinitions(): array
    {
        return [
            [
                'key' => 'dashboard',
                'label' => 'Dashboard',
                'group' => 'Utama & Order',
                'route_name' => 'dashboard',
                'description' => 'Ringkasan metrik eksekutif & grafik tren harian',
            ],
            [
                'key' => 'orders_list',
                'label' => 'Daftar Order',
                'group' => 'Utama & Order',
                'route_name' => 'orders.index',
                'description' => 'Lihat daftar order, detail resi, edit order (Manager), & update status/pencairan (Adv/JD)',
            ],
            [
                'key' => 'orders_input',
                'label' => 'Input Order',
                'group' => 'Utama & Order',
                'route_name' => 'orders.ai-import',
                'description' => 'Input order satuan, batch, & AI Paste Chat',
            ],
            [
                'key' => 'return_tracker',
                'label' => 'Tracker Return',
                'group' => 'Utama & Order',
                'route_name' => 'returns.index',
                'description' => 'Pantau posisi paket return, box & sachet, kerugian ongkir balik, serta rekap per PIC dan produk',
            ],
            [
                'key' => 'cs_activity',
                'label' => 'Report Chat Harian CS',
                'group' => 'Utama & Order',
                'route_name' => 'cs-activity.index',
                'description' => 'Input & pantau report chat masuk harian serta closing rate CS',
            ],
            [
                'key' => 'cs_wa_ai',
                'label' => 'WA Business & ID Chat AI',
                'group' => 'Utama & Order',
                'route_name' => 'cs-activity.wa.workspace',
                'description' => 'Koneksi QR WA Business, tarik riwayat chat, analisis ID Chat AI (.txt), & rekap ID valid',
            ],
            [
                'key' => 'ads_spend',
                'label' => 'Spend Iklan',
                'group' => 'Iklan & Keuangan',
                'route_name' => 'ads.daily-analysis',
                'description' => 'Input & analisis spend iklan harian, batch, dan verifikasi',
            ],
            [
                'key' => 'finance_cod',
                'label' => 'Rekon COD & Bonus',
                'group' => 'Iklan & Keuangan',
                'route_name' => 'finance.cod-reconciliation',
                'description' => 'Rekonsiliasi dana COD ekspedisi & pengiriman bonus',
            ],
            [
                'key' => 'finance_cs_salary',
                'label' => 'Gaji CS',
                'group' => 'Iklan & Keuangan',
                'route_name' => 'finance.cs-salary',
                'description' => 'Perhitungan gaji kotor, komisi per box, potongan return bulan lalu, & bonus kelipatan CS',
            ],
            [
                'key' => 'performance_teams',
                'label' => 'Komparasi Tim',
                'group' => 'Performa & Master',
                'route_name' => 'performance.teams',
                'description' => 'Perbandingan omset, profit, & performa antar tim',
            ],
            [
                'key' => 'performance_members',
                'label' => 'Scorecard CS',
                'group' => 'Performa & Master',
                'route_name' => 'performance.members',
                'description' => 'Scorecard performa CS dan PV penjual berbasis Box',
            ],
            [
                'key' => 'analytics_products_regions',
                'label' => 'Produk & Wilayah',
                'group' => 'Performa & Master',
                'route_name' => 'analytics.products-regions',
                'description' => 'Analisa produk terlaris, repeat, return, dan persebaran wilayah berbasis Box',
            ],
            [
                'key' => 'teams',
                'label' => 'Kelola Tim',
                'group' => 'Performa & Master',
                'route_name' => 'teams.index',
                'description' => 'Daftar tim, anggota, & pengaturan status Junior Dealer (JD)',
            ],
            [
                'key' => 'products',
                'label' => 'Katalog Produk',
                'group' => 'Performa & Master',
                'route_name' => 'products.index',
                'description' => 'Katalog produk, paket bundling, & harga tier',
            ],
            [
                'key' => 'activity_logs',
                'label' => 'Log Aktivitas',
                'group' => 'Performa & Master',
                'route_name' => 'activity-logs.index',
                'description' => 'Audit log login, input, perubahan order, & akses',
            ],
            [
                'key' => 'guide_tutorial',
                'label' => 'Tutorial & FAQ',
                'group' => 'Bantuan & Akun',
                'route_name' => 'guide.tutorial',
                'description' => 'Panduan penggunaan sistem & tanya jawab',
            ],
            [
                'key' => 'profile',
                'label' => 'Profil & Keamanan',
                'group' => 'Bantuan & Akun',
                'route_name' => 'profile.edit',
                'description' => 'Ubah profil, password, akun Google, & sesi aktif',
            ],
        ];
    }

    /**
     * Configurable roles managed by Super Admin (Owner).
     *
     * @return array<int, array{key: string, label: string, description: string}>
     */
    public function roleDefinitions(): array
    {
        return [
            [
                'key' => 'accounting',
                'label' => 'Akuntansi',
                'description' => 'Akses akuntansi lintas tim',
            ],
            [
                'key' => 'leader',
                'label' => 'Ketua Tim / Dealer',
                'description' => 'Pemimpin / Dealer utama dalam tim',
            ],
            [
                'key' => 'finance',
                'label' => 'Finance Tim',
                'description' => 'Pengelola keuangan & validasi order per tim',
            ],
            [
                'key' => 'junior_dealer',
                'label' => 'Junior Dealer (JD)',
                'description' => 'Pengiklan modal sendiri dengan pencairan profit',
            ],
            [
                'key' => 'advertiser',
                'label' => 'Advertiser (Adv)',
                'description' => 'Pengiklan modal tim (termasuk Adv CS Mandiri)',
            ],
            [
                'key' => 'cs',
                'label' => 'Customer Service (CS)',
                'description' => 'Penanganan chat WA & input order CS',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function allMenuKeys(): array
    {
        return array_column($this->menuDefinitions(), 'key');
    }

    public function menuLabel(string $menuKey): string
    {
        foreach ($this->menuDefinitions() as $def) {
            if ($def['key'] === $menuKey) {
                return $def['label'];
            }
        }

        return $menuKey;
    }

    /**
     * Default allowed menus per role when no DB override is stored yet.
     *
     * @return array<int, string>
     */
    public function defaultMenusForRole(string $roleKey): array
    {
        return match ($roleKey) {
            'cs' => [
                'dashboard',
                'orders_list',
                'orders_input',
                'return_tracker',
                'cs_activity',
                'cs_wa_ai',
                'guide_tutorial',
                'profile',
            ],
            'unassigned' => [
                'dashboard',
                'guide_tutorial',
                'profile',
            ],
            default => $this->allMenuKeys(),
        };
    }

    /**
     * Filter arbitrary array of menu keys strictly to valid defined keys preserving canonical order.
     *
     * @param array<int, mixed> $keys
     * @return array<int, string>
     */
    public function sanitizeMenuKeys(array $keys): array
    {
        $lookup = array_flip(array_map('strval', $keys));
        $sanitized = [];

        foreach ($this->allMenuKeys() as $menuKey) {
            if (isset($lookup[$menuKey])) {
                $sanitized[] = $menuKey;
            }
        }

        return $sanitized;
    }

    public function resolveEffectiveRoleKey(User $user, ?int $teamId = null): string
    {
        if ($user->isOwner()) {
            return 'owner';
        }
        if ($user->isAccounting()) {
            return 'accounting';
        }

        $profile = $user->teamPermissionProfile($teamId);
        if (empty($profile['has_active_team'])) {
            return 'unassigned';
        }

        return match (true) {
            ($profile['team_role'] ?? null) === 'leader' => 'leader',
            ($profile['team_role'] ?? null) === 'finance' => 'finance',
            !empty($profile['is_junior_dealer']) => 'junior_dealer',
            !empty($profile['is_advertiser']) => 'advertiser',
            !empty($profile['is_cs']) => 'cs',
            default => 'cs',
        };
    }

    /**
     * Zero-query effective role resolver for bulk admin listings where teamUsers and active team leaders are already loaded.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\TeamUser>  $activeMemberships
     * @param  array<int>  $ledTeamIds
     */
    public function resolveEffectiveRoleKeyFromLoaded(User $user, $activeMemberships, array $ledTeamIds = []): string
    {
        if ($user->isOwner()) {
            return 'owner';
        }
        if ($user->isAccounting()) {
            return 'accounting';
        }

        $activeTeamIds = array_values(array_unique(array_merge(
            $activeMemberships->pluck('team_id')->map(fn ($id) => (int) $id)->all(),
            $ledTeamIds
        )));

        if (empty($activeTeamIds)) {
            return 'unassigned';
        }

        $resolvedTeamId = $activeTeamIds[0];
        $membership = $activeMemberships->firstWhere('team_id', $resolvedTeamId);
        $isLeader = in_array($resolvedTeamId, $ledTeamIds, true) || $membership?->team_role === 'leader';
        $isFinance = (bool) ($membership && ($membership->is_finance || $membership->team_role === 'finance'));

        if ($isLeader) {
            return 'leader';
        }
        if ($isFinance) {
            return 'finance';
        }
        if (! empty($membership?->is_junior_dealer)) {
            return 'junior_dealer';
        }
        if (! empty($membership?->is_advertiser) || $membership?->team_role === 'advertiser') {
            return 'advertiser';
        }

        return 'cs';
    }

    /**
     * Resolve effective allowed menus for a user (per-user override > DB role config > role default).
     * Super Admin (Owner) is always unrestricted.
     *
     * @return array<int, string>
     */
    public function allowedMenusForUser(User $user, ?int $teamId = null): array
    {
        if ($user->isOwner()) {
            return $this->allMenuKeys();
        }

        $roleKey = $this->resolveEffectiveRoleKey($user, $teamId);
        $request = app()->bound('request') ? request() : null;
        $cacheKey = "omsetin.menu_access.{$user->id}.{$roleKey}";

        if ($request && $request->attributes->has($cacheKey)) {
            return $request->attributes->get($cacheKey);
        }

        $refCache = app(ReferenceDataCache::class);
        $userOverrideMenus = $refCache->userMenuOverride((int) $user->id);
        if (is_array($userOverrideMenus)) {
            $allowed = $this->sanitizeMenuKeys($userOverrideMenus);
        } else {
            $allowed = $this->getConfiguredMenusForRole($roleKey);
        }

        if ($request) {
            $request->attributes->set($cacheKey, $allowed);
        }

        return $allowed;
    }

    /**
     * @return array<int, string>
     */
    public function getConfiguredMenusForRole(string $roleKey): array
    {
        if ($roleKey === 'owner') {
            return $this->allMenuKeys();
        }

        $roleMap = app(ReferenceDataCache::class)->roleMenuMap();
        if (isset($roleMap[$roleKey]) && is_array($roleMap[$roleKey])) {
            return $this->sanitizeMenuKeys($roleMap[$roleKey]);
        }

        return $this->defaultMenusForRole($roleKey);
    }

    /**
     * Map of all configurable role keys => effective menu keys array.
     *
     * @return array<string, array<int, string>>
     */
    public function allConfiguredRoleMenus(): array
    {
        $roleMap = app(ReferenceDataCache::class)->roleMenuMap();
        $result = [];

        foreach (self::ROLE_KEYS as $roleKey) {
            $raw = $roleMap[$roleKey] ?? null;
            $result[$roleKey] = is_array($raw)
                ? $this->sanitizeMenuKeys($raw)
                : $this->defaultMenusForRole($roleKey);
        }

        return $result;
    }

    public function canAccessMenu(User $user, string $menuKey, ?int $teamId = null): bool
    {
        if ($user->isOwner()) {
            return true;
        }

        return in_array($menuKey, $this->allowedMenusForUser($user, $teamId), true);
    }

    public function resolveSessionTeamId(Request $request): ?int
    {
        $sessionTeam = $request->session()->get('active_team_id');

        return ($sessionTeam && $sessionTeam !== 'all' && $sessionTeam !== 'none' && is_numeric($sessionTeam))
            ? (int) $sessionTeam
            : null;
    }

    public function firstAccessibleRouteName(User $user, ?int $teamId = null): string
    {
        $allowedLookup = array_flip($this->allowedMenusForUser($user, $teamId));

        foreach ($this->menuDefinitions() as $def) {
            if (isset($allowedLookup[$def['key']])) {
                return $def['route_name'];
            }
        }

        return 'profile.edit';
    }

    /**
     * Redirect after authentication to the intended URL only if the user has permission to open it;
     * otherwise land on their first accessible menu route.
     */
    public function intendedRedirect(User $user, Request $request, string $query = ''): RedirectResponse
    {
        $teamId = $this->resolveSessionTeamId($request);
        $fallbackUrl = route($this->firstAccessibleRouteName($user, $teamId), absolute: false);
        $intended = $request->session()->pull('url.intended');

        if (is_string($intended) && $intended !== '' && $this->canAccessIntendedUrl($user, $intended, $request, $teamId)) {
            return redirect()->to($this->appendQueryString($intended, $query));
        }

        return redirect()->to($this->appendQueryString($fallbackUrl, $query));
    }

    protected function canAccessIntendedUrl(User $user, string $intendedUrl, Request $currentRequest, ?int $teamId = null): bool
    {
        $host = parse_url($intendedUrl, PHP_URL_HOST);
        if (is_string($host) && $host !== '' && strcasecmp($host, $currentRequest->getHost()) !== 0) {
            return false;
        }

        $path = parse_url($intendedUrl, PHP_URL_PATH) ?: '/';
        if (trim($path, '/') === '') {
            return false;
        }

        try {
            $route = Route::getRoutes()->match(Request::create($intendedUrl, 'GET'));
        } catch (\Throwable) {
            return false;
        }

        if (!$user->isOwner() && str_starts_with(trim($route->uri(), '/'), 'admin/')) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (!is_string($middleware) || !str_starts_with($middleware, 'menu:')) {
                continue;
            }

            foreach (explode(',', substr($middleware, 5)) as $menuKey) {
                $cleanKey = trim($menuKey);
                if ($cleanKey !== '' && !$this->canAccessMenu($user, $cleanKey, $teamId)) {
                    return false;
                }
            }
        }

        return true;
    }

    protected function appendQueryString(string $url, string $query): string
    {
        $cleanQuery = ltrim($query, '?&');
        if ($cleanQuery === '') {
            return $url;
        }

        return str_contains($url, '?') ? "{$url}&{$cleanQuery}" : "{$url}?{$cleanQuery}";
    }

    public function updateRoleMenus(User $actor, string $roleKey, array $menuKeys, ?Request $request = null): array
    {
        $sanitized = $this->sanitizeMenuKeys($menuKeys);
        $before = $this->getConfiguredMenusForRole($roleKey);

        RoleMenuPermission::updateOrCreate(
            ['role_key' => $roleKey],
            [
                'allowed_menus_json' => $sanitized,
                'updated_by_user_id' => $actor->id,
            ]
        );

        $this->flushRequestCache();

        app(ActivityLogger::class)->log(
            'access_control',
            'role_menu_permissions_updated',
            "{$actor->name} memperbarui pembatasan menu peran {$roleKey} (" . count($sanitized) . ' menu aktif)',
            [
                'user' => $actor,
                'subject_label' => "Peran: {$roleKey}",
                'before' => ['allowed_menus' => $before],
                'after' => ['allowed_menus' => $sanitized],
                'request' => $request,
            ]
        );

        return $sanitized;
    }

    /**
     * Save custom menu list for an individual user, or pass null to reset back to inheriting role defaults.
     *
     * @param array<int, string>|null $menuKeys
     * @return array<int, string>
     */
    public function updateUserMenus(User $actor, User $targetUser, ?array $menuKeys, ?Request $request = null): array
    {
        $beforeRecord = UserMenuPermission::where('user_id', $targetUser->id)->first();
        $before = $beforeRecord ? $beforeRecord->allowed_menus_json : null;

        if ($menuKeys === null) {
            UserMenuPermission::where('user_id', $targetUser->id)->delete();
            $this->flushRequestCache($targetUser->id);
            $resolved = $this->allowedMenusForUser($targetUser);

            app(ActivityLogger::class)->log(
                'access_control',
                'user_menu_permissions_reset',
                "{$actor->name} mengembalikan akses menu {$targetUser->name} mengikuti pengaturan peran",
                [
                    'user' => $actor,
                    'subject' => $targetUser,
                    'subject_label' => "{$targetUser->name} ({$targetUser->email})",
                    'before' => ['custom_allowed_menus' => $before],
                    'after' => ['custom_allowed_menus' => null],
                    'request' => $request,
                ]
            );

            return $resolved;
        }

        $sanitized = $this->sanitizeMenuKeys($menuKeys);

        UserMenuPermission::updateOrCreate(
            ['user_id' => $targetUser->id],
            [
                'allowed_menus_json' => $sanitized,
                'updated_by_user_id' => $actor->id,
            ]
        );

        $this->flushRequestCache($targetUser->id);

        app(ActivityLogger::class)->log(
            'access_control',
            'user_menu_permissions_updated',
            "{$actor->name} mengatur akses menu khusus untuk {$targetUser->name} (" . count($sanitized) . ' menu aktif)',
            [
                'user' => $actor,
                'subject' => $targetUser,
                'subject_label' => "{$targetUser->name} ({$targetUser->email})",
                'before' => ['custom_allowed_menus' => $before],
                'after' => ['custom_allowed_menus' => $sanitized],
                'request' => $request,
            ]
        );

        return $sanitized;
    }

    public function flushRequestCache(?int $userId = null): void
    {
        $refCache = app(ReferenceDataCache::class);
        if ($userId !== null) {
            $refCache->forgetUserMenu($userId);
        } else {
            $refCache->forgetRoleMenus();
        }

        if (!app()->bound('request')) {
            return;
        }

        $attributes = request()->attributes;
        $prefix = $userId !== null ? "omsetin.menu_access.{$userId}." : 'omsetin.menu_access.';

        foreach (array_keys($attributes->all()) as $key) {
            if (str_starts_with($key, $prefix)) {
                $attributes->remove($key);
            }
        }
    }
}

