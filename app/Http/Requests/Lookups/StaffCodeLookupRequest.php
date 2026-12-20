<?php

namespace App\Http\Requests\Lookups;

use App\Models\AssistanceStaff;
use Illuminate\Foundation\Http\FormRequest;

class StaffCodeLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', AssistanceStaff::class) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'employee_code' => ['required', 'string', 'max:60'],
            'ignore_staff_id' => ['nullable', 'integer'],
        ];
    }
}
