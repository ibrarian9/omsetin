<?php

namespace App\Http\Requests\Cs;

use App\Actions\Cs\ResolveCsTargetAction;
use Illuminate\Foundation\Http\FormRequest;

class SyncWaLeadsToReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (!$user) {
            return false;
        }

        $teamId = (int) $this->input('team_id');
        $csUserId = (int) $this->input('cs_user_id', $user->id);

        return app(ResolveCsTargetAction::class)->canAccessTarget($user, $teamId, $csUserId);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'cs_user_id' => ['required', 'integer', 'exists:users,id'],
            'report_date' => ['required', 'date'],
            'count_mode' => ['nullable', 'in:matched_only,all_chats'],
        ];
    }
}

