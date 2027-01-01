<?php

declare(strict_types=1);

namespace App\Http\Requests\DoctorDashboard;

use Illuminate\Foundation\Http\FormRequest;

class DoctorDashboardIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewDoctorDashboard') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.date_format' => 'La fecha seleccionada debe tener el formato AAAA-MM-DD.',
        ];
    }
}
