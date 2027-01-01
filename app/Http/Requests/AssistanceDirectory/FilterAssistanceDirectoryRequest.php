<?php

declare(strict_types=1);

namespace App\Http\Requests\AssistanceDirectory;

use Illuminate\Foundation\Http\FormRequest;

class FilterAssistanceDirectoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAssistanceDirectory') ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'ambulatory_id' => ['nullable', 'integer', 'min:1'],
            'medical_specialty_id' => ['nullable', 'integer', 'min:1'],
            'doctor_id' => ['nullable', 'integer', 'min:1'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
            'agenda_status' => ['nullable', 'string', 'in:all,with_agenda,with_free_slots,full,no_agenda'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:9,12,24,48'],
        ];
    }
}
