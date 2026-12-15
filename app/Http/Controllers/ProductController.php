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

        $products = Product::where('sku', 'not like', '%TUMBLER%')->withCount('stockMovements')->orderBy('id')->get();
        $bundles = ProductBundle::where('is_active', true)
            ->with('items.product')
            ->orderBy('id')
            ->get()
            ->map(function (ProductBundle $bundle) {
                $computedComponentPv = 0;
                foreach ($bundle->items as $item) {
                    $computedComponentPv += ((int) ($item->product?->pv ?? 0)) * max(1, (int) $item->qty);
                }

                $bundle->setAttribute('effective_pv', $this->calculator->resolveBundlePv($bundle));
                $bundle->setAttribute('component_pv_sum', $computedComponentPv);

                return $bundle;
            });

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
