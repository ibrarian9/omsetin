<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\TeamUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class ActivityLogger
{
    public function log(string $category, string $action, string $description, array $options = []): void
    {
        try {
            $request = $options['request'] ?? (app()->bound('request') ? request() : null);
            $user = array_key_exists('user', $options) ? $options['user'] : auth()->user();

            $subject = $options['subject'] ?? null;
            $subjectType = $options['subject_type'] ?? ($subject instanceof Model ? class_basename($subject) : null);
            $subjectId = $options['subject_id'] ?? ($subject instanceof Model ? $subject->getKey() : null);
            $subjectLabel = $options['subject_label'] ?? null;

            $changes = array_filter([
                'before' => $options['before'] ?? null,
                'after' => $options['after'] ?? null,
                'meta' => $options['meta'] ?? null,
            ], fn ($v) => $v !== null);

            $teamIds = $this->resolveTargetTeamIds($options['team_id'] ?? null, $user);

            $ipAddress = $request instanceof Request ? $request->ip() : null;
            $userAgent = $request instanceof Request ? Str::limit((string) $request->userAgent(), 255, '') : null;

            foreach ($teamIds as $resolvedTeamId) {
                ActivityLog::create([
                    'team_id' => $resolvedTeamId,
                    'user_id' => $user?->id,
                    'actor_name' => $options['actor_name'] ?? $user?->name ?? 'Tamu / Sistem',
                    'actor_email' => $options['actor_email'] ?? $user?->email,
                    'actor_role' => $options['actor_role'] ?? $this->resolveActorRoleLabel($user, $resolvedTeamId),
                    'category' => $category,
                    'action' => $action,
                    'subject_type' => $subjectType,
                    'subject_id' => $subjectId,
                    'subject_label' => $subjectLabel ? Str::limit((string) $subjectLabel, 180, '') : null,
                    'description' => $description,
                    'changes_json' => ! empty($changes) ? $changes : null,
                    'ip_address' => $ipAddress,
                    'user_agent' => $userAgent ?: null,
                    'created_at' => now(),
                ]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Resolve which team_id(s) an activity row belongs to so per-team audit logs are complete.
     *
     * @return array<int|null>
     */
    protected function resolveTargetTeamIds(mixed $explicitTeamId, ?User $user): array
    {
        if ($explicitTeamId !== null && $explicitTeamId !== '' && $explicitTeamId !== 'all') {
            return [(int) $explicitTeamId];
        }

        if ($user) {
            $activeTeamIds = $user->teamUsers()
                ->where('is_active', true)
                ->pluck('team_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (! empty($activeTeamIds)) {
                return $activeTeamIds;
            }

            $sessionTeam = session('active_team_id');
            if ($sessionTeam && $sessionTeam !== 'all' && is_numeric($sessionTeam)) {
                return [(int) $sessionTeam];
            }
        }

        return [null];
    }

    public function resolveActorRoleLabel(?User $user, ?int $teamId = null): string
    {
        if (! $user) {
            return 'Pengunjung';
        }
        if ($user->global_role === 'owner') {
            return 'Owner';
        }
        if ($user->global_role === 'accounting') {
            return 'Akuntansi Pusat';
        }

        $membershipQuery = TeamUser::where('user_id', $user->id)->where('is_active', true);
        if ($teamId) {
            $membershipQuery->where('team_id', $teamId);
        }
        $pivot = $membershipQuery->first();

        if (! $pivot) {
            return 'Anggota';
        }
        if ($pivot->team_role === 'leader') {
            return 'Dealer';
        }
        if ($pivot->is_finance || $pivot->team_role === 'finance') {
            return 'Finance Tim';
        }
        if ($pivot->is_advertiser || $pivot->team_role === 'advertiser') {
            if ($pivot->is_junior_dealer) {
                return $pivot->is_cs ? 'JD • CS Mandiri' : 'JD • Modal Sendiri';
            }

            return $pivot->is_cs ? 'Adv • CS Mandiri' : 'Advertiser';
        }
        if ($pivot->is_cs || $pivot->team_role === 'cs') {
            return 'CS';
        }

        return 'Anggota Tim';
    }
}

