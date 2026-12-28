<?php

namespace App\Http\Requests\EmergencyCare;

use App\Enums\EmergencyCareStatus;
use App\Enums\EmergencyEventType;
use App\Enums\EmergencyPatientMode;
use App\Enums\EmergencyTriageLevel;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Models\EmergencyCare;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreEmergencyCareRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('create', EmergencyCare::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('quick_email') && is_string($this->input('quick_email'))) {
            $this->merge(['quick_email' => Str::lower(trim((string) $this->input('quick_email')))]);
        }

        foreach ([
            'quick_first_name',
            'quick_last_name',
            'quick_dni',
            'quick_phone_mobile',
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

        if ($this->has('patient_user_id') && $this->input('patient_user_id') === '') {
            $this->merge(['patient_user_id' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $mode = (string) $this->input('patient_mode', EmergencyPatientMode::Unidentified->value);
        $currentYear = (int) date('Y');

        $rules = [
            'patient_mode' => ['required', 'string', Rule::in(EmergencyPatientMode::values())],
            'event_type' => ['required', 'string', Rule::in(EmergencyEventType::values())],
            'triage_level' => ['required', 'string', Rule::in(EmergencyTriageLevel::values())],
            'status' => ['nullable', 'string', Rule::in(EmergencyCareStatus::values())],
            'arrived_at' => ['nullable', 'date'],
            'ambulatory_id' => ['nullable', 'integer', 'exists:ambulatories,id'],
            'incident_location' => ['nullable', 'string', 'max:255'],
            'chief_complaint' => ['required', 'string', 'max:1000'],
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

        if ($mode === EmergencyPatientMode::Existing->value) {
            $rules['patient_user_id'] = ['required', 'integer', 'exists:users,id'];
        } elseif ($mode === EmergencyPatientMode::QuickRegister->value) {
            $rules['quick_first_name'] = ['required', 'string', 'max:100'];
            $rules['quick_last_name'] = ['required', 'string', 'max:100'];
            $rules['quick_nacionality'] = ['required', 'string', Rule::in(Nacionality::values())];
            $rules['quick_dni'] = ['required', 'string', 'max:50', 'regex:/^\d+$/', Rule::unique('users_profiles', 'dni')];
            $rules['quick_email'] = ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')];
            $rules['quick_birth_date'] = ['required', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:'.$currentYear.'-12-31'];
            $rules['quick_gender'] = ['required', 'string', Rule::in(Gender::values())];
            $rules['quick_phone_mobile'] = ['required', 'string', 'max:30'];
        } else {
            $rules['unidentified_alias'] = ['required', 'string', 'max:150'];
            $rules['unidentified_notes'] = ['nullable', 'string', 'max:2000'];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $doctors = array_filter((array) $this->input('doctor_ids', []));
            $nurses = array_filter((array) $this->input('nurse_ids', []));

            if ($doctors === [] && $nurses === []) {
                $validator->errors()->add(
                    'doctor_ids',
                    'Debes asignar al menos un médico especialista o un profesional de enfermería.'
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'patient_user_id.required' => 'Busca y selecciona el paciente registrado.',
            'quick_first_name.required' => 'Ingresa los nombres del paciente.',
            'quick_last_name.required' => 'Ingresa los apellidos del paciente.',
            'quick_dni.required' => 'Ingresa la cédula o documento del paciente.',
            'quick_dni.regex' => 'El número de documento debe contener solo dígitos.',
            'quick_dni.unique' => 'Este documento ya está registrado; búscalo como paciente existente.',
            'quick_email.required' => 'Ingresa el correo electrónico del paciente.',
            'quick_email.unique' => 'Este correo ya está registrado; búscalo como paciente existente.',
            'quick_birth_date.required' => 'Selecciona la fecha de nacimiento.',
            'quick_gender.required' => 'Selecciona el género.',
            'quick_phone_mobile.required' => 'Ingresa el teléfono móvil.',
            'unidentified_alias.required' => 'Indica una descripción o alias temporal (ej. NN Masculino aprox. 30 años).',
            'event_type.required' => 'Selecciona el tipo de emergencia.',
            'triage_level.required' => 'Selecciona el nivel de triaje.',
            'chief_complaint.required' => 'Describe el motivo principal de la atención de emergencia.',
        ];
    }
}
