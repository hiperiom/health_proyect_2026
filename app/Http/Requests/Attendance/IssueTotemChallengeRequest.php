<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

class IssueTotemChallengeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewStaffAttendance') ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'totem_code' => ['required', 'string', 'min:2', 'max:60'],
            'service_area' => ['required', 'string', 'min:2', 'max:120'],
            'health_center_id' => ['nullable', 'integer', 'exists:health_centers,id'],
            'ambulatory_id' => ['nullable', 'integer', 'exists:ambulatories,id'],
            'ttl_seconds' => ['nullable', 'integer', 'min:20', 'max:120'],
        ];
    }
}
