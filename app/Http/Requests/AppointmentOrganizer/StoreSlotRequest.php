<?php

namespace App\Http\Requests\AppointmentOrganizer;

use App\Enums\AppointmentModality;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\AppointmentSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AppointmentSchedule::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['appointment_schedule_id', 'doctor_id', 'consulting_room_id', 'consulting_room', 'patient_name', 'notes'] as $nullable) {
            if ($this->has($nullable) && trim((string) $this->input($nullable)) === '') {
                $merge[$nullable] = null;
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
            'appointment_schedule_id' => ['nullable', 'integer', Rule::exists('appointment_schedules', 'id')->whereNull('deleted_at')],
            'medical_specialty_id' => ['required', 'integer', Rule::exists('medical_specialties', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'doctor_id' => ['nullable', 'integer', Rule::exists('doctors', 'id')->whereNull('deleted_at')],
            'consulting_room_id' => ['nullable', 'integer', Rule::exists('consulting_rooms', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'consulting_room' => ['nullable', 'string', 'max:100'],
            'slot_date' => ['required', 'date'],
            'start_time' => ['required', 'regex:/^([01]\d|2[0-3]):(00|30)$/'],
            'end_time' => ['required', 'regex:/^([01]\d|2[0-3]):(00|30)$/'],
            'slot_type' => ['required', 'string', Rule::in(array_map(fn (SlotType $t): string => $t->value, SlotType::cases()))],
            'appointment_modality' => ['sometimes', 'string', Rule::in(AppointmentModality::values())],
            'visibility' => ['required', 'string', Rule::in(array_map(fn (SlotVisibility $v): string => $v->value, SlotVisibility::cases()))],
            'status' => ['sometimes', 'string', Rule::in(array_map(fn (SlotStatus $s): string => $s->value, SlotStatus::cases()))],
            'patient_name' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $start = $this->toMinutes($this->input('start_time'));
            $end = $this->toMinutes($this->input('end_time'));

            if ($start !== null && $end !== null) {
                if ($end <= $start) {
                    $validator->errors()->add('end_time', 'La hora de fin debe ser posterior a la hora de inicio.');
                } elseif (($end - $start) < 30) {
                    $validator->errors()->add('end_time', 'La duración mínima de un bloque es de 30 minutos (máximo 2 pacientes por hora).');
                }
            }
        });
    }

    private function toMinutes(mixed $time): ?int
    {
        if (! is_string($time) || ! preg_match('/^(\d{2}):(\d{2})$/', $time, $matches)) {
            return null;
        }

        return ((int) $matches[1]) * 60 + (int) $matches[2];
    }
}
