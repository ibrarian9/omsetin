<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductBundle;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!$user->canAccessAllTeams() && empty($user->activeTeamIds())) {
            abort(403, 'Akun Anda belum terhubung ke tim aktif untuk mengakses daftar produk.');
        }

        $products = Product::where('sku', 'not like', '%TUMBLER%')->withCount('stockMovements')->get();
        $bundles = ProductBundle::where('is_active', true)->with('items.product')->orderBy('id')->get();

        return Inertia::render('Products/Index', [
            'products' => $products,
            'bundles' => $bundles,
        ]);
    }
}

