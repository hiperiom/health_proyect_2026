<?php

namespace App\Http\Requests\StaffShifts;

use App\Models\StaffShift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStaffShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', StaffShift::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'shift_date' => ['required', 'date'],
            'shift_type' => ['required', Rule::in(['morning', 'afternoon', 'night', '24h'])],
            'start_time' => ['required', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'end_time' => ['required', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'service_area' => ['required', 'string', 'max:120'],
            'staff_name' => ['required', 'string', 'max:160'],
            'staff_category' => ['required', Rule::in(['doctor', 'nurse', 'assistance'])],
            'role_label' => ['nullable', 'string', 'max:120'],
            'assigned_beds' => ['nullable'],
            'status' => ['nullable', Rule::in(['scheduled', 'active', 'handover', 'completed', 'absent'])],
            'is_on_call' => ['nullable', 'boolean'],
            'handover_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
