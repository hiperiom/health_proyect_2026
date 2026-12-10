<?php

namespace App\Http\Requests\StaffShifts;

use App\Models\StaffShift;
use Illuminate\Foundation\Http\FormRequest;

class HandoverStaffShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var StaffShift|null $shift */
        $shift = $this->route('staffShift');

        return $shift !== null && ($this->user()?->can('update', $shift) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'handed_over_to_shift_id' => ['nullable', 'integer', 'exists:staff_shifts,id'],
            'handover_notes' => ['required', 'string', 'min:5', 'max:2000'],
            'transfer_open_rounds' => ['nullable', 'boolean'],
        ];
    }
}
