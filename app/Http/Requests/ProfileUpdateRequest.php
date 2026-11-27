<?php

namespace App\Http\Requests;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:150',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $normalized = strtolower(trim((string) $value));
                    $exists = User::whereRaw('LOWER(email) = ?', [$normalized])
                        ->where('id', '!=', $this->user()->id)
                        ->exists();

                    if ($exists) {
                        $fail('Email ini sudah digunakan oleh akun lain.');
                    }
                },
            ],
        ];
    }
}
