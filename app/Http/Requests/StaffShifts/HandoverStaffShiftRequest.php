<?php

namespace App\Http\Requests\StaffShifts;

use App\Models\StaffShift;
use App\Support\RichTextSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class HandoverStaffShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var StaffShift|null $shift */
        $shift = $this->route('staffShift');

        return $shift !== null && ($this->user()?->can('update', $shift) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $notes = $this->input('handover_notes');

        if (is_string($notes) && RichTextSanitizer::toPlainText($notes) === '') {
            $this->merge(['handover_notes' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'handed_over_to_shift_id' => ['nullable', 'integer', 'exists:staff_shifts,id'],
            'handover_notes' => ['required', 'string', 'min:5', 'max:8000'],
            'transfer_open_rounds' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $notes = $this->input('handover_notes');

                if (is_string($notes) && mb_strlen(RichTextSanitizer::toPlainText($notes)) < 5) {
                    $validator->errors()->add('handover_notes', 'La nota de entrega debe tener al menos 5 caracteres.');
                }
            },
        ];
    }
}
