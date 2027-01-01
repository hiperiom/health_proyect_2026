<?php

declare(strict_types=1);

namespace App\Http\Requests\AssistanceDirectory;

use Illuminate\Foundation\Http\FormRequest;

class ShowDoctorDailyTurnsRequest extends FormRequest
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
            'medical_specialty_id' => ['required', 'integer', 'min:1'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
