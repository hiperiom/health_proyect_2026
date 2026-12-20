<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

class RevokeAttendanceDeviceRequest extends FormRequest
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
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
