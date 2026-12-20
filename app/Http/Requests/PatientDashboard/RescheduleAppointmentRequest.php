<?php

namespace App\Http\Requests\PatientDashboard;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewPatientDashboard') ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'appointment_date' => ['required', 'date', 'after:today'],
            'appointment_slot_id' => ['nullable', 'integer', 'exists:appointment_slots,id'],
        ];
    }
}
