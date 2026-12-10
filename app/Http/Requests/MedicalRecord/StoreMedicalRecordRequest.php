<?php

namespace App\Http\Requests\MedicalRecord;

use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Models\MedicalRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMedicalRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', MedicalRecord::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isNewPatient = $this->input('patient_mode') === 'new';

        return [
            'patient_mode' => ['required', 'string', Rule::in(['existing', 'new'])],
            'patient_user_id' => [
                Rule::requiredIf(! $isNewPatient),
                'nullable',
                'integer',
                'exists:users,id',
                Rule::unique('medical_records', 'patient_user_id'),
            ],

            // Quick patient creation fields when patient_mode === 'new'
            'first_name' => [Rule::requiredIf($isNewPatient), 'nullable', 'string', 'max:100'],
            'last_name' => [Rule::requiredIf($isNewPatient), 'nullable', 'string', 'max:100'],
            'email' => [
                Rule::requiredIf($isNewPatient),
                'nullable',
                'email',
                'max:191',
                Rule::unique('users', 'email'),
            ],
            'nacionality' => [Rule::requiredIf($isNewPatient), 'nullable', Rule::in(Nacionality::values())],
            'dni' => [Rule::requiredIf($isNewPatient), 'nullable', 'string', 'max:30'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', Rule::in(Gender::values())],
            'phone_mobile' => ['nullable', 'string', 'max:40'],

            // IPS clinical summary fields
            'blood_type' => ['nullable', 'string', Rule::in(['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'Desconocido'])],
            'allergies' => ['nullable', 'array'],
            'allergies.*' => ['string', 'max:120'],
            'chronic_medications' => ['nullable', 'array'],
            'chronic_medications.*' => ['string', 'max:160'],
            'medical_history' => ['nullable', 'string', 'max:3000'],
            'surgical_history' => ['nullable', 'string', 'max:3000'],
            'family_history' => ['nullable', 'string', 'max:3000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:140'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'patient_user_id.required' => 'Debes seleccionar un paciente existente o elegir registro rápido.',
            'patient_user_id.unique' => 'Este paciente ya posee una Historia Médica Electrónica registrada.',
            'email.unique' => 'Ya existe un usuario registrado con ese correo electrónico. Búscalo como paciente existente.',
            'first_name.required' => 'El nombre del paciente es obligatorio.',
            'last_name.required' => 'El apellido del paciente es obligatorio.',
            'dni.required' => 'La cédula o documento de identidad es obligatorio.',
        ];
    }
}
