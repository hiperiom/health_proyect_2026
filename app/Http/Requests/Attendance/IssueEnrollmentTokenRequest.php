<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IssueEnrollmentTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageStaffAttendance') ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'staff_role_slug' => ['required', 'string', Rule::in(['doctor', 'enfermeria', 'asistencial', 'administrador', 'superusuario'])],
            'service_area' => ['nullable', 'string', 'max:120'],
            'ttl_minutes' => ['nullable', 'integer', 'min:5', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Selecciona el colaborador a enrolar.',
            'user_id.exists' => 'El colaborador seleccionado no existe.',
            'staff_role_slug.required' => 'Indica el rol clínico u operativo del colaborador.',
            'staff_role_slug.in' => 'El rol seleccionado no es válido para control de asistencia.',
        ];
    }
}
