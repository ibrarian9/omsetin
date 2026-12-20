<?php

namespace App\Services;

use App\Concerns\TeamScope;
use App\Models\CsSalaryConfig;
use App\Models\Order;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use Carbon\Carbon;

class CsSalaryService
{
    private const MONTHS_ID = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public function normalizeMonth(?string $rawMonth): string
    {
        $clean = trim((string) $rawMonth);
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $clean) === 1) {
            return $clean;
        }

        return Carbon::now('Asia/Jakarta')->format('Y-m');
    }

    /**
     * @return array{
     *   month: string,
     *   month_label: string,
     *   start_date: string,
     *   end_date: string,
     *   prev_month: string,
     *   prev_month_label: string,
     *   prev_start_date: string,
     *   prev_end_date: string
     * }
     */
    public function resolvePeriod(string $month): array
    {
        $normalized = $this->normalizeMonth($month);
        $current = Carbon::createFromFormat('Y-m', $normalized, 'Asia/Jakarta')->startOfMonth();
        $previous = $current->copy()->subMonthNoOverflow()->startOfMonth();

        return [
            'month' => $normalized,
            'month_label' => $this->formatMonthLabel($current),
            'start_date' => $current->toDateString(),
            'end_date' => $current->copy()->endOfMonth()->toDateString(),
            'prev_month' => $previous->format('Y-m'),
            'prev_month_label' => $this->formatMonthLabel($previous),
            'prev_start_date' => $previous->toDateString(),
            'prev_end_date' => $previous->copy()->endOfMonth()->toDateString(),
        ];
    }

    /**
     * Build complete monthly CS gross salary report for the scoped team (or all teams when $teamId === null).
     *
     * @return array{
     *   period: array<string, string>,
     *   rows: array<int, array<string, mixed>>,
     *   summary: array<string, mixed>,
     *   teamDefaultConfig: array<string, mixed>|null,
     *   teamDefaultConfigs: array<int, array<string, mixed>>
     * }
     */
    public function buildMonthlyReport(?int $teamId, string $month, ?int $restrictToUserId = null): array
    {
        $period = $this->resolvePeriod($month);

        if ($teamId === -1) {
            return [
                'period' => $period,
                'rows' => [],
                'summary' => $this->emptySummary(),
                'teamDefaultConfig' => null,
                'teamDefaultConfigs' => [],
            ];
        }

        $teamsQuery = Team::query()->where('is_active', true)->orderBy('id');
        if ($teamId !== null) {
            $teamsQuery->where('id', $teamId);
        }
        $teams = $teamsQuery->get(['id', 'code', 'name'])->keyBy('id');
        $teamIds = $teams->keys()->map(fn ($id) => (int) $id)->all();

        if (empty($teamIds)) {
            return [
                'period' => $period,
                'rows' => [],
                'summary' => $this->emptySummary(),
                'teamDefaultConfig' => null,
                'teamDefaultConfigs' => [],
            ];
        }

        // 1. Current month order boxes grouped by (team_id, cs_user_id)
        $currentOrders = Order::withoutGlobalScope(TeamScope::class)
            ->whereIn('team_id', $teamIds)
            ->whereNotNull('cs_user_id')
            ->whereBetween('order_date', [$period['start_date'], $period['end_date']])
            ->when($restrictToUserId !== null, fn ($q) => $q->where('cs_user_id', $restrictToUserId))
            ->groupBy('team_id', 'cs_user_id')
            ->selectRaw("
                team_id,
                cs_user_id,
                COUNT(*) as total_orders,
                SUM(CASE WHEN shipping_status != 'return' THEN 1 ELSE 0 END) as active_orders,
                SUM(CASE WHEN shipping_status = 'terkirim' THEN 1 ELSE 0 END) as delivered_orders,
                SUM(CASE WHEN shipping_status NOT IN ('terkirim', 'return') THEN 1 ELSE 0 END) as in_process_orders,
                SUM(CASE WHEN shipping_status = 'return' THEN 1 ELSE 0 END) as current_return_orders,
                COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN total_box ELSE 0 END), 0) as active_box,
                COALESCE(SUM(CASE WHEN shipping_status = 'terkirim' THEN total_box ELSE 0 END), 0) as delivered_box,
                COALESCE(SUM(CASE WHEN shipping_status NOT IN ('terkirim', 'return') THEN total_box ELSE 0 END), 0) as in_process_box,
                COALESCE(SUM(CASE WHEN shipping_status = 'return' THEN total_box ELSE 0 END), 0) as current_return_box,
                COALESCE(SUM(total_box), 0) as all_current_box,
                COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN gross_revenue ELSE 0 END), 0) as gross_revenue
            ")
            ->get()
            ->keyBy(fn ($row) => ((int) $row->team_id).':'.((int) $row->cs_user_id));

        // 2. Previous month return boxes grouped by (team_id, cs_user_id)
        $prevReturns = Order::withoutGlobalScope(TeamScope::class)
            ->whereIn('team_id', $teamIds)
            ->whereNotNull('cs_user_id')
            ->where('shipping_status', 'return')
            ->whereBetween('order_date', [$period['prev_start_date'], $period['prev_end_date']])
            ->when($restrictToUserId !== null, fn ($q) => $q->where('cs_user_id', $restrictToUserId))
            ->groupBy('team_id', 'cs_user_id')
            ->selectRaw('
                team_id,
                cs_user_id,
                COUNT(*) as prev_return_orders,
                COALESCE(SUM(total_box), 0) as prev_return_box
            ')
            ->get()
            ->keyBy(fn ($row) => ((int) $row->team_id).':'.((int) $row->cs_user_id));

        // 3. Active CS team memberships
        $teamMembers = TeamUser::query()
            ->with('user:id,name,email,cs_code')
            ->whereIn('team_id', $teamIds)
            ->where('is_active', true)
            ->when($restrictToUserId !== null, fn ($q) => $q->where('user_id', $restrictToUserId))
            ->get(['id', 'team_id', 'user_id', 'team_role', 'is_cs', 'is_advertiser', 'handling_mode']);

        $memberLookup = $teamMembers->keyBy(fn ($m) => ((int) $m->team_id).':'.((int) $m->user_id));

        // Collect all (team_id:user_id) pairs that should appear on payroll:
        // - Active members marked is_cs = true
        // - Plus any user who has orders this month or return orders last month as cs_user_id
        $pairKeys = collect();
        foreach ($teamMembers as $member) {
            if ($member->is_cs || $member->team_role === 'cs') {
                $pairKeys->push(((int) $member->team_id).':'.((int) $member->user_id));
            }
        }
        $pairKeys = $pairKeys
            ->merge($currentOrders->keys())
            ->merge($prevReturns->keys())
            ->unique()
            ->values();

        // Hydrate any missing users (e.g., CS who had orders in that month but left team)
        $allUserIds = $pairKeys
            ->map(fn ($key) => (int) explode(':', (string) $key)[1])
            ->unique()
            ->all();
        $usersById = User::whereIn('id', $allUserIds ?: [-1])
            ->get(['id', 'name', 'email', 'cs_code'])
            ->keyBy('id');

        // 4. Load all saved salary configs (team defaults + per-CS overrides) for scoped teams
        $savedConfigs = CsSalaryConfig::withoutGlobalScope(TeamScope::class)
            ->with('updatedBy:id,name')
            ->whereIn('team_id', $teamIds)
            ->get();

        $teamDefaultModels = $savedConfigs
            ->whereNull('user_id')
            ->keyBy('team_id');

        $overrideModels = $savedConfigs
            ->whereNotNull('user_id')
            ->keyBy(fn ($cfg) => ((int) $cfg->team_id).':'.((int) $cfg->user_id));

        $teamDefaultConfigs = [];
        foreach ($teams as $tId => $team) {
            $teamDefaultConfigs[(int) $tId] = $this->formatConfig(
                $teamDefaultModels->get($tId),
                (int) $tId,
                null,
                $team->name
            );
        }

        $rows = [];
        foreach ($pairKeys as $pairKey) {
            [$rowTeamIdStr, $rowUserIdStr] = explode(':', (string) $pairKey);
            $rowTeamId = (int) $rowTeamIdStr;
            $rowUserId = (int) $rowUserIdStr;

            $team = $teams->get($rowTeamId);
            $user = $memberLookup->get($pairKey)?->user ?? $usersById->get($rowUserId);
            if (! $team || ! $user) {
                continue;
            }

            $meta = $memberLookup->get($pairKey);
            $cur = $currentOrders->get($pairKey);
            $prev = $prevReturns->get($pairKey);

            $overrideModel = $overrideModels->get($pairKey);
            $teamDefaultModel = $teamDefaultModels->get($rowTeamId);

            $effectiveCfg = $this->resolveEffectiveConfig($overrideModel, $teamDefaultModel, $rowTeamId, $rowUserId);

            $deliveredBox = round((float) ($cur?->delivered_box ?? 0), 2);
            $inProcessBox = round((float) ($cur?->in_process_box ?? 0), 2);
            $activeBox = round((float) ($cur?->active_box ?? 0), 2);
            $currentReturnBox = round((float) ($cur?->current_return_box ?? 0), 2);
            $allCurrentBox = round((float) ($cur?->all_current_box ?? 0), 2);
            $prevReturnBox = round((float) ($prev?->prev_return_box ?? 0), 2);

            $calc = $this->calculateSalary(
                $activeBox,
                $deliveredBox,
                $allCurrentBox,
                $prevReturnBox,
                $effectiveCfg
            );

            $rows[] = [
                'row_key' => $pairKey,
                'team_id' => $rowTeamId,
                'team_code' => $team->code,
                'team_name' => $team->name,
                'user_id' => $rowUserId,
                'name' => $user->name,
                'email' => $user->email,
                'cs_code' => $user->cs_code ?: $user->name,
                'team_role' => $meta?->team_role ?? 'cs',
                'is_advertiser' => (bool) ($meta?->is_advertiser ?? false),
                'is_cs' => (bool) ($meta?->is_cs ?? true),
                'handling_mode' => $meta?->handling_mode ?? 'shared_cs',
                'active_orders' => (int) ($cur?->active_orders ?? 0),
                'delivered_orders' => (int) ($cur?->delivered_orders ?? 0),
                'in_process_orders' => (int) ($cur?->in_process_orders ?? 0),
                'current_return_orders' => (int) ($cur?->current_return_orders ?? 0),
                'prev_return_orders' => (int) ($prev?->prev_return_orders ?? 0),
                'delivered_box' => $deliveredBox,
                'in_process_box' => $inProcessBox,
                'active_box' => $activeBox,
                'current_return_box' => $currentReturnBox,
                'all_current_box' => $allCurrentBox,
                'prev_return_box' => $prevReturnBox,
                'gross_revenue' => round((float) ($cur?->gross_revenue ?? 0), 2),
                'has_custom_override' => $overrideModel !== null,
                'override_config_id' => $overrideModel?->id,
                'config' => $effectiveCfg,
                ...$calc,
            ];
        }

        usort($rows, fn ($a, $b) => ($b['gross_salary'] <=> $a['gross_salary'])
            ?: ($b['effective_box'] <=> $a['effective_box'])
            ?: strcmp($a['name'], $b['name']));

        $summary = $this->summarizeRows($rows);

        return [
            'period' => $period,
            'rows' => $rows,
            'summary' => $summary,
            'teamDefaultConfig' => $teamId !== null ? ($teamDefaultConfigs[$teamId] ?? null) : null,
            'teamDefaultConfigs' => array_values($teamDefaultConfigs),
        ];
    }

    /**
     * Pure calculation method (deterministic, easily unit-tested & matched by frontend preview).
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function calculateSalary(
        float $activeBox,
        float $deliveredBox,
        float $allCurrentBox,
        float $prevReturnBox,
        array $config
    ): array {
        $boxBasis = (string) ($config['box_basis'] ?? CsSalaryConfig::DEFAULT_BOX_BASIS);
        $allowNegativeBox = (bool) ($config['allow_negative_box'] ?? false);

        $rawNetBox = match ($boxBasis) {
            'active_only' => $activeBox,
            'delivered_minus_prev_return' => $deliveredBox - $prevReturnBox,
            'delivered_only' => $deliveredBox,
            'all_current' => $allCurrentBox,
            default => $activeBox - $prevReturnBox,
        };

        $deductedPrevReturnBox = in_array($boxBasis, ['active_minus_prev_return', 'delivered_minus_prev_return'], true)
            ? round($prevReturnBox, 2)
            : 0.0;

        $effectiveBox = $allowNegativeBox
            ? round($rawNetBox, 2)
            : round(max(0.0, $rawNetBox), 2);

        $flatSalary = round((float) ($config['flat_salary'] ?? CsSalaryConfig::DEFAULT_FLAT_SALARY), 2);
        $commissionPerBox = round((float) ($config['commission_per_box'] ?? CsSalaryConfig::DEFAULT_COMMISSION_PER_BOX), 2);
        $bonusAmount = round((float) ($config['bonus_amount'] ?? CsSalaryConfig::DEFAULT_BONUS_AMOUNT), 2);
        $bonusBoxStep = round((float) ($config['bonus_box_step'] ?? CsSalaryConfig::DEFAULT_BONUS_BOX_STEP), 2);
        $customAdjustment = round((float) ($config['custom_adjustment'] ?? 0.0), 2);

        $commissionTotal = round($effectiveBox * $commissionPerBox, 2);

        $positiveBoxForBonus = max(0.0, $effectiveBox);
        $bonusStepCount = ($bonusBoxStep > 0 && $bonusAmount > 0 && $positiveBoxForBonus > 0)
            ? (int) floor(($positiveBoxForBonus + 1e-9) / $bonusBoxStep)
            : 0;
        $bonusTotal = round($bonusStepCount * $bonusAmount, 2);

        $nextBonusBoxTarget = ($bonusBoxStep > 0 && $bonusAmount > 0)
            ? round(($bonusStepCount + 1) * $bonusBoxStep, 2)
            : null;
        $boxesToNextBonus = $nextBonusBoxTarget !== null
            ? round(max(0.0, $nextBonusBoxTarget - $positiveBoxForBonus), 2)
            : null;

        $grossSalary = round($flatSalary + $commissionTotal + $bonusTotal + $customAdjustment, 2);

        return [
            'raw_net_box' => round($rawNetBox, 2),
            'deducted_prev_return_box' => $deductedPrevReturnBox,
            'effective_box' => $effectiveBox,
            'flat_salary' => $flatSalary,
            'commission_per_box' => $commissionPerBox,
            'commission_total' => $commissionTotal,
            'bonus_box_step' => $bonusBoxStep,
            'bonus_amount' => $bonusAmount,
            'bonus_step_count' => $bonusStepCount,
            'bonus_total' => $bonusTotal,
            'next_bonus_box_target' => $nextBonusBoxTarget,
            'boxes_to_next_bonus' => $boxesToNextBonus,
            'custom_adjustment' => $customAdjustment,
            'gross_salary' => $grossSalary,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveEffectiveConfig(
        ?CsSalaryConfig $override,
        ?CsSalaryConfig $teamDefault,
        int $teamId,
        int $userId
    ): array {
        $source = $override ?? $teamDefault;
        $defaults = CsSalaryConfig::systemDefaults();

        return [
            'id' => $source?->id,
            'team_id' => $teamId,
            'user_id' => $override ? $userId : null,
            'flat_salary' => (float) ($source?->flat_salary ?? $defaults['flat_salary']),
            'commission_per_box' => (float) ($source?->commission_per_box ?? $defaults['commission_per_box']),
            'bonus_amount' => (float) ($source?->bonus_amount ?? $defaults['bonus_amount']),
            'bonus_box_step' => (float) ($source?->bonus_box_step ?? $defaults['bonus_box_step']),
            'box_basis' => (string) ($source?->box_basis ?? $defaults['box_basis']),
            'box_basis_label' => CsSalaryConfig::BOX_BASIS_LABELS[(string) ($source?->box_basis ?? $defaults['box_basis'])]
                ?? CsSalaryConfig::BOX_BASIS_LABELS[CsSalaryConfig::DEFAULT_BOX_BASIS],
            'allow_negative_box' => (bool) ($source?->allow_negative_box ?? $defaults['allow_negative_box']),
            'custom_adjustment' => (float) ($source?->custom_adjustment ?? $defaults['custom_adjustment']),
            'notes' => $source?->notes,
            'updated_at' => $source?->updated_at?->toIso8601String(),
            'updated_by_name' => $source?->updatedBy?->name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatConfig(?CsSalaryConfig $model, int $teamId, ?int $userId, string $teamName): array
    {
        $defaults = CsSalaryConfig::systemDefaults();
        $basis = (string) ($model?->box_basis ?? $defaults['box_basis']);

        return [
            'id' => $model?->id,
            'team_id' => $teamId,
            'team_name' => $teamName,
            'user_id' => $userId,
            'is_saved' => $model !== null,
            'flat_salary' => (float) ($model?->flat_salary ?? $defaults['flat_salary']),
            'commission_per_box' => (float) ($model?->commission_per_box ?? $defaults['commission_per_box']),
            'bonus_amount' => (float) ($model?->bonus_amount ?? $defaults['bonus_amount']),
            'bonus_box_step' => (float) ($model?->bonus_box_step ?? $defaults['bonus_box_step']),
            'box_basis' => $basis,
            'box_basis_label' => CsSalaryConfig::BOX_BASIS_LABELS[$basis]
                ?? CsSalaryConfig::BOX_BASIS_LABELS[CsSalaryConfig::DEFAULT_BOX_BASIS],
            'allow_negative_box' => (bool) ($model?->allow_negative_box ?? $defaults['allow_negative_box']),
            'custom_adjustment' => (float) ($model?->custom_adjustment ?? $defaults['custom_adjustment']),
            'notes' => $model?->notes,
            'updated_at' => $model?->updated_at?->toIso8601String(),
            'updated_by_name' => $model?->updatedBy?->name,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    protected function summarizeRows(array $rows): array
    {
        $count = count($rows);
        if ($count === 0) {
            return $this->emptySummary();
        }

        $col = collect($rows);
        $totalGrossSalary = round((float) $col->sum('gross_salary'), 2);

        return [
            'cs_count' => $count,
            'custom_override_count' => $col->where('has_custom_override', true)->count(),
            'total_active_box' => round((float) $col->sum('active_box'), 2),
            'total_delivered_box' => round((float) $col->sum('delivered_box'), 2),
            'total_in_process_box' => round((float) $col->sum('in_process_box'), 2),
            'total_current_return_box' => round((float) $col->sum('current_return_box'), 2),
            'total_prev_return_box' => round((float) $col->sum('prev_return_box'), 2),
            'total_effective_box' => round((float) $col->sum('effective_box'), 2),
            'total_flat_salary' => round((float) $col->sum('flat_salary'), 2),
            'total_commission' => round((float) $col->sum('commission_total'), 2),
            'total_bonus' => round((float) $col->sum('bonus_total'), 2),
            'total_bonus_steps' => (int) $col->sum('bonus_step_count'),
            'total_custom_adjustment' => round((float) $col->sum('custom_adjustment'), 2),
            'total_gross_salary' => $totalGrossSalary,
            'avg_gross_salary' => round($totalGrossSalary / $count, 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function emptySummary(): array
    {
        return [
            'cs_count' => 0,
            'custom_override_count' => 0,
            'total_active_box' => 0.0,
            'total_delivered_box' => 0.0,
            'total_in_process_box' => 0.0,
            'total_current_return_box' => 0.0,
            'total_prev_return_box' => 0.0,
            'total_effective_box' => 0.0,
            'total_flat_salary' => 0.0,
            'total_commission' => 0.0,
            'total_bonus' => 0.0,
            'total_bonus_steps' => 0,
            'total_custom_adjustment' => 0.0,
            'total_gross_salary' => 0.0,
            'avg_gross_salary' => 0.0,
        ];
    }

    protected function formatMonthLabel(Carbon $date): string
    {
        $monthName = self::MONTHS_ID[(int) $date->month] ?? $date->format('F');

        return $monthName.' '.$date->year;
    }
}

