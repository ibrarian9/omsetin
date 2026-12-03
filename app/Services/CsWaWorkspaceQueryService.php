<?php

namespace App\Services;

use App\Models\CsWaChatExport;
use App\Models\CsWaChatLead;
use App\Models\CsWhatsappSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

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
        string $csPhoneFilter = 'all'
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

        $trimmedSearch = trim($search);
        if ($trimmedSearch !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $trimmedSearch) . '%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('lead_code', 'like', $like)
                    ->orWhere('customer_phone', 'like', $like)
                    ->orWhere('customer_name', 'like', $like)
                    ->orWhere('cs_phone', 'like', $like);
            });
        }

        return $query;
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
        string $csPhoneFilter = 'all'
    ): Builder {
        return $this->buildLeadsBaseQuery($actor, $teamId, $csFilter, $startDate, $endDate, $idStatus, $search, $csPhoneFilter)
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

