<?php

namespace App\Http\Controllers;

use App\Concerns\TeamScope;
use App\Models\CsSalaryConfig;
use App\Models\Team;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CsSalaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsSalaryController extends Controller
{
    public function __construct(
        protected CsSalaryService $salaryService,
        protected ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $selectedTeamId = $this->resolveScopedTeamId($request, $request->query('team_id'));
        $month = $this->salaryService->normalizeMonth($request->query('month'));

        $restrictToUserId = $this->shouldRestrictToSelf($user, $selectedTeamId) ? (int) $user->id : null;
        $report = $this->salaryService->buildMonthlyReport($selectedTeamId, $month, $restrictToUserId);

        $allActiveTeams = app(\App\Services\ReferenceDataCache::class)->activeTeams();
        $teams = $user->canAccessAllTeams()
            ? $allActiveTeams->map(fn ($t) => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name])->values()
            : $allActiveTeams
                ->whereIn('id', $user->activeTeamIds())
                ->map(fn ($t) => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name])
                ->values();

        return Inertia::render('Finance/CsSalary', [
            'period' => $report['period'],
            'rows' => $report['rows'],
            'summary' => $report['summary'],
            'teamDefaultConfig' => $report['teamDefaultConfig'],
            'teamDefaultConfigs' => $report['teamDefaultConfigs'],
            'systemDefaults' => CsSalaryConfig::systemDefaults(),
            'boxBasisOptions' => collect(CsSalaryConfig::BOX_BASIS_LABELS)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
            'teams' => $teams,
            'canManage' => $this->canManageSalary($user, $selectedTeamId),
            'isSelfOnly' => $restrictToUserId !== null,
            'filters' => [
                'month' => $report['period']['month'],
                'team_id' => $selectedTeamId === -1 ? '' : ($selectedTeamId ?? 'all'),
            ],
        ]);
    }

    public function upsertConfig(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'flat_salary' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'commission_per_box' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'bonus_amount' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'bonus_box_step' => ['required', 'numeric', 'min:0', 'max:100000'],
            'box_basis' => ['required', 'string', Rule::in(array_keys(CsSalaryConfig::BOX_BASIS_LABELS))],
            'allow_negative_box' => ['sometimes', 'boolean'],
            'custom_adjustment' => ['nullable', 'numeric', 'min:-1000000000', 'max:1000000000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $actor = $request->user();
        $teamId = (int) $validated['team_id'];
        $this->assertCanManageTeam($actor, $teamId);

        $targetUserId = isset($validated['user_id']) && $validated['user_id'] !== null
            ? (int) $validated['user_id']
            : null;
        $scopeKey = CsSalaryConfig::scopeKeyFor($targetUserId);

        $existing = CsSalaryConfig::withoutGlobalScope(TeamScope::class)
            ->where('team_id', $teamId)
            ->where('scope_key', $scopeKey)
            ->first();

        $before = $existing?->only([
            'flat_salary', 'commission_per_box', 'bonus_amount',
            'bonus_box_step', 'box_basis', 'allow_negative_box', 'custom_adjustment', 'notes',
        ]);

        $payload = [
            'team_id' => $teamId,
            'user_id' => $targetUserId,
            'scope_key' => $scopeKey,
            'flat_salary' => round((float) $validated['flat_salary'], 2),
            'commission_per_box' => round((float) $validated['commission_per_box'], 2),
            'bonus_amount' => round((float) $validated['bonus_amount'], 2),
            'bonus_box_step' => round((float) $validated['bonus_box_step'], 2),
            'box_basis' => (string) $validated['box_basis'],
            'allow_negative_box' => (bool) ($validated['allow_negative_box'] ?? false),
            'custom_adjustment' => round((float) ($validated['custom_adjustment'] ?? 0), 2),
            'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== ''
                ? trim((string) $validated['notes'])
                : null,
            'updated_by_user_id' => $actor->id,
        ];

        $saved = CsSalaryConfig::withoutGlobalScope(TeamScope::class)->updateOrCreate(
            ['team_id' => $teamId, 'scope_key' => $scopeKey],
            $payload
        );

        $team = Team::find($teamId);
        $targetUser = $targetUserId ? User::find($targetUserId) : null;
        $targetLabel = $targetUser
            ? "Skema Khusus CS {$targetUser->name}"
            : 'Skema Default Tim '.($team?->name ?? '#'.$teamId);

        $this->activityLogger->log(
            'finance',
            'cs_salary_config_updated',
            "{$actor->name} memperbarui {$targetLabel}",
            [
                'user' => $actor,
                'team_id' => $teamId,
                'subject' => $saved,
                'subject_label' => $targetLabel,
                'before' => $before,
                'after' => $saved->only([
                    'flat_salary', 'commission_per_box', 'bonus_amount',
                    'bonus_box_step', 'box_basis', 'allow_negative_box', 'custom_adjustment', 'notes',
                ]),
                'request' => $request,
            ]
        );

        return back()->with('success', "{$targetLabel} berhasil disimpan.");
    }

    public function resetConfig(Request $request, CsSalaryConfig $config): RedirectResponse
    {
        $actor = $request->user();
        $teamId = (int) $config->team_id;
        $this->assertCanManageTeam($actor, $teamId);

        $isOverride = $config->user_id !== null;
        $targetUser = $isOverride ? User::find($config->user_id) : null;
        $team = Team::find($teamId);

        $before = $config->only([
            'flat_salary', 'commission_per_box', 'bonus_amount',
            'bonus_box_step', 'box_basis', 'allow_negative_box', 'custom_adjustment', 'notes',
        ]);

        $label = $isOverride
            ? 'Skema Khusus CS '.($targetUser?->name ?? '#'.$config->user_id)
            : 'Skema Default Tim '.($team?->name ?? '#'.$teamId);

        $config->delete();

        $this->activityLogger->log(
            'finance',
            'cs_salary_config_reset',
            "{$actor->name} mengembalikan {$label} ke standar bawaan",
            [
                'user' => $actor,
                'team_id' => $teamId,
                'subject_label' => $label,
                'before' => $before,
                'after' => null,
                'request' => $request,
            ]
        );

        $msg = $isOverride
            ? "{$label} dikembalikan mengikuti Default Tim."
            : "{$label} dikembalikan ke standar bawaan sistem.";

        return back()->with('success', $msg);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $user = $request->user();
        $selectedTeamId = $this->resolveScopedTeamId($request, $request->query('team_id'));
        $month = $this->salaryService->normalizeMonth($request->query('month'));

        $restrictToUserId = $this->shouldRestrictToSelf($user, $selectedTeamId) ? (int) $user->id : null;
        $report = $this->salaryService->buildMonthlyReport($selectedTeamId, $month, $restrictToUserId);

        $filename = 'gaji-kotor-cs-'.$report['period']['month'].'.csv';

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM for clean Excel display
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Periode',
                'Tim',
                'Nama CS',
                'Kode CS',
                'Skema',
                'Basis Box',
                'Box Terkirim (Bln Ini)',
                'Box Proses (Bln Ini)',
                'Box Aktif (Bln Ini)',
                'Return Bln Lalu ('.$report['period']['prev_month'].')',
                'Box Bersih Dihitung',
                'Gaji Flat (Rp)',
                'Komisi/Box (Rp)',
                'Total Komisi (Rp)',
                'Kelipatan Bonus',
                'Bonus/Kelipatan (Rp)',
                'Step Box Bonus',
                'Total Bonus (Rp)',
                'Penyesuaian (Rp)',
                'Gaji Kotor (Rp)',
                'Catatan',
            ]);

            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    $report['period']['month_label'],
                    $this->safeCsvCell((string) $row['team_name']),
                    $this->safeCsvCell((string) $row['name']),
                    $this->safeCsvCell((string) $row['cs_code']),
                    $row['has_custom_override'] ? 'Skema Khusus' : 'Default Tim',
                    $this->safeCsvCell((string) ($row['config']['box_basis_label'] ?? '')),
                    $row['delivered_box'],
                    $row['in_process_box'],
                    $row['active_box'],
                    $row['prev_return_box'],
                    $row['effective_box'],
                    $row['flat_salary'],
                    $row['commission_per_box'],
                    $row['commission_total'],
                    $row['bonus_step_count'],
                    $row['bonus_amount'],
                    $row['bonus_box_step'],
                    $row['bonus_total'],
                    $row['custom_adjustment'],
                    $row['gross_salary'],
                    $this->safeCsvCell((string) ($row['config']['notes'] ?? '')),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    protected function canManageSalary(User $user, ?int $teamId): bool
    {
        if ($user->canAccessAllTeams()) {
            return true;
        }

        if ($teamId === -1) {
            return false;
        }

        $profile = $user->teamPermissionProfile($teamId);

        return (bool) ($profile['is_manager'] ?? false);
    }

    protected function assertCanManageTeam(User $user, int $teamId): void
    {
        if ($user->canAccessAllTeams()) {
            return;
        }

        if (! in_array($teamId, $user->activeTeamIds(), true)) {
            abort(403, 'Anda tidak memiliki akses untuk mengatur gaji tim lain.');
        }

        $profile = $user->teamPermissionProfile($teamId);
        if (empty($profile['is_manager'])) {
            abort(403, 'Hanya Owner, Akuntansi, Ketua Tim, atau Finance Tim yang dapat mengubah skema gaji CS.');
        }
    }

    protected function shouldRestrictToSelf(User $user, ?int $teamId): bool
    {
        if ($user->canAccessAllTeams()) {
            return false;
        }

        $profile = $user->teamPermissionProfile($teamId === -1 ? null : $teamId);

        return empty($profile['is_manager'])
            && empty($profile['is_advertiser'])
            && empty($profile['is_junior_dealer'])
            && ! empty($profile['is_cs']);
    }

    protected function safeCsvCell(string $value): string
    {
        $trimmed = ltrim($value);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}

