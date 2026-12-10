<?php

namespace App\Http\Requests\MedicalRecord;

use App\Models\MedicalRecord;
use Illuminate\Foundation\Http\FormRequest;

class StoreEmergencySpecialistReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        $record = $this->route('medicalRecord');

        return $record instanceof MedicalRecord
            && ($this->user()?->can('create', MedicalRecord::class) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'medical_specialty_id' => ['required', 'integer', 'exists:medical_specialties,id'],
            'doctor_id' => ['nullable', 'integer', 'exists:doctors,id'],
            'ambulatory_id' => ['nullable', 'integer', 'exists:ambulatories,id'],
            'appointment_date' => ['required', 'date', 'after_or_equal:today'],
            'appointment_time' => ['required', 'string', 'max:10'],
            'consultation_reason' => ['required', 'string', 'max:500'],
            'clinical_notes' => ['nullable', 'string', 'max:2000'],
            'mark_episode_referred' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'medical_specialty_id.required' => 'Debes seleccionar la especialidad médica destino.',
            'appointment_date.required' => 'Selecciona la fecha de la cita con el especialista.',
            'appointment_time.required' => 'Selecciona la hora de la cita.',
            'consultation_reason.required' => 'Indica el motivo clínico de la referencia al especialista.',
        ];
    }
}
