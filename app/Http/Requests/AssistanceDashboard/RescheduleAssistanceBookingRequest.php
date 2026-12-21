<?php

declare(strict_types=1);

namespace App\Http\Requests\AssistanceDashboard;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleAssistanceBookingRequest extends FormRequest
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
            'appointment_date' => ['required', 'date_format:Y-m-d'],
            'appointment_slot_id' => ['nullable', 'integer', 'exists:appointment_slots,id'],
            'appointment_time' => ['nullable', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ambulatory_id.required' => 'Debe seleccionar una sucursal.',
            'ambulatory_id.exists' => 'La sucursal seleccionada no existe.',
            'doctor_id.required' => 'Debe seleccionar un médico.',
            'doctor_id.exists' => 'El médico seleccionado no existe.',
            'appointment_date.required' => 'Debe seleccionar una fecha.',
            'appointment_date.date_format' => 'La fecha debe tener el formato AAAA-MM-DD.',
            'appointment_slot_id.exists' => 'El horario seleccionado no existe.',
            'appointment_time.date_format' => 'La hora debe tener el formato HH:MM.',
        ];
    }
}
