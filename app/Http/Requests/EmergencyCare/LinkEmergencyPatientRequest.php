<?php

namespace App\Http\Requests\EmergencyCare;

use App\Enums\EmergencyPatientMode;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Models\EmergencyCare;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LinkEmergencyPatientRequest extends FormRequest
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
        if ($this->has('quick_email') && is_string($this->input('quick_email'))) {
            $this->merge(['quick_email' => Str::lower(trim((string) $this->input('quick_email')))]);
        }

        foreach (['quick_first_name', 'quick_last_name', 'quick_dni', 'quick_phone_mobile'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $this->merge([$field => trim((string) $this->input($field))]);
            }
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
        $mode = (string) $this->input('patient_mode', EmergencyPatientMode::Existing->value);
        $currentYear = (int) date('Y');

        $rules = [
            'patient_mode' => [
                'required',
                'string',
                Rule::in([
                    EmergencyPatientMode::Existing->value,
                    EmergencyPatientMode::QuickRegister->value,
                ]),
            ],
        ];

        if ($mode === EmergencyPatientMode::Existing->value) {
            $rules['patient_user_id'] = ['required', 'integer', 'exists:users,id'];
        } else {
            $rules['quick_first_name'] = ['required', 'string', 'max:100'];
            $rules['quick_last_name'] = ['required', 'string', 'max:100'];
            $rules['quick_nacionality'] = ['required', 'string', Rule::in(Nacionality::values())];
            $rules['quick_dni'] = ['required', 'string', 'max:50', 'regex:/^\d+$/', Rule::unique('users_profiles', 'dni')];
            $rules['quick_email'] = ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')];
            $rules['quick_birth_date'] = ['required', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:'.$currentYear.'-12-31'];
            $rules['quick_gender'] = ['required', 'string', Rule::in(Gender::values())];
            $rules['quick_phone_mobile'] = ['required', 'string', 'max:30'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'patient_user_id.required' => 'Busca y selecciona el paciente a vincular.',
            'quick_first_name.required' => 'Ingresa los nombres del paciente.',
            'quick_last_name.required' => 'Ingresa los apellidos del paciente.',
            'quick_dni.required' => 'Ingresa el documento de identidad.',
            'quick_dni.regex' => 'El documento debe contener solo dígitos.',
            'quick_dni.unique' => 'Este documento ya está registrado; búscalo como paciente existente.',
            'quick_email.required' => 'Ingresa el correo electrónico.',
            'quick_email.unique' => 'Este correo ya está registrado; búscalo como paciente existente.',
            'quick_birth_date.required' => 'Selecciona la fecha de nacimiento.',
            'quick_gender.required' => 'Selecciona el género.',
            'quick_phone_mobile.required' => 'Ingresa el teléfono móvil.',
        ];
    }
}
