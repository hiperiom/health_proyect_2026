<?php

declare(strict_types=1);

namespace App\Http\Requests\DoctorDashboard;

use App\Enums\AppointmentBookingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDoctorBookingStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewDoctorDashboard') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => [
                'required',
                'string',
                Rule::in([
                    AppointmentBookingStatus::Confirmed->value,
                    AppointmentBookingStatus::Preconsultation->value,
                    AppointmentBookingStatus::ReadyForConsultation->value,
                    AppointmentBookingStatus::InConsultation->value,
                    AppointmentBookingStatus::Completed->value,
                ]),
            ],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Debes indicar el estado al que deseas mover la cita.',
            'status.in' => 'El estado seleccionado no es válido desde el panel médico.',
            'notes.max' => 'Las notas no pueden superar los 500 caracteres.',
        ];
    }
}
