<?php

namespace App\Http\Requests\NonWorkingDays;

use App\Enums\NonWorkingDayType;
use App\Models\NonWorkingDay;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateNonWorkingDayRequest extends FormRequest
{
    public function authorize(): bool
    {
        $nonWorkingDay = $this->route('nonWorkingDay');

        return $nonWorkingDay instanceof NonWorkingDay
            && ($this->user()?->can('update', $nonWorkingDay) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['title', 'notes'] as $textField) {
            if ($this->has($textField) && is_string($this->input($textField))) {
                $merge[$textField] = trim($this->input($textField));
            }
        }

        foreach (['medical_specialty_id', 'doctor_id', 'notes'] as $nullable) {
            if ($this->has($nullable) && trim((string) $this->input($nullable)) === '') {
                $merge[$nullable] = null;
            }
        }

        foreach (['is_recurring', 'clear_existing_slots'] as $boolField) {
            if ($this->has($boolField) && is_string($this->input($boolField))) {
                $parsed = filter_var($this->input($boolField), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsed !== null) {
                    $merge[$boolField] = $parsed;
                }
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'title' => ['required', 'string', 'max:150'],
            'type' => ['required', 'string', Rule::in(array_map(fn (NonWorkingDayType $t): string => $t->value, NonWorkingDayType::cases()))],
            'medical_specialty_id' => ['nullable', 'integer', Rule::exists('medical_specialties', 'id')->whereNull('deleted_at')],
            'doctor_id' => ['nullable', 'integer', Rule::exists('doctors', 'id')->whereNull('deleted_at')],
            'is_recurring' => ['sometimes', 'boolean'],
            'clear_existing_slots' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:300'],
        ];
    }
}
