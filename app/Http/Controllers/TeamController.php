<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function switchContext(Request $request): RedirectResponse
    {
        $request->validate([
            'team_id' => 'required',
        ]);

        $user = $request->user();
        $targetTeamId = $request->input('team_id');

        if ($targetTeamId === 'all') {
            if (!$user->canAccessAllTeams()) {
                abort(403, 'Akses terbatas untuk melihat seluruh tim.');
            }
            session(['active_team_id' => 'all']);
        } else {
            $team = Team::findOrFail($targetTeamId);
            if (!$user->canAccessAllTeams() && !$user->teams()->where('teams.id', $team->id)->exists()) {
                abort(403, 'Anda bukan anggota tim ini.');
            }
            session(['active_team_id' => (string) $team->id]);
        }

        return back();
    }

    public function index(Request $request): Response
    {
        $teams = Team::with(['leader', 'activeMembers'])
            ->withCount('orders')
            ->get();

        return Inertia::render('Teams/Index', [
            'teams' => $teams,
        ]);
    }

    public function show(Request $request, Team $team): Response
    {
        $team->load(['leader', 'activeMembers']);
        $authUser = $request->user();
        $canManageMembers = $authUser->isOwner()
            || $authUser->isAccounting()
            || (int) $team->leader_user_id === (int) $authUser->id;

        return Inertia::render('Teams/Show', [
            'team' => $team,
            'canManageMembers' => $canManageMembers,
        ]);
    }

    /**
     * Atur status anggota tim antara Junior Dealer / JD (modal sendiri, bisa cairkan profit)
     * vs Advertiser Biasa (modal tim/kantor, tidak bisa pencairan).
     */
    public function toggleJuniorDealer(Request $request, Team $team, User $user): RedirectResponse
    {
        $authUser = $request->user();
        $canManage = $authUser->isOwner()
            || $authUser->isAccounting()
            || (int) $team->leader_user_id === (int) $authUser->id;

        if (!$canManage) {
            abort(403, 'Hanya Owner, Akuntansi, atau Ketua Tim yang dapat mengubah status JD anggota.');
        }

        $validated = $request->validate([
            'is_junior_dealer' => 'required|boolean',
        ]);

        $membership = TeamUser::where('team_id', $team->id)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->firstOrFail();

        if ($membership->team_role === 'leader' || (int) $team->leader_user_id === (int) $user->id) {
            throw ValidationException::withMessages([
                'is_junior_dealer' => 'Ketua Tim menggunakan Entry Dealer dan tidak dapat diubah menjadi JD pencairan.',
            ]);
        }

        if (!$membership->is_advertiser && $membership->team_role !== 'advertiser') {
            throw ValidationException::withMessages([
                'is_junior_dealer' => 'Status JD hanya berlaku untuk anggota yang berperan sebagai pengiklan (Advertiser).',
            ]);
        }

        $isJd = (bool) $validated['is_junior_dealer'];

        DB::transaction(function () use ($membership, $team, $user, $isJd, $authUser) {
            $membership->update(['is_junior_dealer' => $isJd]);

            if ($isJd) {
                // Order milik anggota ini yang sudah Terkirim otomatis berstatus Bisa Dicairkan
                Order::withoutGlobalScopes()
                    ->where('team_id', $team->id)
                    ->where('advertiser_user_id', $user->id)
                    ->where('shipping_status', 'terkirim')
                    ->where('jd_payout_status', 'belum_sampai')
                    ->update([
                        'jd_payout_status' => 'siap_cair',
                        'jd_eligible_at' => now(),
                        'jd_eligible_by_user_id' => $authUser->id,
                    ]);
            } else {
                // Advertiser non-JD tidak memiliki pencairan dana (kecuali histori lama yang sudah_tf)
                Order::withoutGlobalScopes()
                    ->where('team_id', $team->id)
                    ->where('advertiser_user_id', $user->id)
                    ->where('jd_payout_status', '!=', 'sudah_tf')
                    ->update([
                        'jd_payout_status' => 'belum_sampai',
                        'jd_eligible_at' => null,
                        'jd_eligible_by_user_id' => null,
                    ]);
            }
        });

        $label = $isJd ? 'Junior Dealer / JD (Bisa Cairkan Profit)' : 'Advertiser Biasa (Modal Tim - Tanpa Pencairan)';
        return back()->with('success', "Status {$user->name} berhasil diubah menjadi {$label}.");
    }
}
