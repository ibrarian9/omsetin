<?php

namespace App\Http\Controllers;

use App\Models\ProductBundle;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GuideController extends Controller
{
    /**
     * Render interactive Tutorial & FAQ page for beginners.
     */
    public function index(Request $request): Response
    {
        $columns = ['code', 'name', 'selling_price', 'entry_dealer_cogs', 'junior_dealer_cogs'];
        $sampleBundle = ProductBundle::where('is_active', true)
            ->where('code', '1-BOX-DVN')
            ->first($columns)
            ?? ProductBundle::where('is_active', true)
                ->orderBy('id')
                ->first($columns);

        $user = $request->user();
        $teamId = $user ? $this->resolveScopedTeamId($request) : null;

        return Inertia::render('Guide/TutorialFaq', [
            'userRole' => $user?->global_role ?? 'member',
            'permissions' => $user?->teamPermissionProfile($teamId),
            'bundlesCount' => ProductBundle::where('is_active', true)->count(),
            'sampleBundle' => $sampleBundle,
        ]);
    }
}

