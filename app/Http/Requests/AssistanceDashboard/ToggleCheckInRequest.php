<?php

declare(strict_types=1);

namespace App\Http\Requests\AssistanceDashboard;

use Illuminate\Foundation\Http\FormRequest;

class ToggleCheckInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAssistanceDashboard') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'checked_in' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'checked_in.required' => 'Debe indicar si el paciente está chequeado.',
            'checked_in.boolean' => 'El valor de chequeo no es válido.',
        ];
    }
}
