<?php

declare(strict_types=1);

namespace App\Http\Requests\AssistanceDashboard;

use Illuminate\Foundation\Http\FormRequest;

class UpdateArrivalOrderRequest extends FormRequest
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
            'arrival_order' => ['nullable', 'integer', 'min:1', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'arrival_order.integer' => 'El turno debe ser un número entero.',
            'arrival_order.min' => 'El turno debe ser al menos 1.',
            'arrival_order.max' => 'El turno excede el máximo permitido.',
        ];
    }
}
