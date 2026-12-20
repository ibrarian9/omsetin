<?php

namespace App\Http\Controllers;

use App\Concerns\TeamScope;
use App\Models\AiSetting;
use App\Models\CsDailyReport;
use App\Models\Order;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CsWaWorkspaceQueryService;
use App\Services\GoogleContactsService;
use App\Services\MenuAccessService;
use App\Services\NineRouterOrderParserService;
use App\Services\WaUnsavedContactParserService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CsReportController extends Controller
{
    public function index(Request $request, CsWaWorkspaceQueryService $waQuery): Response
    {
        return $this->renderWorkspace($request, $waQuery, false);
    }

    public function waWorkspace(Request $request, CsWaWorkspaceQueryService $waQuery): Response
    {
        return $this->renderWorkspace($request, $waQuery, true);
    }

    protected function renderWorkspace(Request $request, CsWaWorkspaceQueryService $waQuery, bool $waOnly): Response
    {
        $user = $request->user();
        $teamId = $this->resolveScopedTeamId($request);
        $permissions = $user->teamPermissionProfile($teamId);
        $menuAccess = app(MenuAccessService::class);
        $canAccessReports = $menuAccess->canAccessMenu($user, 'cs_activity', $teamId);
        $canAccessWa = $menuAccess->canAccessMenu($user, 'cs_wa_ai', $teamId);

        $waLeadFilters = $waQuery->resolveLeadFilters($request, $user, $teamId);
        $startDate = $waLeadFilters['start_date'];
        $endDate = $waLeadFilters['end_date'];
        $csFilter = $waLeadFilters['cs_id'];

        if ($waOnly) {
            $activeTab = 'whatsapp';
        } elseif (!$canAccessWa) {
            $activeTab = 'reports';
        } else {
            $activeTab = in_array((string) $request->query('tab', 'reports'), ['reports', 'whatsapp'], true)
                ? (string) $request->query('tab', 'reports')
                : 'reports';
        }

        $teams = $user->canAccessAllTeams()
            ? Team::where('is_active', true)->with('activeMembers')->get()
            : Team::whereIn('id', $user->activeTeamIds())->where('is_active', true)->with('activeMembers')->get();

        $csListQuery = User::where('global_role', 'member');
        if ($teamId === -1) {
            $csListQuery->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $csListQuery->whereHas('teams', fn ($q) => $q->where('teams.id', $teamId)->where('team_user.is_active', true)->where(function ($sub) {
                $sub->where('team_user.is_cs', true)->orWhere('team_user.team_role', 'cs');
            }));
        } else {
            $csListQuery->whereHas('teams', fn ($q) => $q->where('team_user.is_active', true)->where(function ($sub) {
                $sub->where('team_user.is_cs', true)->orWhere('team_user.team_role', 'cs');
            }));
        }
        $csList = $csListQuery->orderBy('name')->get(['id', 'name', 'cs_code']);

        $enrichedReports = collect();
        $totalIncomingChats = 0;
        $totalPeriodOrders = 0;
        $overallClosingRate = 0.0;
        $reportsCount = 0;

        // 1. Daily CS Chat Reports within period (hanya dimuat jika user berhak akses menu Report Chat CS)
        if (!$waOnly && $canAccessReports) {
            $reportsQuery = CsDailyReport::withoutGlobalScopes()
                ->with(['cs:id,name,cs_code', 'team:id,code,name', 'inputBy:id,name'])
                ->whereBetween('report_date', [$startDate, $endDate])
                ->orderByDesc('report_date')
                ->orderByDesc('id');

            if ($teamId === -1) {
                $reportsQuery->whereRaw('1 = 0');
            } elseif ($teamId !== null) {
                $reportsQuery->where('team_id', $teamId);
            }

            if ($csFilter !== 'all' && is_numeric($csFilter)) {
                $reportsQuery->where('cs_user_id', (int) $csFilter);
            }

            $reportsCollection = $reportsQuery->get();

            $periodOrdersQuery = Order::withoutGlobalScope(TeamScope::class)
                ->whereBetween('order_date', [$startDate, $endDate]);

            if ($teamId === -1) {
                $periodOrdersQuery->whereRaw('1 = 0');
            } elseif ($teamId !== null) {
                $periodOrdersQuery->where('team_id', $teamId);
            }

            if ($csFilter !== 'all' && is_numeric($csFilter)) {
                $periodOrdersQuery->where('cs_user_id', (int) $csFilter);
            }

            $periodOrders = $periodOrdersQuery->get([
                'id', 'team_id', 'order_date', 'cs_user_id', 'closing_type',
                'shipping_status', 'gross_revenue', 'total_box', 'gross_profit',
            ]);

            $ordersByReportKey = $periodOrders->groupBy(function ($o) {
                $d = Carbon::parse($o->order_date)->toDateString();
                return "{$o->team_id}_{$d}_{$o->cs_user_id}";
            });

            $enrichedReports = $reportsCollection->map(function ($r) use ($ordersByReportKey) {
                $dateStr = $r->report_date instanceof Carbon ? $r->report_date->toDateString() : (string) $r->report_date;
                $key = "{$r->team_id}_{$dateStr}_{$r->cs_user_id}";
                $dayOrders = $ordersByReportKey->get($key, collect());
                $validOrders = $dayOrders->where('shipping_status', '!=', 'return');
                $ordersCount = $dayOrders->count();
                $incoming = (int) $r->incoming_chats;

                return [
                    'id' => $r->id,
                    'team_id' => $r->team_id,
                    'team_name' => $r->team?->name,
                    'report_date' => $dateStr,
                    'cs_user_id' => $r->cs_user_id,
                    'cs_name' => $r->cs?->name ?? 'CS',
                    'cs_code' => $r->cs?->cs_code,
                    'incoming_chats' => $incoming,
                    'followup_chats' => (int) $r->followup_chats,
                    'notes' => $r->notes,
                    'input_by_name' => $r->inputBy?->name,
                    'orders_count' => $ordersCount,
                    'closing_O' => $dayOrders->where('closing_type', 'O')->count(),
                    'closing_F' => $dayOrders->whereIn('closing_type', ['F', 'F_DB'])->count(),
                    'closing_R' => $dayOrders->whereIn('closing_type', ['R', 'R_DB'])->count(),
                    'total_box' => round((float) $validOrders->sum('total_box'), 2),
                    'delivered_box' => round((float) $dayOrders->where('shipping_status', 'terkirim')->sum('total_box'), 2),
                    'in_process_box' => round((float) $dayOrders->whereNotIn('shipping_status', ['terkirim', 'return'])->sum('total_box'), 2),
                    'return_box' => round((float) $dayOrders->where('shipping_status', 'return')->sum('total_box'), 2),
                    'gross_revenue' => round((float) $validOrders->sum('gross_revenue'), 2),
                    'closing_rate' => $incoming > 0 ? round(($ordersCount / $incoming) * 100, 1) : 0.0,
                ];
            })->values();

            $totalIncomingChats = (int) $reportsCollection->sum('incoming_chats');
            $totalPeriodOrders = $periodOrders->count();
            $overallClosingRate = $totalIncomingChats > 0 ? round(($totalPeriodOrders / $totalIncomingChats) * 100, 1) : 0.0;
            $reportsCount = $reportsCollection->count();
        }

        return Inertia::render('Cs/Activity', [
            'reports' => $enrichedReports,
            'summary' => [
                'totalIncomingChats' => $totalIncomingChats,
                'totalPeriodOrders' => $totalPeriodOrders,
                'overallClosingRate' => $overallClosingRate,
                'reportsCount' => $reportsCount,
            ],
            'teams' => $teams,
            'csList' => $csList,
            'activeTeamId' => $teamId === -1 ? 'none' : ($teamId ? (string) $teamId : 'all'),
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'cs_id' => $csFilter,
            ],
            'permissions' => $permissions,
            'waSessions' => fn () => $canAccessWa ? $waQuery->getSessionsForCsIds($csList->pluck('id')->all()) : [],
            'waGoogleContacts' => fn () => $canAccessWa
                ? (function () use ($waQuery, $csList, $teams, $user) {
                    $allScopedCsIds = $csList->pluck('id')
                        ->merge($teams->flatMap(fn ($t) => $t->activeMembers->pluck('id')))
                        ->push($user->id)
                        ->map(fn ($id) => (int) $id)
                        ->unique()
                        ->values()
                        ->all();

                    $redirectCfg = trim((string) config('services.google.redirect', '/auth/google/callback'));
                    $redirectUri = str_starts_with($redirectCfg, 'http://') || str_starts_with($redirectCfg, 'https://')
                        ? $redirectCfg
                        : url($redirectCfg !== '' ? $redirectCfg : '/auth/google/callback');

                    return [
                        'configured' => app(GoogleContactsService::class)->isConfigured(),
                        'redirect_uri' => $redirectUri,
                        'name_presets' => WaUnsavedContactParserService::NAME_TEMPLATE_PRESETS,
                        'accounts' => $waQuery->getGoogleContactAccountsForCsIds($allScopedCsIds),
                        'preferences' => $waQuery->getGoogleContactPreferencesForCsIds($allScopedCsIds),
                        'recentItems' => $waQuery->getRecentGoogleContactSyncItems($allScopedCsIds, 60),
                    ];
                })()
                : [
                    'configured' => false,
                    'redirect_uri' => url('/auth/google/callback'),
                    'name_presets' => WaUnsavedContactParserService::NAME_TEMPLATE_PRESETS,
                    'accounts' => [],
                    'preferences' => [],
                    'recentItems' => [],
                ],
            'waCsPhones' => fn () => $canAccessWa ? $waQuery->getAvailableCsPhones($user, $teamId, $csFilter) : [],
            'waSummary' => fn () => $canAccessWa
                ? $waQuery->buildWaSummaryFromFilters($user, $teamId, $waLeadFilters)
                : ['totalLeads' => 0, 'withIdCount' => 0, 'withoutIdCount' => 0, 'uniqueIdCount' => 0],
            'waFilters' => [
                'tab' => $activeTab,
                'id_status' => $waLeadFilters['id_status'],
                'search' => $waLeadFilters['search'],
                'cs_phone' => $waLeadFilters['cs_phone'],
                'source' => $waLeadFilters['source'],
                'date_from' => $waLeadFilters['date_from'],
                'date_to' => $waLeadFilters['date_to'],
                'sort_by' => $waLeadFilters['sort_by'],
                'sort_dir' => $waLeadFilters['sort_dir'],
                'per_page' => $waLeadFilters['per_page'],
                'today_date' => $waLeadFilters['today_date'],
            ],
            'waExports' => Inertia::defer(
                fn () => $canAccessWa
                    ? $waQuery->getRecentExports(
                        $user,
                        $teamId,
                        $csFilter,
                        $waLeadFilters['effective_start_date'],
                        $waLeadFilters['effective_end_date'],
                        12,
                        $waLeadFilters['cs_phone']
                    )
                    : [],
                'wa'
            ),
            'waLeads' => Inertia::defer(
                fn () => $canAccessWa
                    ? $waQuery->buildLeadsQueryFromFilters($user, $teamId, $waLeadFilters)
                        ->with(['cs:id,name,cs_code', 'team:id,code,name'])
                        ->paginate($waLeadFilters['per_page'], ['*'], 'wa_page')
                        ->withQueryString()
                    : null,
                'wa'
            ),
            'waIgnoredLeads' => Inertia::defer(
                fn () => $canAccessWa
                    ? $waQuery->getIgnoredChatsFromFilters($user, $teamId, $waLeadFilters)
                    : [],
                'wa'
            ),
            'aiConfig' => fn () => (function () {
                $cfg = AiSetting::resolvedConfig();

                return [
                    'provider' => $cfg['provider'],
                    'default_model' => $cfg['default_model'],
                    'has_api_key' => $cfg['has_api_key'],
                    'curated_models' => NineRouterOrderParserService::CURATED_ANTIGRAVITY_MODELS,
                ];
            })(),
        ]);
    }

    public function storeReport(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'team_id' => 'required|exists:teams,id',
            'report_date' => 'required|date',
            'cs_user_id' => 'required|exists:users,id',
            'incoming_chats' => 'required|integer|min:0|max:100000',
            'followup_chats' => 'nullable|integer|min:0|max:100000',
            'notes' => 'nullable|string|max:1000',
        ]);

        $user = $request->user();
        $team = Team::with('activeMembers')->findOrFail((int) $validated['team_id']);
        $teamId = (int) $team->id;
        $csUserId = (int) $validated['cs_user_id'];

        $isManager = $user->canManageTeamData($teamId);
        if (!$isManager) {
            $profile = $user->teamPermissionProfile($teamId);
            if (!$profile['has_active_team'] || !$profile['can_input_cs_report']) {
                abort(403, 'Akun Anda tidak memiliki akses menginput Report Chat Harian CS pada tim ini.');
            }
            if ($csUserId !== (int) $user->id) {
                abort(403, 'Sesuai batasan peran Anda, Anda hanya dapat mengisi Report Chat Harian untuk akun CS Anda sendiri.');
            }
        } else {
            $belongsToTeam = TeamUser::where('team_id', $teamId)
                ->where('user_id', $csUserId)
                ->where('is_active', true)
                ->exists();
            if (!$belongsToTeam && (int) $team->leader_user_id !== $csUserId) {
                abort(403, 'CS yang dipilih harus merupakan anggota aktif dalam tim ini.');
            }
        }

        $dateStr = Carbon::parse($validated['report_date'])->toDateString();
        $incomingChats = (int) $validated['incoming_chats'];
        $followupChats = (int) ($validated['followup_chats'] ?? 0);
        $notes = isset($validated['notes']) && trim($validated['notes']) !== '' ? trim($validated['notes']) : null;

        $existing = null;
        $beforeSnapshot = null;

        $report = DB::transaction(function () use ($teamId, $dateStr, $csUserId, $incomingChats, $followupChats, $notes, $user, &$existing, &$beforeSnapshot) {
            Team::whereKey($teamId)->lockForUpdate()->first();

            $existing = CsDailyReport::withoutGlobalScopes()
                ->where('team_id', $teamId)
                ->where('report_date', $dateStr)
                ->where('cs_user_id', $csUserId)
                ->lockForUpdate()
                ->first();

            $beforeSnapshot = $existing ? [
                'incoming_chats' => (int) $existing->incoming_chats,
                'followup_chats' => (int) $existing->followup_chats,
                'notes' => $existing->notes,
            ] : null;

            return CsDailyReport::withoutGlobalScopes()->updateOrCreate(
                [
                    'team_id' => $teamId,
                    'report_date' => $dateStr,
                    'cs_user_id' => $csUserId,
                ],
                [
                    'incoming_chats' => $incomingChats,
                    'followup_chats' => $followupChats,
                    'notes' => $notes,
                    'input_by_user_id' => $existing?->input_by_user_id ?? $user->id,
                    'updated_by_user_id' => $user->id,
                ]
            );
        });

        $csUser = User::find($csUserId);
        app(ActivityLogger::class)->log(
            'cs_report',
            $existing ? 'cs_report_updated' : 'cs_report_created',
            ($existing ? 'Memperbarui' : 'Menginput') . " report chat harian CS {$csUser?->name} tanggal {$dateStr} ({$incomingChats} chat masuk)",
            [
                'team_id' => $teamId,
                'subject' => $report,
                'subject_label' => "{$csUser?->name} • {$dateStr}",
                'before' => $beforeSnapshot,
                'after' => [
                    'report_date' => $dateStr,
                    'cs' => $csUser?->name,
                    'incoming_chats' => $incomingChats,
                    'followup_chats' => $followupChats,
                    'notes' => $notes,
                ],
                'request' => $request,
            ]
        );

        return back()->with('success', "Report chat harian CS ({$dateStr}) berhasil disimpan.");
    }

    public function destroyReport(Request $request, CsDailyReport $report): RedirectResponse
    {
        if (!$request->user()->canManageTeamData((int) $report->team_id)) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat menghapus report chat CS.');
        }

        $report->loadMissing('cs:id,name');
        $teamId = (int) $report->team_id;
        $dateStr = $report->report_date instanceof Carbon ? $report->report_date->toDateString() : (string) $report->report_date;
        $csName = $report->cs?->name ?? 'CS';

        $before = [
            'report_date' => $dateStr,
            'cs' => $csName,
            'incoming_chats' => (int) $report->incoming_chats,
            'followup_chats' => (int) $report->followup_chats,
            'notes' => $report->notes,
        ];

        $reportId = $report->id;
        $report->delete();

        app(ActivityLogger::class)->log(
            'cs_report',
            'cs_report_deleted',
            "Menghapus report chat harian CS {$csName} tanggal {$dateStr}",
            [
                'team_id' => $teamId,
                'subject_type' => CsDailyReport::class,
                'subject_id' => $reportId,
                'subject_label' => "{$csName} • {$dateStr}",
                'before' => $before,
                'request' => $request,
            ]
        );

        return back()->with('success', 'Report chat harian CS berhasil dihapus.');
    }
}

