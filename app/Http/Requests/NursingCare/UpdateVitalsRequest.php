<?php

namespace App\Http\Requests\NursingCare;

use App\Models\NursingCareRecord;
use Illuminate\Foundation\Http\FormRequest;

class UpdateVitalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', NursingCareRecord::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'bp' => ['required', 'string', 'max:20'],
            'hr' => ['required', 'integer', 'min:30', 'max:240'],
            'temp' => ['required', 'numeric', 'min:32', 'max:43'],
            'spo2' => ['nullable', 'integer', 'min:50', 'max:100'],
            'glucose' => ['nullable', 'integer', 'min:20', 'max:700'],
            'ketones' => ['nullable', 'string', 'max:30'],
            'insulin' => ['nullable', 'string', 'max:60'],
        ];
    }
}
