<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

class AppendCorrectionNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageStaffAttendance') ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'notes' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'notes.required' => 'Describe el motivo de la corrección o aclaratoria auditada.',
            'notes.min' => 'La nota de corrección debe tener al menos :min caracteres.',
        ];
    }
}
