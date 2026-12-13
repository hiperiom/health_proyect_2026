<?php

namespace App\Http\Requests\Settings;

use App\Enums\ClinicalThemePreset;
use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateThemeSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        $activeRole = $user->activeRole ?? $user->primaryRole();

        return $activeRole?->slug === Role::SUPERUSER_SLUG;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'preset' => ['required', 'string', Rule::in(ClinicalThemePreset::values())],
            'custom' => ['nullable', 'array', 'required_if:preset,custom'],
            'custom.primary' => ['nullable', 'required_if:preset,custom', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'custom.background' => ['nullable', 'required_if:preset,custom', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'custom.surface' => ['nullable', 'required_if:preset,custom', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'custom.text' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }
}
