<?php

namespace App\Http\Requests\DoctorDirectory;

use Illuminate\Foundation\Http\FormRequest;

class FilterDoctorDirectoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewDoctorDirectory') ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'health_center_id' => ['nullable', 'integer', 'min:1'],
            'ambulatory_id' => ['nullable', 'integer', 'min:1'],
            'medical_specialty_id' => ['nullable', 'integer', 'min:1'],
            'doctor_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'availability' => ['nullable', 'string', 'in:all,available,unavailable'],
            'shift' => ['nullable', 'string', 'in:all,morning,afternoon,full_day'],
            'modality' => ['nullable', 'string', 'in:all,in_person,video,laboratory'],
            'min_rating' => ['nullable', 'numeric', 'in:0,3,3.5,4,4.5'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:9,12,24,48'],
        ];
    }
}
