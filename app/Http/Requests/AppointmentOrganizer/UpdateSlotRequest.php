<?php

namespace App\Http\Requests\AppointmentOrganizer;

use App\Enums\AppointmentModality;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\AppointmentSchedule;
use App\Rules\Infrastructure\EffectivelyActiveConsultingRoom;
use App\Rules\Infrastructure\EffectivelyActiveSpace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', AppointmentSchedule::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['doctor_id', 'facility_space_id', 'consulting_room_id', 'consulting_room', 'patient_name', 'notes'] as $nullable) {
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
            'slot_date' => ['sometimes', 'required', 'date'],
            'start_time' => ['sometimes', 'required', 'regex:/^([01]\d|2[0-3]):(00|30)$/'],
            'end_time' => ['sometimes', 'required', 'regex:/^([01]\d|2[0-3]):(00|30)$/'],
            'slot_type' => ['sometimes', 'required', 'string', Rule::in(array_map(fn (SlotType $t): string => $t->value, SlotType::cases()))],
            'appointment_modality' => ['sometimes', 'string', Rule::in(AppointmentModality::values())],
            'visibility' => ['sometimes', 'required', 'string', Rule::in(array_map(fn (SlotVisibility $v): string => $v->value, SlotVisibility::cases()))],
            'status' => ['sometimes', 'required', 'string', Rule::in(array_map(fn (SlotStatus $s): string => $s->value, SlotStatus::cases()))],
            'doctor_id' => ['sometimes', 'nullable', 'integer', Rule::exists('doctors', 'id')->whereNull('deleted_at')],
            'facility_space_id' => ['sometimes', 'nullable', 'integer', Rule::exists('facility_spaces', 'id')->whereNull('deleted_at'), new EffectivelyActiveSpace(requireBookable: true)],
            'consulting_room_id' => ['sometimes', 'nullable', 'integer', Rule::exists('consulting_rooms', 'id')->whereNull('deleted_at'), new EffectivelyActiveConsultingRoom],
            'consulting_room' => ['sometimes', 'nullable', 'string', 'max:100'],
            'patient_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:300'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->has('start_time') && ! $this->has('end_time')) {
                return;
            }

            $slot = $this->route('slot');
            $start = $this->toMinutes($this->input('start_time', $slot?->start_time));
            $end = $this->toMinutes($this->input('end_time', $slot?->end_time));

            if ($start !== null && $end !== null) {
                if ($end <= $start) {
                    $validator->errors()->add('end_time', 'La hora de fin debe ser posterior a la hora de inicio.');
                } elseif (($end - $start) < 30) {
                    $validator->errors()->add('end_time', 'La duración mínima es de 30 minutos (máximo 2 pacientes por hora).');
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
