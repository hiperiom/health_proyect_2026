<?php

namespace App\Http\Requests\MedicalRecord;

use App\Enums\ClinicalEpisodeStatus;
use App\Models\MedicalRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClinicalEpisodeStatusRequest extends FormRequest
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
            'status' => ['required', 'string', Rule::in(ClinicalEpisodeStatus::values())],
            'primary_diagnosis_code' => ['nullable', 'string', 'max:30'],
            'primary_diagnosis_name' => ['nullable', 'string', 'max:191'],
            'discharge_summary' => ['nullable', 'string', 'max:3000'],
        ];
    }
}
