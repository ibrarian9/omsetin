<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $activeTeamId = session('active_team_id');

        if (!$user->canAccessAllTeams()) {
            $memberTeamIds = $user->teams()
                ->where('team_user.is_active', true)
                ->pluck('teams.id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $requestedTeam = $request->query('team_id');
            if ($requestedTeam && $requestedTeam !== 'all') {
                if (!in_array((int) $requestedTeam, $memberTeamIds, true)) {
                    abort(403, 'Anda tidak memiliki akses ke log aktivitas tim ini.');
                }
                $selectedTeamId = (int) $requestedTeam;
            } elseif ($activeTeamId && $activeTeamId !== 'all' && in_array((int) $activeTeamId, $memberTeamIds, true)) {
                $selectedTeamId = (int) $activeTeamId;
            } else {
                $selectedTeamId = $memberTeamIds[0] ?? null;
            }

            $baseQuery = ActivityLog::query()->with('team:id,name,code');
            if ($selectedTeamId) {
                $baseQuery->where('team_id', $selectedTeamId);
            } else {
                $baseQuery->where('user_id', $user->id);
            }
        } else {
            if (!$activeTeamId) {
                $azizTeam = Team::where('code', 'TIM-AZIZ')->first();
                $activeTeamId = $azizTeam ? (string) $azizTeam->id : 'all';
            }

            $requestedTeam = $request->query('team_id', $activeTeamId);
            $selectedTeamId = ($requestedTeam === 'all' || !$requestedTeam) ? null : (int) $requestedTeam;

            $baseQuery = ActivityLog::query()->with('team:id,name,code');
            if ($selectedTeamId) {
                $baseQuery->where('team_id', $selectedTeamId);
            }
        }

        $category = (string) $request->query('category', '');
        $actorUserId = $request->query('user_id') ? (int) $request->query('user_id') : null;
        $search = trim((string) $request->query('search', ''));
        $startDate = (string) $request->query('start_date', '');
        $endDate = (string) $request->query('end_date', '');

        if ($category !== '') {
            $baseQuery->where('category', $category);
        }

        if ($actorUserId) {
            $baseQuery->where('user_id', $actorUserId);
        }

        if ($search !== '') {
            $baseQuery->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('subject_label', 'like', "%{$search}%")
                    ->orWhere('actor_name', 'like', "%{$search}%")
                    ->orWhere('actor_email', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%");
            });
        }

        if ($startDate !== '' && $endDate !== '') {
            $startTs = Carbon::parse($startDate)->startOfDay();
            $endTs = Carbon::parse($endDate)->endOfDay();
            $baseQuery->whereBetween('created_at', [$startTs, $endTs]);
        }

        $agg = (clone $baseQuery)->selectRaw("
            COUNT(*) as total_logs,
            SUM(CASE WHEN category = 'auth' THEN 1 ELSE 0 END) as auth_count,
            SUM(CASE WHEN category = 'order' THEN 1 ELSE 0 END) as order_count,
            SUM(CASE WHEN category IN ('finance', 'ads') THEN 1 ELSE 0 END) as finance_ads_count
        ")->first();

        $totalLogs = (int) ($agg?->total_logs ?? 0);
        $authCount = (int) ($agg?->auth_count ?? 0);
        $orderCount = (int) ($agg?->order_count ?? 0);
        $financeAdsCount = (int) ($agg?->finance_ads_count ?? 0);

        $perPage = $this->resolvePerPage($request);
        $logs = $baseQuery
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $actorsQuery = ActivityLog::query()
            ->whereNotNull('user_id')
            ->select('user_id', 'actor_name', 'actor_email', 'actor_role')
            ->distinct();
        if ($selectedTeamId) {
            $actorsQuery->where('team_id', $selectedTeamId);
        } elseif (!$user->canAccessAllTeams()) {
            $actorsQuery->where('user_id', $user->id);
        }
        $actors = $actorsQuery->orderBy('actor_name')->get();

        return Inertia::render('ActivityLogs/Index', [
            'logs' => $logs,
            'stats' => [
                'totalLogs' => $totalLogs,
                'authCount' => $authCount,
                'orderCount' => $orderCount,
                'financeAdsCount' => $financeAdsCount,
            ],
            'actors' => $actors,
            'filters' => [
                'team_id' => $selectedTeamId,
                'category' => $category,
                'user_id' => $actorUserId ?: '',
                'search' => $search,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'per_page' => $perPage,
            ],
        ]);
    }
}

