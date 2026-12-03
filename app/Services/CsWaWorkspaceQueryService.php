<?php

namespace App\Services;

use App\Models\CsWaChatExport;
use App\Models\CsWaChatLead;
use App\Models\CsWhatsappSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class CsWaWorkspaceQueryService
{
    /**
     * Load active/saved WA Business sessions for the scoped CS roster.
     *
     * @param array<int> $csUserIds
     * @return array<int, array<string, mixed>>
     */
    public function getSessionsForCsIds(array $csUserIds): array
    {
        if (empty($csUserIds)) {
            return [];
        }

        return CsWhatsappSession::query()
            ->whereIn('cs_user_id', $csUserIds)
            ->get([
                'id',
                'team_id',
                'cs_user_id',
                'session_key',
                'cs_phone',
                'cs_wa_name',
                'status',
                'last_connected_at',
                'last_synced_at',
                'last_error',
            ])
            ->keyBy('cs_user_id')
            ->map(fn (CsWhatsappSession $s) => [
                'id' => $s->id,
                'team_id' => $s->team_id,
                'cs_user_id' => $s->cs_user_id,
                'session_key' => $s->session_key,
                'cs_phone' => $s->cs_phone,
                'cs_wa_name' => $s->cs_wa_name,
                'status' => $s->status,
                'last_connected_at' => $s->last_connected_at?->toIso8601String(),
                'last_synced_at' => $s->last_synced_at?->toIso8601String(),
                'last_error' => $s->last_error,
            ])
            ->all();
    }

    /**
     * Apply team & CS visibility scope consistently across lead and export queries.
     */
    protected function applyScope(Builder $query, User $actor, ?int $teamId, string $csFilter): Builder
    {
        $permissions = $actor->teamPermissionProfile($teamId);

        if ($teamId === -1) {
            $query->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $query->where('team_id', $teamId);
        } elseif (!$actor->canAccessAllTeams()) {
            $activeTeamIds = $actor->activeTeamIds();
            if (empty($activeTeamIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('team_id', $activeTeamIds);
            }
        }

        if (!empty($permissions['lock_cs_to_self'])) {
            $query->where('cs_user_id', $actor->id);
        } elseif ($csFilter !== 'all' && is_numeric($csFilter)) {
            $query->where('cs_user_id', (int) $csFilter);
        }

        return $query;
    }

    /**
     * Narrow lead/export queries to a specific CS WhatsApp phone number when selected.
     */
    protected function applyCsPhoneFilter(Builder $query, ?string $csPhoneFilter): Builder
    {
        $trimmed = trim((string) $csPhoneFilter);
        if ($trimmed !== '' && $trimmed !== 'all') {
            $query->where('cs_phone', $trimmed);
        }

        return $query;
    }

    /**
     * Validate and normalize a YYYY-MM-DD query date string.
     */
    protected function normalizeDateYmd(?string $raw): ?string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $trimmed)?->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Parse single or comma-separated lead_code values into bounded clean tokens.
     *
     * @return array<int, string>
     */
    protected function parseLeadCodeTokens(?string $leadCodeFilter): array
    {
        $trimmed = trim((string) $leadCodeFilter);
        if ($trimmed === '' || strtolower($trimmed) === 'all') {
            return [];
        }

        $tokens = preg_split('/[\s,;]+/', $trimmed, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $clean = array_values(array_unique(array_filter(
            array_map('trim', $tokens),
            static fn (string $value): bool => $value !== '' && strtolower($value) !== 'all'
        )));

        return array_slice($clean, 0, 50);
    }

    /**
     * Resolve and sanitize all WA workspace/export filter query params consistently.
     *
     * @return array{
     *   start_date: string,
     *   end_date: string,
     *   date_from: string,
     *   date_to: string,
     *   effective_start_date: string,
     *   effective_end_date: string,
     *   cs_id: string,
     *   id_status: string,
     *   cs_phone: string,
     *   lead_code: string,
     *   source: string,
     *   search: string,
     *   sort_by: string,
     *   sort_dir: string,
     *   per_page: int,
     *   today_date: string
     * }
     */
    public function resolveLeadFilters(Request $request, User $actor, ?int $teamId): array
    {
        $permissions = $actor->teamPermissionProfile($teamId);

        $defaultStart = Carbon::now()->startOfMonth()->toDateString();
        $defaultEnd = Carbon::now()->endOfMonth()->toDateString();
        $startDate = $this->normalizeDateYmd((string) $request->query('start_date', $defaultStart)) ?? $defaultStart;
        $endDate = $this->normalizeDateYmd((string) $request->query('end_date', $defaultEnd)) ?? $defaultEnd;
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $dateFrom = $this->normalizeDateYmd((string) $request->query('wa_date_from', ''));
        $dateTo = $this->normalizeDateYmd((string) $request->query('wa_date_to', ''));
        if ($dateFrom !== null && $dateTo === null) {
            $dateTo = $dateFrom;
        } elseif ($dateFrom === null && $dateTo !== null) {
            $dateFrom = $dateTo;
        }
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $defaultCsFilter = $permissions['lock_cs_to_self'] ? (string) $actor->id : 'all';
        $requestedCsId = $request->query('cs_id');
        $csId = ($requestedCsId !== null && $requestedCsId !== '') ? (string) $requestedCsId : $defaultCsFilter;
        if (!empty($permissions['lock_cs_to_self'])) {
            $csId = (string) $actor->id;
        }

        $rawIdStatus = (string) $request->query('wa_id_status', 'all');
        $idStatus = in_array($rawIdStatus, ['all', 'with_id', 'without_id'], true) ? $rawIdStatus : 'all';

        $csPhone = trim((string) $request->query('wa_cs_phone', 'all')) ?: 'all';

        $leadTokens = $this->parseLeadCodeTokens((string) $request->query('wa_lead_code', 'all'));
        $leadCode = empty($leadTokens) ? 'all' : implode(',', $leadTokens);

        $rawSource = (string) $request->query('wa_source', 'all');
        $source = in_array($rawSource, ['all', 'ai', 'local'], true) ? $rawSource : 'all';

        $search = trim((string) $request->query('wa_search', ''));

        $rawSortBy = (string) $request->query('wa_sort_by', 'export_date');
        $sortBy = in_array($rawSortBy, ['export_date', 'lead_code', 'customer_phone', 'cs_phone', 'cs_name', 'extraction_source'], true)
            ? $rawSortBy
            : 'export_date';

        $rawSortDir = strtolower((string) $request->query('wa_sort_dir', 'desc'));
        $sortDir = in_array($rawSortDir, ['asc', 'desc'], true) ? $rawSortDir : 'desc';

        $requestedPerPage = (int) $request->query('wa_per_page', 25);
        $perPage = in_array($requestedPerPage, [25, 50, 100], true) ? $requestedPerPage : 25;

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'date_from' => $dateFrom ?? '',
            'date_to' => $dateTo ?? '',
            'effective_start_date' => $dateFrom ?? $startDate,
            'effective_end_date' => $dateTo ?? $endDate,
            'cs_id' => $csId,
            'id_status' => $idStatus,
            'cs_phone' => $csPhone,
            'lead_code' => $leadCode,
            'source' => $source,
            'search' => $search,
            'sort_by' => $sortBy,
            'sort_dir' => $sortDir,
            'per_page' => $perPage,
            'today_date' => Carbon::now((string) config('services.whatsapp_bridge.timezone', 'Asia/Jakarta'))->toDateString(),
        ];
    }

    /**
     * Collect distinct known WA Business CS phone numbers within the actor's team/CS scope.
     *
     * @return array<int, array{cs_phone: string, cs_name: string|null, label: string}>
     */
    public function getAvailableCsPhones(User $actor, ?int $teamId, string $csFilter = 'all'): array
    {
        $byPhone = [];

        $registerPhone = static function (?string $phone, ?string $name) use (&$byPhone): void {
            $cleanPhone = trim((string) $phone);
            if ($cleanPhone === '' || $cleanPhone === '-') {
                return;
            }
            $cleanName = $name !== null && trim($name) !== '' ? trim($name) : null;
            if (!isset($byPhone[$cleanPhone])) {
                $byPhone[$cleanPhone] = [
                    'cs_phone' => $cleanPhone,
                    'cs_name' => $cleanName,
                    'label' => $cleanName ? "{$cleanPhone} ({$cleanName})" : $cleanPhone,
                ];
            } elseif ($byPhone[$cleanPhone]['cs_name'] === null && $cleanName !== null) {
                $byPhone[$cleanPhone]['cs_name'] = $cleanName;
                $byPhone[$cleanPhone]['label'] = "{$cleanPhone} ({$cleanName})";
            }
        };

        $sessions = $this->applyScope(
            CsWhatsappSession::query()->with(['cs:id,name'])->whereNotNull('cs_phone')->where('cs_phone', '!=', ''),
            $actor,
            $teamId,
            $csFilter
        )->get(['cs_user_id', 'cs_phone']);
        foreach ($sessions as $s) {
            $registerPhone($s->cs_phone, $s->cs?->name);
        }

        $exports = $this->applyScope(
            CsWaChatExport::withoutGlobalScopes()->with(['cs:id,name'])->whereNotNull('cs_phone')->where('cs_phone', '!=', ''),
            $actor,
            $teamId,
            $csFilter
        )->orderByDesc('id')->limit(100)->get(['cs_user_id', 'cs_phone']);
        foreach ($exports as $exp) {
            $registerPhone($exp->cs_phone, $exp->cs?->name);
        }

        $leads = $this->applyScope(
            CsWaChatLead::withoutGlobalScopes()->with(['cs:id,name'])->whereNotNull('cs_phone')->where('cs_phone', '!=', ''),
            $actor,
            $teamId,
            $csFilter
        )->select(['cs_user_id', 'cs_phone'])->distinct()->limit(100)->get();
        foreach ($leads as $lead) {
            $registerPhone($lead->cs_phone, $lead->cs?->name);
        }

        ksort($byPhone);

        return array_values($byPhone);
    }

    /**
     * Build base scoped query without SELECT columns so both paginated list & summary aggregates share identical filters.
     */
    protected function buildLeadsBaseQuery(
        User $actor,
        ?int $teamId,
        string $csFilter,
        string $startDate,
        string $endDate,
        string $idStatus = 'all',
        string $search = '',
        string $csPhoneFilter = 'all',
        string $leadCodeFilter = 'all',
        string $sourceFilter = 'all'
    ): Builder {
        $query = $this->applyScope(
            CsWaChatLead::withoutGlobalScopes()->whereBetween('export_date', [$startDate, $endDate]),
            $actor,
            $teamId,
            $csFilter
        );

        $this->applyCsPhoneFilter($query, $csPhoneFilter);

        if ($idStatus === 'with_id') {
            $query->where('has_lead_code', true);
        } elseif ($idStatus === 'without_id') {
            $query->where('has_lead_code', false);
        }

        $leadCodes = $this->parseLeadCodeTokens($leadCodeFilter);
        if (count($leadCodes) === 1) {
            $query->where('lead_code', $leadCodes[0]);
        } elseif (count($leadCodes) > 1) {
            $query->whereIn('lead_code', $leadCodes);
        }

        if ($sourceFilter === 'ai') {
            $query->where('extraction_source', 'ai');
        } elseif ($sourceFilter === 'local') {
            $query->where('extraction_source', '!=', 'ai');
        }

        $trimmedSearch = trim($search);
        if ($trimmedSearch !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $trimmedSearch) . '%';
            $digits = preg_replace('/\D+/', '', $trimmedSearch) ?? '';
            $idPhoneDigits = (str_starts_with($digits, '0') && strlen($digits) >= 4)
                ? ('62' . ltrim($digits, '0'))
                : '';

            $query->where(function (Builder $q) use ($like, $trimmedSearch, $digits, $idPhoneDigits): void {
                $q->where('lead_code', 'like', $like)
                    ->orWhere('customer_phone', 'like', $like)
                    ->orWhere('customer_phone_raw', 'like', $like)
                    ->orWhere('customer_name', 'like', $like)
                    ->orWhere('cs_phone', 'like', $like);

                if ($digits !== '' && strlen($digits) >= 3 && $digits !== $trimmedSearch) {
                    $q->orWhere('customer_phone', 'like', "%{$digits}%")
                        ->orWhere('cs_phone', 'like', "%{$digits}%");
                }

                if ($idPhoneDigits !== '') {
                    $q->orWhere('customer_phone', 'like', "%{$idPhoneDigits}%")
                        ->orWhere('cs_phone', 'like', "%{$idPhoneDigits}%");
                }
            });
        }

        return $query;
    }

    /**
     * Apply explicit allowlisted sorting to collected WA leads queries.
     */
    protected function applyLeadsOrdering(Builder $query, string $sortBy = 'export_date', string $sortDir = 'desc'): Builder
    {
        $dir = strtolower($sortDir) === 'asc' ? 'asc' : 'desc';

        return match ($sortBy) {
            'lead_code' => $query
                ->orderByRaw("CASE WHEN lead_code IS NULL OR lead_code = '' THEN 1 ELSE 0 END ASC")
                ->orderBy('lead_code', $dir)
                ->orderByDesc('export_date')
                ->orderByDesc('id'),
            'customer_phone' => $query
                ->orderBy('customer_phone', $dir)
                ->orderByDesc('export_date')
                ->orderByDesc('id'),
            'cs_phone' => $query
                ->orderBy('cs_phone', $dir)
                ->orderByDesc('export_date')
                ->orderByDesc('id'),
            'cs_name' => $query
                ->orderBy(
                    User::select('name')->whereColumn('users.id', 'cs_wa_chat_leads.cs_user_id')->limit(1),
                    $dir
                )
                ->orderByDesc('export_date')
                ->orderByDesc('id'),
            'extraction_source' => $query
                ->orderBy('extraction_source', $dir)
                ->orderByDesc('export_date')
                ->orderByDesc('id'),
            default => $query
                ->orderBy('export_date', $dir)
                ->orderBy('id', $dir),
        };
    }

    /**
     * Build scoped query for collected WA leads across period & filters.
     */
    public function buildLeadsQuery(
        User $actor,
        ?int $teamId,
        string $csFilter,
        string $startDate,
        string $endDate,
        string $idStatus = 'all',
        string $search = '',
        string $csPhoneFilter = 'all',
        string $leadCodeFilter = 'all',
        string $sourceFilter = 'all',
        string $sortBy = 'export_date',
        string $sortDir = 'desc'
    ): Builder {
        $query = $this->buildLeadsBaseQuery(
            $actor,
            $teamId,
            $csFilter,
            $startDate,
            $endDate,
            $idStatus,
            $search,
            $csPhoneFilter,
            $leadCodeFilter,
            $sourceFilter
        )
            ->select([
                'id',
                'export_id',
                'team_id',
                'cs_user_id',
                'export_date',
                'lead_code',
                'has_lead_code',
                'customer_phone',
                'customer_phone_raw',
                'customer_name',
                'cs_phone',
                'first_message_time',
                'top_snippet',
                'extraction_source',
                'created_at',
            ]);

        return $this->applyLeadsOrdering($query, $sortBy, $sortDir);
    }

    /**
     * Build scoped query directly from resolveLeadFilters() output.
     *
     * @param array<string, mixed> $filters
     */
    public function buildLeadsQueryFromFilters(User $actor, ?int $teamId, array $filters): Builder
    {
        return $this->buildLeadsQuery(
            $actor,
            $teamId,
            (string) ($filters['cs_id'] ?? 'all'),
            (string) ($filters['effective_start_date'] ?? $filters['start_date']),
            (string) ($filters['effective_end_date'] ?? $filters['end_date']),
            (string) ($filters['id_status'] ?? 'all'),
            (string) ($filters['search'] ?? ''),
            (string) ($filters['cs_phone'] ?? 'all'),
            (string) ($filters['lead_code'] ?? 'all'),
            (string) ($filters['source'] ?? 'all'),
            (string) ($filters['sort_by'] ?? 'export_date'),
            (string) ($filters['sort_dir'] ?? 'desc'),
        );
    }

    /**
     * Collect distinct valid lead_code IDs with counts inside current date/CS/phone/source scope.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array{lead_code: string, count: int}>
     */
    public function getAvailableLeadCodes(User $actor, ?int $teamId, array $filters, int $limit = 200): array
    {
        return $this->buildLeadsBaseQuery(
            $actor,
            $teamId,
            (string) ($filters['cs_id'] ?? 'all'),
            (string) ($filters['effective_start_date'] ?? $filters['start_date']),
            (string) ($filters['effective_end_date'] ?? $filters['end_date']),
            'with_id',
            '',
            (string) ($filters['cs_phone'] ?? 'all'),
            'all',
            (string) ($filters['source'] ?? 'all')
        )
            ->whereNotNull('lead_code')
            ->where('lead_code', '!=', '')
            ->selectRaw('lead_code, COUNT(*) as total')
            ->groupBy('lead_code')
            ->orderByDesc('total')
            ->orderBy('lead_code')
            ->limit($limit)
            ->toBase()
            ->get()
            ->map(static fn ($row): array => [
                'lead_code' => (string) $row->lead_code,
                'count' => (int) $row->total,
            ])
            ->values()
            ->all();
    }

    /**
     * Build scoped summary metrics, recent exports, and paginated leads for UI/deferred props.
     *
     * @return array<string, mixed>
     */
    public function buildWaSummary(
        User $actor,
        ?int $teamId,
        string $csFilter,
        string $startDate,
        string $endDate,
        string $csPhoneFilter = 'all'
    ): array {
        $agg = $this->buildLeadsBaseQuery($actor, $teamId, $csFilter, $startDate, $endDate, 'all', '', $csPhoneFilter)
            ->selectRaw('COUNT(*) as total_leads, SUM(CASE WHEN has_lead_code = 1 THEN 1 ELSE 0 END) as with_id_count, SUM(CASE WHEN has_lead_code = 0 THEN 1 ELSE 0 END) as without_id_count, COUNT(DISTINCT lead_code) as unique_id_count')
            ->toBase()
            ->first();

        // Count ignored chats (no valid ID found in Customer messages) from the latest export per CS/phone/date slot
        $recentExportsQuery = $this->applyScope(
            CsWaChatExport::withoutGlobalScopes()->whereBetween('export_date', [$startDate, $endDate]),
            $actor,
            $teamId,
            $csFilter
        );
        $this->applyCsPhoneFilter($recentExportsQuery, $csPhoneFilter);

        $recentExportsForPeriod = $recentExportsQuery
            ->orderByDesc('id')
            ->get(['team_id', 'cs_user_id', 'cs_phone', 'export_date', 'unmatched_count']);

        $ignoredBySlot = [];
        foreach ($recentExportsForPeriod as $exp) {
            $dateStr = $exp->export_date?->toDateString() ?? (string) $exp->export_date;
            $phoneSlot = $exp->cs_phone ?: '-';
            $slotKey = "{$exp->team_id}:{$exp->cs_user_id}:{$phoneSlot}:{$dateStr}";
            if (!isset($ignoredBySlot[$slotKey])) {
                $ignoredBySlot[$slotKey] = (int) $exp->unmatched_count;
            }
        }
        $ignoredCount = array_sum($ignoredBySlot);

        return [
            'totalLeads' => (int) ($agg->total_leads ?? 0),
            'withIdCount' => (int) ($agg->with_id_count ?? 0),
            'withoutIdCount' => max((int) ($agg->without_id_count ?? 0), $ignoredCount),
            'uniqueIdCount' => (int) ($agg->unique_id_count ?? 0),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRecentExports(
        User $actor,
        ?int $teamId,
        string $csFilter,
        string $startDate,
        string $endDate,
        int $limit = 12,
        string $csPhoneFilter = 'all'
    ): array {
        $query = $this->applyScope(
            CsWaChatExport::withoutGlobalScopes()
                ->with(['cs:id,name,cs_code', 'team:id,code,name'])
                ->select([
                    'id',
                    'team_id',
                    'cs_user_id',
                    'export_date',
                    'cs_phone',
                    'source_type',
                    'original_filename',
                    'txt_storage_path',
                    'total_chats_in_txt',
                    'matched_id_count',
                    'unmatched_count',
                    'analysis_source',
                    'ai_model_used',
                    'analyzed_at',
                ])
                ->whereBetween('export_date', [$startDate, $endDate])
                ->orderByDesc('export_date')
                ->orderByDesc('id')
                ->limit($limit),
            $actor,
            $teamId,
            $csFilter
        );

        $this->applyCsPhoneFilter($query, $csPhoneFilter);

        return $query->get()->map(fn (CsWaChatExport $e) => [
            'id' => $e->id,
            'team_id' => $e->team_id,
            'team_name' => $e->team?->name,
            'cs_user_id' => $e->cs_user_id,
            'cs_name' => $e->cs?->name ?? 'CS',
            'export_date' => $e->export_date?->toDateString() ?? (string) $e->export_date,
            'cs_phone' => $e->cs_phone,
            'source_type' => $e->source_type,
            'original_filename' => $e->original_filename,
            'has_txt_file' => !empty($e->txt_storage_path),
            'download_txt_url' => !empty($e->txt_storage_path) ? route('cs-activity.wa.exports.download-txt', $e->id) : null,
            'total_chats_in_txt' => $e->total_chats_in_txt,
            'matched_id_count' => $e->matched_id_count,
            'unmatched_count' => $e->unmatched_count,
            'analysis_source' => $e->analysis_source,
            'ai_model_used' => $e->ai_model_used,
            'analyzed_at' => $e->analyzed_at?->toIso8601String(),
        ])->all();
    }
}

