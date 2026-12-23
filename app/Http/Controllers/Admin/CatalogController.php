<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\OrderFinancialCalculator;
use App\Services\ReferenceDataCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function __construct(
        protected ActivityLogger $activityLogger,
        protected OrderFinancialCalculator $calculator,
        protected ReferenceDataCache $referenceCache,
    ) {}

    public function index(Request $request): Response
    {
        $this->ensureOwner($request);

        $products = Product::query()
            ->withCount(['orderItems', 'bundleItems'])
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'type' => $p->type,
                'box_equivalent' => (float) $p->box_equivalent,
                'pv' => (int) ($p->pv ?? 0),
                'base_selling_price' => (float) $p->base_selling_price,
                'base_cogs_price' => (float) $p->base_cogs_price,
                'junior_dealer_cogs' => (float) ($p->junior_dealer_cogs ?: $p->base_cogs_price),
                'entry_dealer_cogs' => (float) ($p->entry_dealer_cogs ?: $p->base_cogs_price),
                'current_stock' => (int) $p->current_stock,
                'min_stock_alert' => (int) $p->min_stock_alert,
                'is_active' => (bool) $p->is_active,
                'order_items_count' => (int) ($p->order_items_count ?? 0),
                'bundle_items_count' => (int) ($p->bundle_items_count ?? 0),
            ])
            ->values()
            ->all();

        $bundles = ProductBundle::query()
            ->with([
                'items.product:id,sku,name,type,box_equivalent,pv,base_selling_price,junior_dealer_cogs,entry_dealer_cogs,base_cogs_price',
                'bonusProduct:id,sku,name',
            ])
            ->withCount('orderItems')
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get()
            ->map(function (ProductBundle $b): array {
                $effectivePv = $this->calculator->resolveBundlePv($b);

                return [
                    'id' => $b->id,
                    'code' => $b->code,
                    'name' => $b->name,
                    'selling_price' => (float) $b->selling_price,
                    'cogs_price' => (float) $b->cogs_price,
                    'junior_dealer_cogs' => (float) ($b->junior_dealer_cogs ?: $b->cogs_price),
                    'entry_dealer_cogs' => (float) ($b->entry_dealer_cogs ?: $b->cogs_price),
                    'total_box' => (float) $b->total_box,
                    'pv' => (int) ($b->pv ?? 0),
                    'effective_pv' => $effectivePv,
                    'default_promo_cost' => (float) ($b->default_promo_cost ?? 0),
                    'eligible_bonus_product_id' => $b->eligible_bonus_product_id,
                    'bonus_product_name' => $b->bonusProduct?->name,
                    'is_active' => (bool) $b->is_active,
                    'order_items_count' => (int) ($b->order_items_count ?? 0),
                    'items' => $b->items->map(fn (ProductBundleItem $it) => [
                        'product_id' => (int) $it->product_id,
                        'qty' => (int) $it->qty,
                        'sku' => $it->product?->sku,
                        'name' => $it->product?->name,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();

        $activeBundles = count(array_filter($bundles, fn ($b) => $b['is_active']));
        $activeProducts = count(array_filter($products, fn ($p) => $p['is_active']));
        $merchandiseProducts = array_values(array_filter($products, fn ($p) => $p['type'] === 'merchandise' && $p['is_active']));

        return Inertia::render('Admin/Catalog', [
            'bundles' => $bundles,
            'products' => $products,
            'merchandiseProducts' => $merchandiseProducts,
            'summary' => [
                'total_bundles' => count($bundles),
                'active_bundles' => $activeBundles,
                'inactive_bundles' => count($bundles) - $activeBundles,
                'total_products' => count($products),
                'active_products' => $activeProducts,
            ],
        ]);
    }

    public function storeBundle(Request $request): RedirectResponse
    {
        $actor = $this->ensureOwner($request);
        [$data, $items] = $this->validateBundlePayload($request);

        $bundle = DB::transaction(function () use ($data, $items): ProductBundle {
            $bundle = ProductBundle::create($data);
            $this->syncBundleItems($bundle, $items);

            return $bundle;
        });

        $this->referenceCache->forgetCatalog();

        $this->activityLogger->log(
            'master_data',
            'bundle_created',
            "{$actor->name} menambahkan paket katalog {$bundle->name} ({$bundle->code})",
            [
                'user' => $actor,
                'subject' => $bundle,
                'subject_label' => "{$bundle->code} • {$bundle->name}",
                'after' => array_merge(
                    $bundle->only(['code', 'name', 'selling_price', 'junior_dealer_cogs', 'entry_dealer_cogs', 'total_box', 'pv', 'is_active']),
                    ['items' => $items]
                ),
                'request' => $request,
            ]
        );

        return back()->with('success', "Paket {$bundle->name} berhasil ditambahkan dan langsung tersedia di dropdown Input Order.");
    }

    public function updateBundle(Request $request, ProductBundle $bundle): RedirectResponse
    {
        $actor = $this->ensureOwner($request);
        [$data, $items] = $this->validateBundlePayload($request, $bundle);

        if ($bundle->is_active && ! $data['is_active'] && ProductBundle::where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages([
                'is_active' => 'Minimal harus ada 1 paket produk aktif di katalog sistem.',
            ]);
        }

        $before = $bundle->only(['code', 'name', 'selling_price', 'junior_dealer_cogs', 'entry_dealer_cogs', 'total_box', 'pv', 'is_active']);

        DB::transaction(function () use ($bundle, $data, $items): void {
            $bundle->update($data);
            $this->syncBundleItems($bundle, $items);
        });

        $this->referenceCache->forgetCatalog();

        $this->activityLogger->log(
            'master_data',
            'bundle_updated',
            "{$actor->name} memperbarui paket katalog {$bundle->name} ({$bundle->code})",
            [
                'user' => $actor,
                'subject' => $bundle,
                'subject_label' => "{$bundle->code} • {$bundle->name}",
                'before' => $before,
                'after' => array_merge(
                    $bundle->fresh()->only(['code', 'name', 'selling_price', 'junior_dealer_cogs', 'entry_dealer_cogs', 'total_box', 'pv', 'is_active']),
                    ['items' => $items]
                ),
                'request' => $request,
            ]
        );

        return back()->with('success', "Paket {$bundle->name} berhasil diperbarui.");
    }

    public function toggleBundle(Request $request, ProductBundle $bundle): RedirectResponse
    {
        $actor = $this->ensureOwner($request);

        if ($bundle->is_active && ProductBundle::where('is_active', true)->count() <= 1) {
            return back()->withErrors([
                'catalog' => 'Minimal harus ada 1 paket produk aktif di katalog sistem.',
            ]);
        }

        $before = ['is_active' => (bool) $bundle->is_active];
        $bundle->update(['is_active' => ! $bundle->is_active]);
        $this->referenceCache->forgetCatalog();

        $statusText = $bundle->is_active ? 'diaktifkan' : 'dinonaktifkan';

        $this->activityLogger->log(
            'master_data',
            'bundle_toggled',
            "{$actor->name} mengubah status paket {$bundle->name} menjadi {$statusText}",
            [
                'user' => $actor,
                'subject' => $bundle,
                'subject_label' => "{$bundle->code} • {$bundle->name}",
                'before' => $before,
                'after' => ['is_active' => (bool) $bundle->is_active],
                'request' => $request,
            ]
        );

        return back()->with('success', "Paket {$bundle->name} berhasil {$statusText}.");
    }

    public function destroyBundle(Request $request, ProductBundle $bundle): RedirectResponse
    {
        $actor = $this->ensureOwner($request);

        if ($bundle->orderItems()->exists()) {
            return back()->withErrors([
                'catalog' => "Paket {$bundle->name} sudah digunakan pada data order historis. Nonaktifkan saja agar laporan lama tetap akurat.",
            ]);
        }

        if ($bundle->is_active && ProductBundle::where('is_active', true)->count() <= 1) {
            return back()->withErrors([
                'catalog' => 'Minimal harus ada 1 paket produk aktif di katalog sistem.',
            ]);
        }

        $before = $bundle->only(['code', 'name', 'selling_price', 'junior_dealer_cogs', 'entry_dealer_cogs', 'total_box', 'pv', 'is_active']);
        $label = "{$bundle->name} ({$bundle->code})";

        DB::transaction(function () use ($bundle): void {
            $bundle->items()->delete();
            $bundle->forceDelete();
        });

        $this->referenceCache->forgetCatalog();

        $this->activityLogger->log(
            'master_data',
            'bundle_deleted',
            "{$actor->name} menghapus paket katalog {$label}",
            [
                'user' => $actor,
                'subject_label' => $label,
                'before' => $before,
                'after' => null,
                'request' => $request,
            ]
        );

        return back()->with('success', "Paket {$label} berhasil dihapus.");
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $actor = $this->ensureOwner($request);
        $data = $this->validateProductPayload($request);

        $product = Product::create($data);
        $this->referenceCache->forgetCatalog();

        $this->activityLogger->log(
            'master_data',
            'product_created',
            "{$actor->name} menambahkan produk dasar {$product->name} ({$product->sku})",
            [
                'user' => $actor,
                'subject' => $product,
                'subject_label' => "{$product->sku} • {$product->name}",
                'after' => $product->only(['sku', 'name', 'type', 'box_equivalent', 'pv', 'base_selling_price', 'junior_dealer_cogs', 'entry_dealer_cogs', 'current_stock', 'is_active']),
                'request' => $request,
            ]
        );

        return back()->with('success', "Produk dasar {$product->name} ({$product->sku}) berhasil ditambahkan.");
    }

    public function updateProduct(Request $request, Product $product): RedirectResponse
    {
        $actor = $this->ensureOwner($request);
        $data = $this->validateProductPayload($request, $product);

        $isLosingMain = $product->type === 'main' && $product->is_active && (! $data['is_active'] || $data['type'] !== 'main');
        if ($isLosingMain && Product::where('type', 'main')->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages([
                'is_active' => 'Minimal harus ada 1 produk utama (main) yang aktif di sistem.',
            ]);
        }

        $before = $product->only(['sku', 'name', 'type', 'box_equivalent', 'pv', 'base_selling_price', 'junior_dealer_cogs', 'entry_dealer_cogs', 'current_stock', 'is_active']);
        $product->update($data);
        $this->referenceCache->forgetCatalog();

        $this->activityLogger->log(
            'master_data',
            'product_updated',
            "{$actor->name} memperbarui produk dasar {$product->name} ({$product->sku})",
            [
                'user' => $actor,
                'subject' => $product,
                'subject_label' => "{$product->sku} • {$product->name}",
                'before' => $before,
                'after' => $product->fresh()->only(['sku', 'name', 'type', 'box_equivalent', 'pv', 'base_selling_price', 'junior_dealer_cogs', 'entry_dealer_cogs', 'current_stock', 'is_active']),
                'request' => $request,
            ]
        );

        return back()->with('success', "Produk dasar {$product->name} berhasil diperbarui.");
    }

    public function toggleProduct(Request $request, Product $product): RedirectResponse
    {
        $actor = $this->ensureOwner($request);

        if ($product->type === 'main' && $product->is_active && Product::where('type', 'main')->where('is_active', true)->count() <= 1) {
            return back()->withErrors([
                'catalog' => 'Minimal harus ada 1 produk utama (main) yang aktif di sistem.',
            ]);
        }

        $before = ['is_active' => (bool) $product->is_active];
        $product->update(['is_active' => ! $product->is_active]);
        $this->referenceCache->forgetCatalog();

        $statusText = $product->is_active ? 'diaktifkan' : 'dinonaktifkan';

        $this->activityLogger->log(
            'master_data',
            'product_toggled',
            "{$actor->name} mengubah status produk dasar {$product->name} menjadi {$statusText}",
            [
                'user' => $actor,
                'subject' => $product,
                'subject_label' => "{$product->sku} • {$product->name}",
                'before' => $before,
                'after' => ['is_active' => (bool) $product->is_active],
                'request' => $request,
            ]
        );

        return back()->with('success', "Produk dasar {$product->name} berhasil {$statusText}.");
    }

    public function destroyProduct(Request $request, Product $product): RedirectResponse
    {
        $actor = $this->ensureOwner($request);

        if (
            $product->orderItems()->exists()
            || $product->bundleItems()->exists()
            || $product->bonusShipments()->exists()
            || ProductBundle::where('eligible_bonus_product_id', $product->id)->exists()
        ) {
            return back()->withErrors([
                'catalog' => "Produk {$product->name} masih dipakai pada paket bundling atau data order historis. Nonaktifkan saja agar data lama tetap aman.",
            ]);
        }

        if ($product->type === 'main' && $product->is_active && Product::where('type', 'main')->where('is_active', true)->count() <= 1) {
            return back()->withErrors([
                'catalog' => 'Minimal harus ada 1 produk utama (main) yang aktif di sistem.',
            ]);
        }

        $before = $product->only(['sku', 'name', 'type', 'box_equivalent', 'pv', 'base_selling_price', 'junior_dealer_cogs', 'entry_dealer_cogs', 'current_stock', 'is_active']);
        $label = "{$product->name} ({$product->sku})";
        $product->forceDelete();

        $this->referenceCache->forgetCatalog();

        $this->activityLogger->log(
            'master_data',
            'product_deleted',
            "{$actor->name} menghapus produk dasar {$label}",
            [
                'user' => $actor,
                'subject_label' => $label,
                'before' => $before,
                'after' => null,
                'request' => $request,
            ]
        );

        return back()->with('success', "Produk dasar {$label} berhasil dihapus.");
    }

    protected function ensureOwner(Request $request): User
    {
        $actor = $request->user();
        if (! $actor || ! $actor->isOwner()) {
            abort(403, 'Hanya Super Admin (Owner) yang dapat mengelola Master Katalog Produk & Paket Bundling.');
        }

        return $actor;
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<int, array{product_id: int, qty: int}>}
     */
    protected function validateBundlePayload(Request $request, ?ProductBundle $ignore = null): array
    {
        $normalizedCode = strtoupper(trim((string) $request->input('code', '')));
        $normalizedCode = preg_replace('/[^A-Z0-9_-]+/', '-', $normalizedCode) ?? $normalizedCode;
        $normalizedCode = trim($normalizedCode, '-');
        $request->merge(['code' => $normalizedCode]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'code' => [
                'required',
                'string',
                'min:2',
                'max:50',
                'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                Rule::unique('product_bundles', 'code')->ignore($ignore?->id),
            ],
            'selling_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'junior_dealer_cogs' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'entry_dealer_cogs' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'total_box' => ['required', 'numeric', 'min:0.01', 'max:9999'],
            'pv' => ['required', 'integer', 'min:0', 'max:100000'],
            'default_promo_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'eligible_bonus_product_id' => ['nullable', 'integer', 'exists:products,id'],
            'is_active' => ['sometimes', 'boolean'],
            'items' => ['nullable', 'array'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
        ], [
            'code.regex' => 'Kode paket hanya boleh huruf kapital, angka, tanda hubung (-), atau garis bawah (_).',
            'code.unique' => 'Kode paket tersebut sudah terdaftar di katalog.',
        ]);

        // Aggregate duplicate product_ids cleanly if any
        $aggregatedItems = [];
        foreach ((array) ($validated['items'] ?? []) as $row) {
            $pid = (int) $row['product_id'];
            $qty = max(1, (int) $row['qty']);
            $aggregatedItems[$pid] = ($aggregatedItems[$pid] ?? 0) + $qty;
        }

        $normalizedItems = [];
        foreach ($aggregatedItems as $pid => $qty) {
            $normalizedItems[] = ['product_id' => $pid, 'qty' => $qty];
        }

        $entryCogs = round((float) $validated['entry_dealer_cogs'], 2);
        $juniorCogs = round((float) $validated['junior_dealer_cogs'], 2);

        $bundleData = [
            'code' => (string) $validated['code'],
            'name' => trim((string) $validated['name']),
            'selling_price' => round((float) $validated['selling_price'], 2),
            'cogs_price' => $entryCogs,
            'junior_dealer_cogs' => $juniorCogs,
            'entry_dealer_cogs' => $entryCogs,
            'total_box' => round((float) $validated['total_box'], 2),
            'pv' => (int) $validated['pv'],
            'default_promo_cost' => round((float) ($validated['default_promo_cost'] ?? 0), 2),
            'eligible_bonus_product_id' => ! empty($validated['eligible_bonus_product_id']) ? (int) $validated['eligible_bonus_product_id'] : null,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ];

        return [$bundleData, $normalizedItems];
    }

    /**
     * @param  array<int, array{product_id: int, qty: int}>  $items
     */
    protected function syncBundleItems(ProductBundle $bundle, array $items): void
    {
        $keepProductIds = array_column($items, 'product_id');

        if (empty($keepProductIds)) {
            $bundle->items()->delete();

            return;
        }

        $bundle->items()->whereNotIn('product_id', $keepProductIds)->delete();

        foreach ($items as $item) {
            ProductBundleItem::updateOrCreate(
                [
                    'product_bundle_id' => $bundle->id,
                    'product_id' => $item['product_id'],
                ],
                ['qty' => $item['qty']]
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateProductPayload(Request $request, ?Product $ignore = null): array
    {
        $normalizedSku = strtoupper(trim((string) $request->input('sku', '')));
        $normalizedSku = preg_replace('/[^A-Z0-9_-]+/', '-', $normalizedSku) ?? $normalizedSku;
        $normalizedSku = trim($normalizedSku, '-');
        $request->merge(['sku' => $normalizedSku]);

        $validated = $request->validate([
            'sku' => [
                'required',
                'string',
                'min:2',
                'max:50',
                'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                Rule::unique('products', 'sku')->ignore($ignore?->id),
            ],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'type' => ['required', Rule::in(['main', 'merchandise', 'packaging'])],
            'box_equivalent' => ['required', 'numeric', 'min:0', 'max:9999'],
            'pv' => ['required', 'integer', 'min:0', 'max:100000'],
            'base_selling_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'junior_dealer_cogs' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'entry_dealer_cogs' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'current_stock' => ['required', 'integer', 'min:0', 'max:9999999'],
            'min_stock_alert' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'sku.regex' => 'SKU produk hanya boleh huruf kapital, angka, tanda hubung (-), atau garis bawah (_).',
            'sku.unique' => 'SKU produk tersebut sudah terdaftar.',
        ]);

        $entryCogs = round((float) $validated['entry_dealer_cogs'], 2);

        return [
            'sku' => (string) $validated['sku'],
            'name' => trim((string) $validated['name']),
            'type' => (string) $validated['type'],
            'box_equivalent' => round((float) $validated['box_equivalent'], 2),
            'pv' => (int) $validated['pv'],
            'base_selling_price' => round((float) $validated['base_selling_price'], 2),
            'base_cogs_price' => $entryCogs,
            'junior_dealer_cogs' => round((float) $validated['junior_dealer_cogs'], 2),
            'entry_dealer_cogs' => $entryCogs,
            'current_stock' => (int) $validated['current_stock'],
            'min_stock_alert' => (int) ($validated['min_stock_alert'] ?? 10),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ];
    }
}

