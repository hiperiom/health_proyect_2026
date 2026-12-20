<?php

namespace App\Http\Requests\NursingCare;

use App\Models\NursingCareRecord;
use Illuminate\Foundation\Http\FormRequest;

class ToggleNursingTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $record = $this->route('nursingCareRecord');

        return $record instanceof NursingCareRecord && ($this->user()?->can('update', $record) ?? false);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'task_id' => ['required', 'string'],
        ];
    }
}
