<?php

namespace App\Http\Requests\Cs;

use App\Actions\Cs\ResolveCsTargetAction;
use App\Services\Concerns\InteractsWithNineRouter;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class AnalyzeWaChatTextRequest extends FormRequest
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
        $allowPrivate = (bool) config('services.nine_router.allow_private_urls', false);

        return [
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'cs_user_id' => ['required', 'integer', 'exists:users,id'],
            'export_date' => ['required_without_all:start_date,end_date', 'nullable', 'date'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'source_type' => ['required', 'in:wa_bridge,txt_upload,txt_paste'],
            'cs_phone' => ['nullable', 'string', 'max:30'],
            'raw_text' => ['nullable', 'string', 'max:500000'],
            'txt_file' => ['nullable', 'file', 'extensions:txt', 'max:5120'],
            'mode' => ['nullable', 'in:ai,local'],
            'model' => ['nullable', 'string', 'max:150'],
            'base_url' => [
                'nullable',
                'url:http,https',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail) use ($allowPrivate): void {
                    $error = InteractsWithNineRouter::validateExternalBaseUrl(
                        is_string($value) ? $value : null,
                        $allowPrivate
                    );
                    if ($error !== null) {
                        $fail($error);
                    }
                },
            ],
            'api_key' => ['nullable', 'string', 'max:500'],
        ];
    }
}
