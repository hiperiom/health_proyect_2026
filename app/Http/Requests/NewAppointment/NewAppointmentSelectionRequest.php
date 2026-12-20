<?php

namespace App\Http\Requests\NewAppointment;

use App\Enums\AppointmentModality;
use App\Models\AppointmentBooking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NewAppointmentSelectionRequest extends FormRequest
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
            'health_center_id' => ['nullable', 'integer', 'min:1'],
            'ambulatory_id' => ['nullable', 'integer', 'min:1'],
            'medical_specialty_id' => ['nullable', 'integer', 'min:1'],
            'doctor_id' => ['nullable', 'integer', 'min:1'],
            'appointment_type' => ['nullable', 'string', Rule::in(AppointmentModality::values())],
            'appointment_modality' => ['nullable', 'string', Rule::in(AppointmentModality::values())],
            'beneficiary_user_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
