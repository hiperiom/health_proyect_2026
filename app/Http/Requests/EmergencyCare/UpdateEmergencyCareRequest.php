<?php

namespace App\Http\Requests\EmergencyCare;

use App\Enums\EmergencyCareStatus;
use App\Enums\EmergencyEventType;
use App\Enums\EmergencyTriageLevel;
use App\Models\EmergencyCare;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateEmergencyCareRequest extends FormRequest
{
    public function authorize(): bool
    {
        $emergencyCare = $this->route('emergencyCare');

        return $this->user() !== null
            && $emergencyCare instanceof EmergencyCare
            && $this->user()->can('update', $emergencyCare);
    }

    protected function prepareForValidation(): void
    {
        foreach ([
            'unidentified_alias',
            'unidentified_notes',
            'incident_location',
            'chief_complaint',
            'procedures_applied',
            'clinical_notes',
            'outcome_notes',
        ] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim((string) $this->input($field));
                $this->merge([$field => $trimmed === '' ? null : $trimmed]);
            }
        }

        if ($this->has('ambulatory_id') && $this->input('ambulatory_id') === '') {
            $this->merge(['ambulatory_id' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'event_type' => ['required', 'string', Rule::in(EmergencyEventType::values())],
            'triage_level' => ['required', 'string', Rule::in(EmergencyTriageLevel::values())],
            'status' => ['required', 'string', Rule::in(EmergencyCareStatus::values())],
            'arrived_at' => ['nullable', 'date'],
            'ambulatory_id' => ['nullable', 'integer', 'exists:ambulatories,id'],
            'incident_location' => ['nullable', 'string', 'max:255'],
            'chief_complaint' => ['required', 'string', 'max:1000'],
            'unidentified_alias' => ['nullable', 'string', 'max:150'],
            'unidentified_notes' => ['nullable', 'string', 'max:2000'],
            'initial_vitals' => ['nullable', 'array'],
            'initial_vitals.blood_pressure' => ['nullable', 'string', 'max:20'],
            'initial_vitals.heart_rate' => ['nullable', 'numeric', 'min:0', 'max:350'],
            'initial_vitals.respiratory_rate' => ['nullable', 'numeric', 'min:0', 'max:120'],
            'initial_vitals.temperature' => ['nullable', 'numeric', 'min:25', 'max:45'],
            'initial_vitals.spo2' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'initial_vitals.glucose' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'procedures_applied' => ['nullable', 'string', 'max:3000'],
            'clinical_notes' => ['nullable', 'string', 'max:3000'],
            'outcome_notes' => ['nullable', 'string', 'max:2000'],
            'doctor_ids' => ['nullable', 'array'],
            'doctor_ids.*' => ['integer', 'distinct', 'exists:doctors,id'],
            'nurse_ids' => ['nullable', 'array'],
            'nurse_ids.*' => ['integer', 'distinct', 'exists:nurses,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $doctors = array_filter((array) $this->input('doctor_ids', []));
            $nurses = array_filter((array) $this->input('nurse_ids', []));

            if ($doctors === [] && $nurses === []) {
                $validator->errors()->add(
                    'doctor_ids',
                    'Debes mantener al menos un médico especialista o un profesional de enfermería asignado.'
                );
            }
        });
    }
}
