<?php

namespace App\Http\Requests\StaffShifts;

use App\Models\StaffShift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStaffShiftStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staffShift = $this->route('staffShift');

        return $staffShift instanceof StaffShift && ($this->user()?->can('update', $staffShift) ?? false);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['scheduled', 'active', 'handover', 'completed', 'absent'])],
        ];
    }
}
