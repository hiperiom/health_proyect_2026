<?php

namespace App\Http\Requests\NewAppointment;

use App\Enums\AppointmentModality;
use App\Models\AppointmentBooking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AppointmentAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', AppointmentBooking::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'medical_specialty_id' => ['nullable', 'integer', 'exists:medical_specialties,id'],
            'month' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'appointment_modality' => ['nullable', 'string', Rule::in(AppointmentModality::values())],
        ];
    }
}
