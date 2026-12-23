<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductBundle;
use App\Services\ActivityLogger;
use App\Services\OrderFinancialCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function __construct(
        protected OrderFinancialCalculator $calculator,
        protected ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        if (! $user->canAccessAllTeams() && empty($user->activeTeamIds())) {
            abort(403, 'Akun Anda belum terhubung ke tim aktif untuk mengakses daftar produk.');
        }

        $products = Product::where('sku', 'not like', '%TUMBLER%')
            ->orderBy('id')
            ->get([
                'id', 'sku', 'name', 'type', 'box_equivalent', 'pv',
                'base_selling_price', 'base_cogs_price', 'junior_dealer_cogs',
                'entry_dealer_cogs', 'current_stock', 'is_active',
            ])
            ->map(fn (Product $p): array => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'type' => $p->type,
                'box_equivalent' => (float) $p->getRawOriginal('box_equivalent'),
                'pv' => (int) ($p->getRawOriginal('pv') ?? 0),
                'base_selling_price' => (float) $p->getRawOriginal('base_selling_price'),
                'base_cogs_price' => (float) $p->getRawOriginal('base_cogs_price'),
                'junior_dealer_cogs' => (float) ($p->getRawOriginal('junior_dealer_cogs') ?: $p->getRawOriginal('base_cogs_price')),
                'entry_dealer_cogs' => (float) ($p->getRawOriginal('entry_dealer_cogs') ?: $p->getRawOriginal('base_cogs_price')),
                'current_stock' => (int) $p->getRawOriginal('current_stock'),
                'is_active' => (bool) $p->getRawOriginal('is_active'),
            ])
            ->values();

        $bundles = ProductBundle::where('is_active', true)
            ->with(['items:id,product_bundle_id,product_id,qty', 'items.product:id,pv'])
            ->orderBy('id')
            ->get([
                'id', 'code', 'name', 'selling_price', 'cogs_price',
                'junior_dealer_cogs', 'entry_dealer_cogs', 'total_box', 'pv', 'is_active',
            ])
            ->map(function (ProductBundle $bundle): array {
                $computedComponentPv = 0;
                foreach ($bundle->items as $item) {
                    $computedComponentPv += ((int) ($item->product?->getRawOriginal('pv') ?? 0)) * max(1, (int) $item->qty);
                }

                $rawPv = (int) ($bundle->getRawOriginal('pv') ?? 0);
                $effectivePv = $rawPv > 0 ? $rawPv : $computedComponentPv;
                $cogsRaw = (float) $bundle->getRawOriginal('cogs_price');

                return [
                    'id' => $bundle->id,
                    'code' => $bundle->code,
                    'name' => $bundle->name,
                    'selling_price' => (float) $bundle->getRawOriginal('selling_price'),
                    'cogs_price' => $cogsRaw,
                    'junior_dealer_cogs' => (float) ($bundle->getRawOriginal('junior_dealer_cogs') ?: $cogsRaw),
                    'entry_dealer_cogs' => (float) ($bundle->getRawOriginal('entry_dealer_cogs') ?: $cogsRaw),
                    'total_box' => (float) $bundle->getRawOriginal('total_box'),
                    'pv' => $rawPv,
                    'effective_pv' => $effectivePv,
                    'component_pv_sum' => $computedComponentPv,
                    'is_active' => (bool) $bundle->getRawOriginal('is_active'),
                ];
            })
            ->values();

        $canManagePv = $user->isOwner() || $user->isAccounting() || $user->canManageTeamData($this->resolveScopedTeamId($request));

        return Inertia::render('Products/Index', [
            'products' => $products,
            'bundles' => $bundles,
            'canManagePv' => $canManagePv,
        ]);
    }

    public function updateProductPv(Request $request, Product $product): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isOwner() && ! $user->isAccounting() && ! $user->canManageTeamData($this->resolveScopedTeamId($request))) {
            abort(403, 'Hanya Owner, Akuntansi, Ketua Tim, atau Finance yang dapat mengubah PV produk.');
        }

        $validated = $request->validate([
            'pv' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        $beforePv = (int) $product->pv;
        $product->update(['pv' => (int) $validated['pv']]);
        app(\App\Services\ReferenceDataCache::class)->forgetCatalog();

        $this->activityLogger->log(
            'product',
            'product_pv_updated',
            "Memperbarui PV produk {$product->name} ({$product->sku}): {$beforePv} -> {$product->pv}",
            [
                'subject' => $product,
                'subject_label' => "{$product->sku} • {$product->name}",
                'before' => ['pv' => $beforePv],
                'after' => ['pv' => (int) $product->pv],
                'request' => $request,
            ]
        );

        return back()->with('success', "PV produk {$product->name} berhasil diperbarui menjadi {$product->pv} PV.");
    }

    public function updateBundlePv(Request $request, ProductBundle $bundle): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isOwner() && ! $user->isAccounting() && ! $user->canManageTeamData($this->resolveScopedTeamId($request))) {
            abort(403, 'Hanya Owner, Akuntansi, Ketua Tim, atau Finance yang dapat mengubah PV paket.');
        }

        $validated = $request->validate([
            'pv' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        $beforePv = (int) ($bundle->pv ?? 0);
        $bundle->update(['pv' => (int) $validated['pv']]);
        app(\App\Services\ReferenceDataCache::class)->forgetCatalog();

        $this->activityLogger->log(
            'product',
            'bundle_pv_updated',
            "Memperbarui PV paket {$bundle->name}: {$beforePv} -> {$bundle->pv}",
            [
                'subject' => $bundle,
                'subject_label' => "{$bundle->code} • {$bundle->name}",
                'before' => ['pv' => $beforePv],
                'after' => ['pv' => (int) $bundle->pv],
                'request' => $request,
            ]
        );

        return back()->with('success', "PV paket {$bundle->name} berhasil diperbarui menjadi {$bundle->pv} PV.");
    }
}
