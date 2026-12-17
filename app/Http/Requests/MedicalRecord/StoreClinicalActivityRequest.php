<?php

namespace App\Http\Requests\MedicalRecord;

use App\Enums\ClinicalActivityType;
use App\Models\MedicalRecord;
use App\Support\RichTextSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClinicalActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $record = $this->route('medicalRecord');

        return $record instanceof MedicalRecord
            && ($this->user()?->can('create', MedicalRecord::class) ?? false);
    }

    protected function prepareForValidation(): void
    {
        foreach (['subjective', 'objective', 'assessment', 'plan', 'lab_result_summary'] as $field) {
            $value = $this->input($field);

            if (is_string($value) && RichTextSanitizer::sanitize($value) === null) {
                $this->merge([$field => null]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isLab = $this->input('activity_type') === ClinicalActivityType::LabExam->value;

        return [
            'activity_type' => [
                'required',
                'string',
                Rule::in([
                    ClinicalActivityType::PlannedConsultation->value,
                    ClinicalActivityType::EpisodeFollowup->value,
                    ClinicalActivityType::EmergencyAttention->value,
                    ClinicalActivityType::LabExam->value,
                ]),
            ],
            'clinical_episode_id' => ['nullable', 'integer', 'exists:clinical_episodes,id'],
            'title' => ['required', 'string', 'max:191'],
            'medical_specialty_id' => ['nullable', 'integer', 'exists:medical_specialties,id'],
            'doctor_id' => ['nullable', 'integer', 'exists:doctors,id'],
            'ambulatory_id' => ['nullable', 'integer', 'exists:ambulatories,id'],
            'subjective' => ['nullable', 'string', 'max:8000'],
            'objective' => ['nullable', 'string', 'max:8000'],
            'assessment' => ['nullable', 'string', 'max:8000'],
            'plan' => ['nullable', 'string', 'max:8000'],
            'vitals' => ['nullable', 'array'],
            'vitals.blood_pressure' => ['nullable', 'string', 'max:25'],
            'vitals.heart_rate' => ['nullable', 'numeric', 'min:20', 'max:260'],
            'vitals.resp_rate' => ['nullable', 'numeric', 'min:4', 'max:80'],
            'vitals.temperature' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'vitals.spo2' => ['nullable', 'numeric', 'min:40', 'max:100'],
            'vitals.weight_kg' => ['nullable', 'numeric', 'min:0.5', 'max:400'],
            'diagnosis_code' => ['nullable', 'string', 'max:30'],
            'diagnosis_name' => ['nullable', 'string', 'max:191'],
            'lab_test_name' => [Rule::requiredIf($isLab), 'nullable', 'string', 'max:160'],
            'lab_result_summary' => [Rule::requiredIf($isLab), 'nullable', 'string', 'max:8000'],
            'lab_reference_range' => ['nullable', 'string', 'max:120'],
            'lab_flag' => ['nullable', 'string', Rule::in(['normal', 'abnormal', 'critical'])],
            'occurred_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'El título o motivo de la actividad es obligatorio.',
            'lab_test_name.required' => 'Indica el nombre del examen de laboratorio.',
            'lab_result_summary.required' => 'Registra el resumen o resultado del examen.',
        ];
    }
}
