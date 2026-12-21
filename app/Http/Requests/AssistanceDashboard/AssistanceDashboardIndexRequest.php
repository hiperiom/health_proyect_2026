<?php

declare(strict_types=1);

namespace App\Http\Requests\AssistanceDashboard;

use App\Services\AssistanceDashboard\AssistanceDashboardService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssistanceDashboardIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAssistanceDashboard') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'stage' => ['nullable', 'string', Rule::in(AssistanceDashboardService::VALID_STAGES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.date_format' => 'La fecha seleccionada debe tener el formato AAAA-MM-DD.',
            'stage.in' => 'El filtro de etapa seleccionado no es válido.',
        ];
    }
}
