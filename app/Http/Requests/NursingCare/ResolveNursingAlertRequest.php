<?php

namespace App\Http\Requests\NursingCare;

use App\Models\NursingCareRecord;
use Illuminate\Foundation\Http\FormRequest;

class ResolveNursingAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', NursingCareRecord::class) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'resolution_note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
