<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use App\Services\ActivityLogger;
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

            app(ActivityLogger::class)->log('team', 'team_switched', "{$user->name} mengubah konteks tim ke Semua Tim (Konsolidasi)", [
                'team_id' => null,
                'user' => $user,
                'subject_label' => 'Semua Tim',
                'request' => $request,
            ]);
        } else {
            $team = Team::findOrFail($targetTeamId);
            if (!$user->canAccessAllTeams() && !$user->teams()->where('teams.id', $team->id)->exists()) {
                abort(403, 'Anda bukan anggota tim ini.');
            }
            session(['active_team_id' => (string) $team->id]);

            app(ActivityLogger::class)->log('team', 'team_switched', "{$user->name} berpindah ke konteks tim {$team->name}", [
                'team_id' => $team->id,
                'user' => $user,
                'subject' => $team,
                'subject_label' => "{$team->name} • {$team->code}",
                'request' => $request,
            ]);
        }

        return back();
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $teamsQuery = Team::with(['leader', 'activeMembers'])
            ->withCount('orders')
            ->withSum(['orders as active_box_total' => fn ($q) => $q->where('shipping_status', '!=', 'return')], 'total_box');
        if (!$user->canAccessAllTeams()) {
            $teamsQuery->whereIn('id', $user->activeTeamIds() ?: [-1]);
        }

        return Inertia::render('Teams/Index', [
            'teams' => $teamsQuery->get(),
        ]);
    }

    public function show(Request $request, Team $team): Response
    {
        $authUser = $request->user();
        if (!$authUser->canAccessAllTeams() && !in_array((int) $team->id, $authUser->activeTeamIds(), true)) {
            abort(403, 'Anda tidak memiliki akses melihat detail tim ini.');
        }

        $team->load(['leader', 'activeMembers']);
        $canManageMembers = $authUser->isOwner()
            || $authUser->isAccounting()
            || (int) $team->leader_user_id === (int) $authUser->id
            || $authUser->isTeamLeader((int) $team->id);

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
            abort(403, 'Hanya Owner, Akuntansi, atau Dealer yang dapat mengubah status JD anggota.');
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
                'is_junior_dealer' => 'Dealer menggunakan Entry Dealer dan tidak dapat diubah menjadi JD pencairan.',
            ]);
        }

        if (!$membership->is_advertiser && $membership->team_role !== 'advertiser') {
            throw ValidationException::withMessages([
                'is_junior_dealer' => 'Status JD hanya berlaku untuk anggota yang berperan sebagai pengiklan (Advertiser).',
            ]);
        }

        $isJd = (bool) $validated['is_junior_dealer'];
        $beforeIsJd = (bool) $membership->is_junior_dealer;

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

        $user->flushRequestTeamAccessCache();

        $label = $isJd ? 'Junior Dealer / JD (Bisa Cairkan Profit)' : 'Advertiser Biasa (Tagihan JD - Tanpa Pencairan)';

        app(ActivityLogger::class)->log(
            'team',
            'jd_status_toggled',
            "{$authUser->name} mengubah status {$user->name} menjadi {$label}",
            [
                'team_id' => $team->id,
                'user' => $authUser,
                'subject' => $user,
                'subject_label' => "{$user->name} • {$team->code}",
                'before' => ['is_junior_dealer' => $beforeIsJd],
                'after' => ['is_junior_dealer' => $isJd],
                'request' => $request,
            ]
        );

        return back()->with('success', "Status {$user->name} berhasil diubah menjadi {$label}.");
    }
}
