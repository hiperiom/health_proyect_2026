<?php

namespace App\Http\Requests\MedicalRecord;

use App\Models\MedicalRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMedicalRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $record = $this->route('medicalRecord');

        return $record instanceof MedicalRecord
            && ($this->user()?->can('update', $record) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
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
            'status' => ['sometimes', 'string', Rule::in(['active', 'archived'])],
        ];
    }
}
