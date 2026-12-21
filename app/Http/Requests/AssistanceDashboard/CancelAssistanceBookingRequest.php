<?php

declare(strict_types=1);

namespace App\Http\Requests\AssistanceDashboard;

use Illuminate\Foundation\Http\FormRequest;

class CancelAssistanceBookingRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Debe indicar el motivo de la cancelación.',
            'reason.min' => 'El motivo de la cancelación debe tener al menos 3 caracteres.',
            'reason.max' => 'El motivo de la cancelación no puede superar los 255 caracteres.',
        ];
    }
}
