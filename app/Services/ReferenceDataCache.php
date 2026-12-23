<?php

namespace App\Services;

use App\Models\Courier;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\RoleMenuPermission;
use App\Models\Team;
use App\Models\UserMenuPermission;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Cache;

/**
 * Octane-safe reference data cache combining per-request attribute memoization
 * with short-lived Laravel Cache entries storing ONLY plain PHP arrays (fully
 * compatible with Laravel 13's `serializable_classes => false` security default)
 * and explicit write-through invalidation.
 *
 * Notice: Stores zero mutable state on the service instance itself, making it
 * 100% safe across persistent Octane/RoadRunner worker lifecycles.
 */
class ReferenceDataCache
{
    private const TTL_SECONDS = 300;

    private const KEY_ACTIVE_TEAMS = 'omsetin:ref:teams:active:v2';

    private const KEY_ACTIVE_COURIERS = 'omsetin:ref:couriers:active:v2';

    private const KEY_PAYMENT_METHODS = 'omsetin:ref:payment_methods:v2';

    private const KEY_ACTIVE_BUNDLES_COMPACT = 'omsetin:ref:bundles:active:compact:v2';

    private const KEY_ACTIVE_BUNDLES_BONUS = 'omsetin:ref:bundles:active:bonus:v2';

    private const KEY_ROLE_MENUS = 'omsetin:ref:role_menus:v2';

    private const PREFIX_USER_MENU = 'omsetin:ref:user_menu:v2:';

    /**
     * @return EloquentCollection<int, Team>
     */
    public function activeTeams(): EloquentCollection
    {
        return $this->rememberPerRequest(self::KEY_ACTIVE_TEAMS, function (): EloquentCollection {
            $rows = $this->rememberPlainArray(
                self::KEY_ACTIVE_TEAMS,
                fn (): array => Team::where('is_active', true)
                    ->orderBy('id')
                    ->get(['id', 'code', 'name', 'leader_user_id'])
                    ->map(fn (Team $t) => $t->getAttributes())
                    ->all()
            );

            return Team::hydrate($rows);
        });
    }

    public function defaultTeamId(): ?int
    {
        $aziz = $this->activeTeams()->firstWhere('code', 'TIM-AZIZ');

        return $aziz ? (int) $aziz->id : null;
    }

    /**
     * @return EloquentCollection<int, Courier>
     */
    public function activeCouriers(): EloquentCollection
    {
        return $this->rememberPerRequest(self::KEY_ACTIVE_COURIERS, function (): EloquentCollection {
            $rows = $this->rememberPlainArray(
                self::KEY_ACTIVE_COURIERS,
                fn (): array => Courier::where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'code', 'name'])
                    ->map(fn (Courier $c) => $c->getAttributes())
                    ->all()
            );

            return Courier::hydrate($rows);
        });
    }

    /**
     * @return EloquentCollection<int, PaymentMethod>
     */
    public function paymentMethods(): EloquentCollection
    {
        return $this->rememberPerRequest(self::KEY_PAYMENT_METHODS, function (): EloquentCollection {
            $rows = $this->rememberPlainArray(
                self::KEY_PAYMENT_METHODS,
                fn (): array => PaymentMethod::orderBy('id')
                    ->get(['id', 'code', 'name', 'fee_percent', 'tax_on_fee_percent'])
                    ->map(fn (PaymentMethod $m) => $m->getAttributes())
                    ->all()
            );

            return PaymentMethod::hydrate($rows);
        });
    }

    /**
     * @return EloquentCollection<int, ProductBundle>
     */
    public function activeBundlesCompact(): EloquentCollection
    {
        return $this->rememberPerRequest(self::KEY_ACTIVE_BUNDLES_COMPACT, function (): EloquentCollection {
            $rows = $this->rememberPlainArray(
                self::KEY_ACTIVE_BUNDLES_COMPACT,
                fn (): array => ProductBundle::where('is_active', true)
                    ->orderBy('id')
                    ->get([
                        'id', 'code', 'name', 'selling_price', 'entry_dealer_cogs',
                        'junior_dealer_cogs', 'total_box', 'pv', 'default_promo_cost',
                    ])
                    ->map(fn (ProductBundle $b) => $b->getAttributes())
                    ->all()
            );

            return ProductBundle::hydrate($rows);
        });
    }

    /**
     * @return EloquentCollection<int, ProductBundle>
     */
    public function activeBundlesWithBonus(): EloquentCollection
    {
        return $this->rememberPerRequest(self::KEY_ACTIVE_BUNDLES_BONUS, function (): EloquentCollection {
            $rows = $this->rememberPlainArray(
                self::KEY_ACTIVE_BUNDLES_BONUS,
                fn (): array => ProductBundle::where('is_active', true)
                    ->with('bonusProduct:id,sku,name')
                    ->orderBy('id')
                    ->get()
                    ->map(fn (ProductBundle $b) => [
                        'attributes' => $b->getAttributes(),
                        'bonus' => $b->bonusProduct?->getAttributes(),
                    ])
                    ->all()
            );

            $bundles = ProductBundle::hydrate(array_column($rows, 'attributes'));
            foreach ($bundles as $idx => $bundle) {
                $bonusAttrs = $rows[$idx]['bonus'] ?? null;
                $bundle->setRelation(
                    'bonusProduct',
                    is_array($bonusAttrs) ? Product::hydrate([$bonusAttrs])->first() : null
                );
            }

            return $bundles;
        });
    }

    /**
     * Map of role_key => raw allowed_menus_json array stored in DB.
     *
     * @return array<string, array<int, string>>
     */
    public function roleMenuMap(): array
    {
        return $this->rememberPerRequest(self::KEY_ROLE_MENUS, function (): array {
            return $this->rememberPlainArray(
                self::KEY_ROLE_MENUS,
                function (): array {
                    $map = [];
                    foreach (RoleMenuPermission::all(['role_key', 'allowed_menus_json']) as $row) {
                        if (is_array($row->allowed_menus_json)) {
                            $map[(string) $row->role_key] = $row->allowed_menus_json;
                        }
                    }

                    return $map;
                }
            );
        });
    }

    /**
     * Raw allowed_menus_json override for a user, or null if inheriting from role.
     *
     * @return array<int, string>|null
     */
    public function userMenuOverride(int $userId): ?array
    {
        $key = self::PREFIX_USER_MENU . $userId;

        $wrapped = $this->rememberPerRequest($key, function () use ($key, $userId): array {
            return $this->rememberPlainArray(
                $key,
                function () use ($userId): array {
                    $row = UserMenuPermission::where('user_id', $userId)->first(['allowed_menus_json']);

                    return [
                        'has_override' => $row !== null && is_array($row->allowed_menus_json),
                        'menus' => ($row && is_array($row->allowed_menus_json)) ? $row->allowed_menus_json : null,
                    ];
                }
            );
        });

        return ! empty($wrapped['has_override']) && is_array($wrapped['menus'] ?? null)
            ? $wrapped['menus']
            : null;
    }

    public function forgetTeams(): void
    {
        $this->forgetKey(self::KEY_ACTIVE_TEAMS);
    }

    public function forgetCouriers(): void
    {
        $this->forgetKey(self::KEY_ACTIVE_COURIERS);
    }

    public function forgetCatalog(): void
    {
        $this->forgetKey(self::KEY_ACTIVE_BUNDLES_COMPACT);
        $this->forgetKey(self::KEY_ACTIVE_BUNDLES_BONUS);
    }

    public function forgetRoleMenus(): void
    {
        $this->forgetKey(self::KEY_ROLE_MENUS);
    }

    public function forgetUserMenu(int $userId): void
    {
        $this->forgetKey(self::PREFIX_USER_MENU . $userId);
    }

    public function forgetAll(): void
    {
        $this->forgetTeams();
        $this->forgetCouriers();
        $this->forgetCatalog();
        $this->forgetRoleMenus();
        $this->forgetKey(self::KEY_PAYMENT_METHODS);
    }

    /**
     * Use local filesystem cache when default cache store is `database` so reading static
     * reference tables never incurs an extra SQL round-trip, while honoring Redis/Memcached/Octane if configured.
     */
    protected function cacheStore(): CacheRepository
    {
        $defaultDriver = (string) config('cache.default', 'database');
        if ($defaultDriver === 'database') {
            return Cache::store('file');
        }

        return Cache::store($defaultDriver);
    }

    /**
     * @template T
     * @param  callable(): T  $resolver
     * @return T
     */
    protected function rememberPerRequest(string $key, callable $resolver): mixed
    {
        $request = app()->bound('request') ? request() : null;
        $attrKey = 'ref_cache:' . $key;

        if ($request && $request->attributes->has($attrKey)) {
            return $request->attributes->get($attrKey);
        }

        $value = $resolver();

        if ($request) {
            $request->attributes->set($attrKey, $value);
        }

        return $value;
    }

    /**
     * @param  callable(): array<int|string, mixed>  $resolver
     * @return array<int|string, mixed>
     */
    protected function rememberPlainArray(string $key, callable $resolver): array
    {
        // In unit/feature tests, skip cross-request persistent store so direct Eloquent inserts are always fresh
        if (app()->runningUnitTests()) {
            return $resolver();
        }

        $store = $this->cacheStore();
        $cached = $store->get($key);
        if (is_array($cached)) {
            return $cached;
        }

        $fresh = $resolver();
        $store->put($key, $fresh, self::TTL_SECONDS);

        return $fresh;
    }

    protected function forgetKey(string $key): void
    {
        $this->cacheStore()->forget($key);
        if (app()->bound('request')) {
            request()->attributes->remove('ref_cache:' . $key);
        }
    }
}
