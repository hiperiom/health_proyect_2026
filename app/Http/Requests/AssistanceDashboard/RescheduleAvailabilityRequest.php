<?php

declare(strict_types=1);

namespace App\Http\Requests\AssistanceDashboard;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleAvailabilityRequest extends FormRequest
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
            'ambulatory_id' => ['required', 'integer', 'exists:ambulatories,id'],
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'month' => ['nullable', 'date_format:Y-m'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ambulatory_id.required' => 'Debe seleccionar una sucursal.',
            'doctor_id.required' => 'Debe seleccionar un médico.',
            'month.date_format' => 'El mes debe tener el formato AAAA-MM.',
        ];
    }
}
