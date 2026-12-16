<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceAlertStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewDiscrepancyAlertRequest extends FormRequest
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
            'status' => ['required', 'string', Rule::in([
                AttendanceAlertStatus::Acknowledged->value,
                AttendanceAlertStatus::Resolved->value,
                AttendanceAlertStatus::Dismissed->value,
            ])],
            'review_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
