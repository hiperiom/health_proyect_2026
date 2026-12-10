<?php

namespace App\Http\Requests\MedicalRecord;

use App\Enums\ClinicalEpisodeType;
use App\Models\MedicalRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClinicalEpisodeRequest extends FormRequest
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
        $isEmergency = $this->input('episode_type') === ClinicalEpisodeType::Emergency->value;

        return [
            'episode_type' => ['required', 'string', Rule::in(ClinicalEpisodeType::values())],
            'triage_level' => [
                Rule::requiredIf($isEmergency),
                'nullable',
                'string',
                Rule::in(['I', 'II', 'III', 'IV', 'V']),
            ],
            'ambulatory_id' => ['nullable', 'integer', 'exists:ambulatories,id'],
            'medical_specialty_id' => ['nullable', 'integer', 'exists:medical_specialties,id'],
            'attending_doctor_id' => ['nullable', 'integer', 'exists:doctors,id'],
            'chief_complaint' => ['required', 'string', 'max:255'],
            'primary_diagnosis_code' => ['nullable', 'string', 'max:30'],
            'primary_diagnosis_name' => ['nullable', 'string', 'max:191'],
            'subjective' => ['nullable', 'string', 'max:3000'],
            'objective' => ['nullable', 'string', 'max:3000'],
            'assessment' => ['nullable', 'string', 'max:3000'],
            'plan' => ['nullable', 'string', 'max:3000'],
            'vitals' => ['nullable', 'array'],
            'vitals.blood_pressure' => ['nullable', 'string', 'max:25'],
            'vitals.heart_rate' => ['nullable', 'numeric', 'min:20', 'max:260'],
            'vitals.resp_rate' => ['nullable', 'numeric', 'min:4', 'max:80'],
            'vitals.temperature' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'vitals.spo2' => ['nullable', 'numeric', 'min:40', 'max:100'],
            'vitals.weight_kg' => ['nullable', 'numeric', 'min:0.5', 'max:400'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'triage_level.required' => 'El nivel de triaje (I–V) es obligatorio para episodios de emergencia.',
            'chief_complaint.required' => 'El motivo principal del episodio es obligatorio.',
        ];
    }
}
