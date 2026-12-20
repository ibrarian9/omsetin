<?php

namespace App\Services;

use App\Models\CsContactSavePreference;
use App\Models\CsGoogleContactAccount;
use App\Models\CsGoogleContactSyncItem;
use App\Models\CsWaChatExport;
use App\Models\CsWaChatLead;
use App\Models\CsWhatsappSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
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
     * Load connected Google Contacts accounts for the scoped CS roster (tokens stay hidden).
     *
     * @param array<int> $csUserIds
     * @return array<int, array<string, mixed>>
     */
    public function getGoogleContactAccountsForCsIds(array $csUserIds): array
    {
        if (empty($csUserIds)) {
            return [];
        }

        return CsGoogleContactAccount::query()
            ->whereIn('cs_user_id', $csUserIds)
            ->get()
            ->keyBy('cs_user_id')
            ->map(fn (CsGoogleContactAccount $account) => $account->toFrontendArray())
            ->all();
    }

    /**
     * Load persistent contact-save preferences for the scoped CS roster (survives OAuth disconnect).
     *
     * @param array<int> $csUserIds
     * @return array<int, array<string, mixed>>
     */
    public function getGoogleContactPreferencesForCsIds(array $csUserIds): array
    {
        if (empty($csUserIds)) {
            return [];
        }

        return CsContactSavePreference::query()
            ->whereIn('cs_user_id', $csUserIds)
            ->get()
            ->keyBy('cs_user_id')
            ->map(fn (CsContactSavePreference $pref) => $pref->toFrontendArray())
            ->all();
    }

    /**
     * Load recent Google Contacts auto-save items for the scoped CS roster.
     *
     * @param array<int> $csUserIds
     * @return array<int, array<string, mixed>>
     */
    public function getRecentGoogleContactSyncItems(array $csUserIds, int $limit = 60): array
    {
        if (empty($csUserIds)) {
            return [];
        }

        return CsGoogleContactSyncItem::query()
            ->whereIn('cs_user_id', $csUserIds)
            ->orderByDesc('synced_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get([
                'id',
                'cs_user_id',
                'chat_date',
                'customer_phone',
                'assigned_name',
                'original_wa_name',
                'google_resource_name',
                'trigger_source',
                'status',
                'error_message',
                'synced_at',
            ])
            ->map(fn (CsGoogleContactSyncItem $item) => [
                'id' => $item->id,
                'cs_user_id' => $item->cs_user_id,
                'chat_date' => $item->chat_date?->toDateString(),
                'customer_phone' => $item->customer_phone,
                'assigned_name' => $item->assigned_name,
                'original_wa_name' => $item->original_wa_name,
                'google_resource_name' => $item->google_resource_name,
                'trigger_source' => $item->trigger_source,
                'status' => $item->status,
                'error_message' => $item->error_message,
                'synced_at' => $item->synced_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * Apply team & CS visibility scope consistently across lead and export queries.
     */
    protected function applyScope(
        Builder|QueryBuilder $query,
        User $actor,
        ?int $teamId,
        string $csFilter,
        string $tablePrefix = ''
    ): Builder|QueryBuilder {
        $permissions = $actor->teamPermissionProfile($teamId);

        if ($teamId === -1) {
            $query->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $query->where("{$tablePrefix}team_id", $teamId);
        } elseif (!$actor->canAccessAllTeams()) {
            $activeTeamIds = $actor->activeTeamIds();
            if (empty($activeTeamIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn("{$tablePrefix}team_id", $activeTeamIds);
            }
        }

        if (!empty($permissions['lock_cs_to_self'])) {
            $query->where("{$tablePrefix}cs_user_id", $actor->id);
        } elseif ($csFilter !== 'all' && is_numeric($csFilter)) {
            $query->where("{$tablePrefix}cs_user_id", (int) $csFilter);
        }

        return $query;
    }

    /**
     * Narrow lead/export queries to a specific CS WhatsApp phone number when selected.
     */
    protected function applyCsPhoneFilter(
        Builder|QueryBuilder $query,
        ?string $csPhoneFilter,
        string $tablePrefix = ''
    ): Builder|QueryBuilder {
        $trimmed = trim((string) $csPhoneFilter);
        if ($trimmed !== '' && $trimmed !== 'all') {
            $query->where("{$tablePrefix}cs_phone", $trimmed);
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
        $startDate = $this->normalizeDateYmd((string) $request->input('start_date', $defaultStart)) ?? $defaultStart;
        $endDate = $this->normalizeDateYmd((string) $request->input('end_date', $defaultEnd)) ?? $defaultEnd;
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $dateFrom = $this->normalizeDateYmd((string) $request->input('wa_date_from', ''));
        $dateTo = $this->normalizeDateYmd((string) $request->input('wa_date_to', ''));
        if ($dateFrom !== null && $dateTo === null) {
            $dateTo = $dateFrom;
        } elseif ($dateFrom === null && $dateTo !== null) {
            $dateFrom = $dateTo;
        }
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $defaultCsFilter = $permissions['lock_cs_to_self'] ? (string) $actor->id : 'all';
        $requestedCsId = $request->input('cs_id');
        $csId = ($requestedCsId !== null && $requestedCsId !== '') ? (string) $requestedCsId : $defaultCsFilter;
        if (!empty($permissions['lock_cs_to_self'])) {
            $csId = (string) $actor->id;
        }

        $rawIdStatus = (string) $request->input('wa_id_status', 'all');
        $idStatus = in_array($rawIdStatus, ['all', 'with_id', 'without_id'], true) ? $rawIdStatus : 'all';

        $csPhone = trim((string) $request->input('wa_cs_phone', 'all')) ?: 'all';

        $rawSource = (string) $request->input('wa_source', 'all');
        $source = in_array($rawSource, ['all', 'ai', 'local'], true) ? $rawSource : 'all';

        $search = trim((string) $request->input('wa_search', ''));

        $rawSortBy = (string) $request->input('wa_sort_by', 'export_date');
        $sortBy = in_array($rawSortBy, ['export_date', 'lead_code', 'customer_phone', 'cs_phone', 'cs_name', 'extraction_source'], true)
            ? $rawSortBy
            : 'export_date';

        $rawSortDir = strtolower((string) $request->input('wa_sort_dir', 'desc'));
        $sortDir = in_array($rawSortDir, ['asc', 'desc'], true) ? $rawSortDir : 'desc';

        $requestedPerPage = (int) $request->input('wa_per_page', 25);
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
            'source' => $source,
            'search' => $search,
            'sort_by' => $sortBy,
            'sort_dir' => $sortDir,
            'per_page' => $perPage,
            'today_date' => Carbon::now((string) config('services.whatsapp_bridge.timezone', 'Asia/Jakarta'))->toDateString(),
        ];
    }

    /**
     * Collect distinct known WA Business CS phone numbers within the actor's team/CS scope
     * along with connection state & record counts so stale disconnected numbers can be managed/purged.
     *
     * @return array<int, array{
     *   cs_phone: string,
     *   cs_name: string|null,
     *   label: string,
     *   is_connected: bool,
     *   session_status: string,
     *   leads_count: int,
     *   exports_count: int
     * }>
     */
    public function getAvailableCsPhones(User $actor, ?int $teamId, string $csFilter = 'all'): array
    {
        $byPhone = [];

        $registerPhone = static function (?string $phone, ?string $name, ?string $status = null) use (&$byPhone): void {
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
                    'is_connected' => $status === 'connected',
                    'session_status' => $status ?: 'disconnected',
                    'leads_count' => 0,
                    'exports_count' => 0,
                ];
            } else {
                if ($byPhone[$cleanPhone]['cs_name'] === null && $cleanName !== null) {
                    $byPhone[$cleanPhone]['cs_name'] = $cleanName;
                    $byPhone[$cleanPhone]['label'] = "{$cleanPhone} ({$cleanName})";
                }
                if ($status === 'connected') {
                    $byPhone[$cleanPhone]['is_connected'] = true;
                    $byPhone[$cleanPhone]['session_status'] = 'connected';
                } elseif ($status && $byPhone[$cleanPhone]['session_status'] === 'disconnected') {
                    $byPhone[$cleanPhone]['session_status'] = $status;
                }
            }
        };

        $sessions = $this->applyScope(
            CsWhatsappSession::query()->with(['cs:id,name'])->whereNotNull('cs_phone')->where('cs_phone', '!=', ''),
            $actor,
            $teamId,
            $csFilter
        )->get(['cs_user_id', 'cs_phone', 'status']);
        foreach ($sessions as $s) {
            $registerPhone($s->cs_phone, $s->cs?->name, (string) ($s->status ?? 'disconnected'));
        }

        $exports = $this->applyScope(
            CsWaChatExport::withoutGlobalScopes()->with(['cs:id,name'])->whereNotNull('cs_phone')->where('cs_phone', '!=', ''),
            $actor,
            $teamId,
            $csFilter
        )->orderByDesc('id')->limit(200)->get(['cs_user_id', 'cs_phone']);
        foreach ($exports as $exp) {
            $registerPhone($exp->cs_phone, $exp->cs?->name);
        }

        $leads = $this->applyScope(
            CsWaChatLead::withoutGlobalScopes()->with(['cs:id,name'])->whereNotNull('cs_phone')->where('cs_phone', '!=', ''),
            $actor,
            $teamId,
            $csFilter
        )->select(['cs_user_id', 'cs_phone'])->distinct()->limit(200)->get();
        foreach ($leads as $lead) {
            $registerPhone($lead->cs_phone, $lead->cs?->name);
        }

        if (!empty($byPhone)) {
            $leadCounts = $this->applyScope(
                CsWaChatLead::withoutGlobalScopes()->whereIn('cs_phone', array_keys($byPhone)),
                $actor,
                $teamId,
                $csFilter
            )
                ->selectRaw('cs_phone, COUNT(*) as total')
                ->groupBy('cs_phone')
                ->pluck('total', 'cs_phone');

            $exportCounts = $this->applyScope(
                CsWaChatExport::withoutGlobalScopes()->whereIn('cs_phone', array_keys($byPhone)),
                $actor,
                $teamId,
                $csFilter
            )
                ->selectRaw('cs_phone, COUNT(*) as total')
                ->groupBy('cs_phone')
                ->pluck('total', 'cs_phone');

            foreach ($byPhone as $phoneKey => &$entry) {
                $entry['leads_count'] = (int) ($leadCounts[$phoneKey] ?? 0);
                $entry['exports_count'] = (int) ($exportCounts[$phoneKey] ?? 0);
            }
            unset($entry);
        }

        ksort($byPhone);

        return array_values($byPhone);
    }

    public function scopedLeadsForCsPhone(User $actor, ?int $teamId, string $csFilter, string $csPhone): Builder
    {
        return $this->applyScope(
            CsWaChatLead::withoutGlobalScopes()->where('cs_phone', $csPhone),
            $actor,
            $teamId,
            $csFilter
        );
    }

    public function scopedExportsForCsPhone(User $actor, ?int $teamId, string $csFilter, string $csPhone): Builder
    {
        return $this->applyScope(
            CsWaChatExport::withoutGlobalScopes()->where('cs_phone', $csPhone),
            $actor,
            $teamId,
            $csFilter
        );
    }

    public function scopedSessionsForCsPhone(User $actor, ?int $teamId, string $csFilter, string $csPhone): Builder
    {
        return $this->applyScope(
            CsWhatsappSession::query()->where('cs_phone', $csPhone),
            $actor,
            $teamId,
            $csFilter
        );
    }

    /**
     * Apply shared date/phone/status/source predicates so outer & dedup subqueries stay identical.
     */
    protected function applyLeadFilterPredicates(
        Builder|QueryBuilder $query,
        string $startDate,
        string $endDate,
        string $idStatus,
        string $csPhoneFilter,
        string $sourceFilter,
        string $tablePrefix = ''
    ): Builder|QueryBuilder {
        $query->whereBetween("{$tablePrefix}export_date", [$startDate, $endDate]);
        $this->applyCsPhoneFilter($query, $csPhoneFilter, $tablePrefix);

        if ($idStatus === 'with_id') {
            $query->where("{$tablePrefix}has_lead_code", true);
        } elseif ($idStatus === 'without_id') {
            $query->where("{$tablePrefix}has_lead_code", false);
        }

        if ($sourceFilter === 'ai') {
            $query->where("{$tablePrefix}extraction_source", 'ai');
        } elseif ($sourceFilter === 'local') {
            $query->where("{$tablePrefix}extraction_source", '!=', 'ai');
        }

        return $query;
    }

    /**
     * Block double/identical lead rows in table, summary & exports while keeping distinct WA CS phones isolated.
     */
    protected function applyDuplicateBlockingFilter(
        Builder $query,
        User $actor,
        ?int $teamId,
        string $csFilter,
        string $startDate,
        string $endDate,
        string $idStatus,
        string $csPhoneFilter,
        string $sourceFilter
    ): Builder {
        return $query->whereNotExists(function (QueryBuilder $sub) use (
            $actor,
            $teamId,
            $csFilter,
            $startDate,
            $endDate,
            $idStatus,
            $csPhoneFilter,
            $sourceFilter
        ): void {
            $sub->from('cs_wa_chat_leads as dup_newer')
                ->selectRaw('1');

            $this->applyScope($sub, $actor, $teamId, $csFilter, 'dup_newer.');
            $this->applyLeadFilterPredicates(
                $sub,
                $startDate,
                $endDate,
                $idStatus,
                $csPhoneFilter,
                $sourceFilter,
                'dup_newer.'
            );

            $sub->whereRaw("COALESCE(dup_newer.cs_phone, '') = COALESCE(cs_wa_chat_leads.cs_phone, '')")
                ->where(function (QueryBuilder $match): void {
                    $match->where(function (QueryBuilder $withPhone): void {
                        $withPhone->whereNotNull('cs_wa_chat_leads.customer_phone')
                            ->where('cs_wa_chat_leads.customer_phone', '!=', '')
                            ->whereColumn('dup_newer.customer_phone', 'cs_wa_chat_leads.customer_phone')
                            ->where(function (QueryBuilder $sameKey): void {
                                $sameKey->whereColumn('dup_newer.export_date', 'cs_wa_chat_leads.export_date')
                                    ->orWhere(function (QueryBuilder $sameLead): void {
                                        $sameLead->where('cs_wa_chat_leads.has_lead_code', true)
                                            ->where('dup_newer.has_lead_code', true)
                                            ->whereNotNull('cs_wa_chat_leads.lead_code')
                                            ->where('cs_wa_chat_leads.lead_code', '!=', '')
                                            ->whereColumn('dup_newer.lead_code', 'cs_wa_chat_leads.lead_code');
                                    });
                            });
                    })->orWhere(function (QueryBuilder $withoutPhone): void {
                        $withoutPhone->whereRaw("COALESCE(cs_wa_chat_leads.customer_phone, '') = ''")
                            ->whereRaw("COALESCE(dup_newer.customer_phone, '') = ''")
                            ->where('cs_wa_chat_leads.has_lead_code', true)
                            ->where('dup_newer.has_lead_code', true)
                            ->whereNotNull('cs_wa_chat_leads.lead_code')
                            ->where('cs_wa_chat_leads.lead_code', '!=', '')
                            ->whereColumn('dup_newer.lead_code', 'cs_wa_chat_leads.lead_code');
                    });
                })
                ->where(function (QueryBuilder $newer): void {
                    $newer->whereColumn('dup_newer.has_lead_code', '>', 'cs_wa_chat_leads.has_lead_code')
                        ->orWhere(function (QueryBuilder $sameHasCode): void {
                            $sameHasCode->whereColumn('dup_newer.has_lead_code', '=', 'cs_wa_chat_leads.has_lead_code')
                                ->where(function (QueryBuilder $newerDateOrId): void {
                                    $newerDateOrId->whereColumn('dup_newer.export_date', '>', 'cs_wa_chat_leads.export_date')
                                        ->orWhere(function (QueryBuilder $sameDayNewer): void {
                                            $sameDayNewer->whereColumn('dup_newer.export_date', '=', 'cs_wa_chat_leads.export_date')
                                                ->whereColumn('dup_newer.id', '>', 'cs_wa_chat_leads.id');
                                        });
                                });
                        });
                });
        });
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
        string $sourceFilter = 'all'
    ): Builder {
        /** @var Builder $query */
        $query = $this->applyScope(
            CsWaChatLead::withoutGlobalScopes(),
            $actor,
            $teamId,
            $csFilter
        );

        $this->applyLeadFilterPredicates($query, $startDate, $endDate, $idStatus, $csPhoneFilter, $sourceFilter);
        $this->applyDuplicateBlockingFilter(
            $query,
            $actor,
            $teamId,
            $csFilter,
            $startDate,
            $endDate,
            $idStatus,
            $csPhoneFilter,
            $sourceFilter
        );

        return $this->applyLeadSearchFilter($query, $search);
    }

    /**
     * Build scoped query without duplicate-blocking subquery so delete-all cleans hidden duplicates under the same filter too.
     *
     * @param array<string, mixed> $filters
     */
    public function buildLeadsMutationQueryFromFilters(User $actor, ?int $teamId, array $filters): Builder
    {
        $csFilter = (string) ($filters['cs_id'] ?? 'all');
        $startDate = (string) ($filters['effective_start_date'] ?? $filters['start_date']);
        $endDate = (string) ($filters['effective_end_date'] ?? $filters['end_date']);
        $idStatus = (string) ($filters['id_status'] ?? 'all');
        $csPhoneFilter = (string) ($filters['cs_phone'] ?? 'all');
        $sourceFilter = (string) ($filters['source'] ?? 'all');
        $search = (string) ($filters['search'] ?? '');

        /** @var Builder $query */
        $query = $this->applyScope(
            CsWaChatLead::withoutGlobalScopes(),
            $actor,
            $teamId,
            $csFilter
        );

        $this->applyLeadFilterPredicates($query, $startDate, $endDate, $idStatus, $csPhoneFilter, $sourceFilter);

        return $this->applyLeadSearchFilter($query, $search);
    }

    /**
     * Remove matching ignored chat entries from exports in active scope/filter range.
     *
     * @param array<string, mixed> $filters
     */
    public function purgeIgnoredChatsFromFilters(User $actor, ?int $teamId, array $filters): int
    {
        $csFilter = (string) ($filters['cs_id'] ?? 'all');
        $startDate = (string) ($filters['effective_start_date'] ?? $filters['start_date']);
        $endDate = (string) ($filters['effective_end_date'] ?? $filters['end_date']);
        $csPhoneFilter = (string) ($filters['cs_phone'] ?? 'all');
        $sourceFilter = (string) ($filters['source'] ?? 'all');
        $search = (string) ($filters['search'] ?? '');

        $query = $this->applyScope(
            CsWaChatExport::withoutGlobalScopes()
                ->with(['cs:id,name'])
                ->where(function ($q) use ($startDate, $endDate): void {
                    $q->whereBetween('export_date', [$startDate, $endDate])
                        ->orWhere(function ($rangeQ) use ($startDate): void {
                            $rangeQ->where('export_date', '>=', $startDate)
                                ->where('original_filename', 'like', '%-sd-%');
                        });
                }),
            $actor,
            $teamId,
            $csFilter
        );
        $this->applyCsPhoneFilter($query, $csPhoneFilter);

        if ($sourceFilter === 'ai') {
            $query->where('analysis_source', '9router_ai');
        } elseif ($sourceFilter === 'local') {
            $query->where('analysis_source', '!=', '9router_ai');
        }

        $removedCount = 0;
        foreach ($query->get() as $export) {
            $expDateStr = $export->export_date?->toDateString() ?? (string) $export->export_date;
            $ignoredList = is_array($export->ignored_chats_json) ? $export->ignored_chats_json : [];

            if (!empty($ignoredList)) {
                $kept = [];
                $removedHere = 0;
                $csName = $export->cs?->name ?? 'CS';

                foreach ($ignoredList as $entry) {
                    if (!is_array($entry)) {
                        continue;
                    }
                    $chatDate = trim((string) ($entry['chat_date'] ?? '')) ?: $expDateStr;
                    $inDateRange = $chatDate >= $startDate && $chatDate <= $endDate;
                    $matchesSearch = $this->ignoredEntryMatchesSearch($entry, $search, $csName, $export->cs_phone);

                    if ($inDateRange && $matchesSearch) {
                        $removedHere++;
                    } else {
                        $kept[] = $entry;
                    }
                }

                if ($removedHere > 0) {
                    $export->update([
                        'ignored_chats_json' => !empty($kept) ? array_values($kept) : null,
                        'unmatched_count' => max(0, (int) $export->unmatched_count - $removedHere),
                    ]);
                    $removedCount += $removedHere;
                }
            } elseif (trim($search) === '' && $expDateStr >= $startDate && $expDateStr <= $endDate && (int) $export->unmatched_count > 0) {
                $removedCount += (int) $export->unmatched_count;
                $export->update(['unmatched_count' => 0]);
            }
        }

        return $removedCount;
    }

    protected function applyLeadSearchFilter(Builder $query, string $search): Builder
    {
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
     * @param array<string, mixed> $entry
     */
    protected function ignoredEntryMatchesSearch(array $entry, string $search, string $csName, ?string $exportCsPhone): bool
    {
        $trimmedSearch = trim($search);
        if ($trimmedSearch === '') {
            return true;
        }
        $searchLower = mb_strtolower($trimmedSearch);
        $searchDigits = preg_replace('/\D+/', '', $trimmedSearch) ?? '';
        $idPhoneDigits = (str_starts_with($searchDigits, '0') && strlen($searchDigits) >= 4)
            ? ('62' . ltrim($searchDigits, '0'))
            : '';

        $custPhone = trim((string) ($entry['customer_phone'] ?? ''));
        $rowCsPhone = trim((string) ($entry['cs_phone'] ?? $exportCsPhone ?? ''));
        $haystack = mb_strtolower(implode(' ', array_filter([
            $custPhone,
            $entry['customer_phone_raw'] ?? null,
            $entry['customer_name'] ?? null,
            $rowCsPhone,
            $entry['top_snippet'] ?? null,
            $entry['ignore_reason'] ?? null,
            $csName,
        ])));

        if (str_contains($haystack, $searchLower)) {
            return true;
        }
        if ($searchDigits !== '' && strlen($searchDigits) >= 3 && (str_contains($custPhone, $searchDigits) || str_contains($rowCsPhone, $searchDigits))) {
            return true;
        }

        return $idPhoneDigits !== '' && (str_contains($custPhone, $idPhoneDigits) || str_contains($rowCsPhone, $idPhoneDigits));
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
            (string) ($filters['source'] ?? 'all'),
            (string) ($filters['sort_by'] ?? 'export_date'),
            (string) ($filters['sort_dir'] ?? 'desc'),
        );
    }

    /**
     * Build scoped summary metrics directly from resolveLeadFilters() output so KPI cards stay synchronized with the table.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function buildWaSummaryFromFilters(User $actor, ?int $teamId, array $filters): array
    {
        $csFilter = (string) ($filters['cs_id'] ?? 'all');
        $startDate = (string) ($filters['effective_start_date'] ?? $filters['start_date']);
        $endDate = (string) ($filters['effective_end_date'] ?? $filters['end_date']);
        $idStatus = (string) ($filters['id_status'] ?? 'all');
        $search = (string) ($filters['search'] ?? '');
        $csPhoneFilter = (string) ($filters['cs_phone'] ?? 'all');
        $sourceFilter = (string) ($filters['source'] ?? 'all');

        $agg = $this->buildLeadsBaseQuery(
            $actor,
            $teamId,
            $csFilter,
            $startDate,
            $endDate,
            $idStatus,
            $search,
            $csPhoneFilter,
            $sourceFilter
        )
            ->selectRaw('COUNT(*) as total_leads, SUM(CASE WHEN has_lead_code = 1 THEN 1 ELSE 0 END) as with_id_count, SUM(CASE WHEN has_lead_code = 0 THEN 1 ELSE 0 END) as without_id_count, COUNT(DISTINCT CASE WHEN has_lead_code = 1 THEN lead_code ELSE NULL END) as unique_id_count')
            ->toBase()
            ->first();

        $withoutIdCount = (int) ($agg->without_id_count ?? 0);

        if ($idStatus !== 'with_id') {
            $slotExports = $this->getLatestExportsBySlotForFilters($actor, $teamId, $filters);
            $filteredIgnored = $this->extractIgnoredChatsFromExports($actor, $teamId, $filters, $slotExports, 500);
            $ignoredRowsCount = count($filteredIgnored);

            if ($idStatus === 'without_id' || trim($search) !== '') {
                $withoutIdCount = max($withoutIdCount, $ignoredRowsCount);
            } else {
                $ignoredBySlot = [];
                foreach ($slotExports as $exp) {
                    $dateStr = $exp->export_date?->toDateString() ?? (string) $exp->export_date;
                    $phoneSlot = $exp->cs_phone ?: '-';
                    $slotKey = "{$exp->team_id}:{$exp->cs_user_id}:{$phoneSlot}:{$dateStr}";
                    if (!isset($ignoredBySlot[$slotKey]) && $dateStr >= $startDate && $dateStr <= $endDate) {
                        $ignoredBySlot[$slotKey] = (int) $exp->unmatched_count;
                    }
                }
                $withoutIdCount = max($withoutIdCount, $ignoredRowsCount, array_sum($ignoredBySlot));
            }
        }

        return [
            'totalLeads' => (int) ($agg->total_leads ?? 0),
            'withIdCount' => (int) ($agg->with_id_count ?? 0),
            'withoutIdCount' => $withoutIdCount,
            'uniqueIdCount' => (int) ($agg->unique_id_count ?? 0),
        ];
    }

    /**
     * Collect ignored chats (without valid lead ID) along with explicit AI/parser reasons within active filters.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function getIgnoredChatsFromFilters(User $actor, ?int $teamId, array $filters, int $limit = 150): array
    {
        if ((string) ($filters['id_status'] ?? 'all') === 'with_id') {
            return [];
        }

        $slotExports = $this->getLatestExportsBySlotForFilters($actor, $teamId, $filters);

        return $this->extractIgnoredChatsFromExports($actor, $teamId, $filters, $slotExports, $limit);
    }

    /**
     * Fetch latest WA export records per CS/phone/date slot within active scope and source filters.
     *
     * @param array<string, mixed> $filters
     */
    protected function getLatestExportsBySlotForFilters(User $actor, ?int $teamId, array $filters)
    {
        $csFilter = (string) ($filters['cs_id'] ?? 'all');
        $startDate = (string) ($filters['effective_start_date'] ?? $filters['start_date']);
        $endDate = (string) ($filters['effective_end_date'] ?? $filters['end_date']);
        $csPhoneFilter = (string) ($filters['cs_phone'] ?? 'all');
        $sourceFilter = (string) ($filters['source'] ?? 'all');

        $query = $this->applyScope(
            CsWaChatExport::withoutGlobalScopes()
                ->with(['cs:id,name,cs_code', 'team:id,code,name'])
                ->where(function ($q) use ($startDate, $endDate): void {
                    $q->whereBetween('export_date', [$startDate, $endDate])
                        ->orWhere(function ($rangeQ) use ($startDate): void {
                            $rangeQ->where('export_date', '>=', $startDate)
                                ->where('original_filename', 'like', '%-sd-%');
                        });
                }),
            $actor,
            $teamId,
            $csFilter
        );
        $this->applyCsPhoneFilter($query, $csPhoneFilter);

        if ($sourceFilter === 'ai') {
            $query->where('analysis_source', '9router_ai');
        } elseif ($sourceFilter === 'local') {
            $query->where('analysis_source', '!=', '9router_ai');
        }

        $rows = $query
            ->orderByRaw("CASE WHEN original_filename LIKE '%-sd-%' THEN 1 ELSE 0 END ASC")
            ->orderByDesc('id')
            ->get([
                'id',
                'team_id',
                'cs_user_id',
                'cs_phone',
                'export_date',
                'source_type',
                'original_filename',
                'unmatched_count',
                'ignored_chats_json',
                'analysis_source',
                'ai_model_used',
            ]);

        $bySlot = [];
        foreach ($rows as $exp) {
            $dateStr = $exp->export_date?->toDateString() ?? (string) $exp->export_date;
            $phoneSlot = $exp->cs_phone ?: '-';
            $slotKey = "{$exp->team_id}:{$exp->cs_user_id}:{$phoneSlot}:{$dateStr}";
            if (!isset($bySlot[$slotKey])) {
                $bySlot[$slotKey] = $exp;
            }
        }

        return collect(array_values($bySlot));
    }

    /**
     * Extract, search-filter, and deduplicate ignored chat entries while excluding chats that already have valid IDs.
     *
     * @param array<string, mixed> $filters
     * @param iterable<int, CsWaChatExport> $slotExports
     * @return array<int, array<string, mixed>>
     */
    protected function extractIgnoredChatsFromExports(
        User $actor,
        ?int $teamId,
        array $filters,
        iterable $slotExports,
        int $limit = 150
    ): array {
        $startDate = (string) ($filters['effective_start_date'] ?? $filters['start_date']);
        $endDate = (string) ($filters['effective_end_date'] ?? $filters['end_date']);
        $csFilter = (string) ($filters['cs_id'] ?? 'all');
        $csPhoneFilter = (string) ($filters['cs_phone'] ?? 'all');
        $trimmedSearch = trim((string) ($filters['search'] ?? ''));
        $searchLower = mb_strtolower($trimmedSearch);
        $searchDigits = preg_replace('/\D+/', '', $trimmedSearch) ?? '';
        $idPhoneDigits = (str_starts_with($searchDigits, '0') && strlen($searchDigits) >= 4)
            ? ('62' . ltrim($searchDigits, '0'))
            : '';

        // Lookup already-valid customer keys so resolved leads never appear under ignored chats
        $validLeadsQuery = $this->applyScope(
            CsWaChatLead::withoutGlobalScopes()
                ->whereBetween('export_date', [$startDate, $endDate])
                ->where('has_lead_code', true)
                ->whereNotNull('customer_phone')
                ->where('customer_phone', '!=', ''),
            $actor,
            $teamId,
            $csFilter
        );
        $this->applyCsPhoneFilter($validLeadsQuery, $csPhoneFilter);
        $validKeys = [];
        foreach ($validLeadsQuery->get(['export_date', 'customer_phone', 'cs_phone']) as $vLead) {
            $d = $vLead->export_date?->toDateString() ?? (string) $vLead->export_date;
            $validKeys["{$d}|{$vLead->customer_phone}|" . ($vLead->cs_phone ?? '')] = true;
        }

        $results = [];
        foreach ($slotExports as $exp) {
            $ignoredList = is_array($exp->ignored_chats_json) ? $exp->ignored_chats_json : [];
            if (empty($ignoredList)) {
                continue;
            }
            $expDateStr = $exp->export_date?->toDateString() ?? (string) $exp->export_date;
            $csName = $exp->cs?->name ?? 'CS';
            $teamName = $exp->team?->name ?? '-';

            foreach ($ignoredList as $idx => $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $chatDate = trim((string) ($entry['chat_date'] ?? '')) ?: $expDateStr;
                if ($chatDate < $startDate || $chatDate > $endDate) {
                    continue;
                }

                $custPhone = isset($entry['customer_phone']) && trim((string) $entry['customer_phone']) !== ''
                    ? trim((string) $entry['customer_phone'])
                    : null;
                $rowCsPhone = isset($entry['cs_phone']) && trim((string) $entry['cs_phone']) !== ''
                    ? trim((string) $entry['cs_phone'])
                    : ($exp->cs_phone ?: null);

                if ($custPhone !== null && isset($validKeys["{$chatDate}|{$custPhone}|" . ($rowCsPhone ?? '')])) {
                    continue;
                }

                $custName = isset($entry['customer_name']) ? trim((string) $entry['customer_name']) : null;
                $snippet = isset($entry['top_snippet']) ? trim((string) $entry['top_snippet']) : null;
                $reason = trim((string) ($entry['ignore_reason'] ?? 'Tidak ditemukan kode ID 4-10 digit yang valid pada pesan Customer.'));

                if ($trimmedSearch !== '') {
                    $haystack = mb_strtolower(implode(' ', array_filter([
                        $custPhone,
                        $entry['customer_phone_raw'] ?? null,
                        $custName,
                        $rowCsPhone,
                        $snippet,
                        $reason,
                        $csName,
                    ])));
                    $matchesText = str_contains($haystack, $searchLower);
                    $matchesDigits = $searchDigits !== '' && strlen($searchDigits) >= 3 && (
                        str_contains((string) $custPhone, $searchDigits)
                        || str_contains((string) $rowCsPhone, $searchDigits)
                    );
                    $matchesIdPhone = $idPhoneDigits !== '' && (
                        str_contains((string) $custPhone, $idPhoneDigits)
                        || str_contains((string) $rowCsPhone, $idPhoneDigits)
                    );
                    if (!$matchesText && !$matchesDigits && !$matchesIdPhone) {
                        continue;
                    }
                }

                $dedupKey = $custPhone !== null
                    ? "{$chatDate}|phone|{$custPhone}|" . ($rowCsPhone ?? '')
                    : "{$chatDate}|snippet|" . mb_strtolower((string) ($snippet ?: $custName ?: $idx)) . '|' . ($rowCsPhone ?? '');

                $results[$dedupKey] = [
                    'id' => "ign-{$exp->id}-{$idx}",
                    'export_id' => $exp->id,
                    'team_id' => $exp->team_id,
                    'cs_user_id' => $exp->cs_user_id,
                    'export_date' => $chatDate,
                    'chat_date' => $chatDate,
                    'lead_code' => null,
                    'has_lead_code' => false,
                    'is_ignored' => true,
                    'customer_phone' => $custPhone,
                    'customer_phone_raw' => $entry['customer_phone_raw'] ?? $custPhone,
                    'customer_name' => $custName !== '' ? $custName : null,
                    'cs_phone' => $rowCsPhone,
                    'first_message_time' => $entry['first_message_time'] ?? null,
                    'top_snippet' => $snippet !== '' ? $snippet : null,
                    'extraction_source' => $entry['extraction_source'] ?? 'ai',
                    'ignore_reason' => $reason,
                    'cs' => ['id' => $exp->cs_user_id, 'name' => $csName],
                    'team' => ['id' => $exp->team_id, 'name' => $teamName],
                ];
            }
        }

        $items = array_values($results);
        usort($items, static function (array $a, array $b): int {
            $dateCmp = strcmp((string) ($b['chat_date'] ?? ''), (string) ($a['chat_date'] ?? ''));
            if ($dateCmp !== 0) {
                return $dateCmp;
            }

            return strcmp((string) ($b['first_message_time'] ?? ''), (string) ($a['first_message_time'] ?? ''));
        });

        return array_slice($items, 0, max(1, $limit));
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
        return $this->buildWaSummaryFromFilters($actor, $teamId, [
            'cs_id' => $csFilter,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'effective_start_date' => $startDate,
            'effective_end_date' => $endDate,
            'id_status' => 'all',
            'search' => '',
            'cs_phone' => $csPhoneFilter,
            'source' => 'all',
        ]);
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

