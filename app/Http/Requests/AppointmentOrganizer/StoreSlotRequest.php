<?php

namespace App\Http\Requests\AppointmentOrganizer;

use App\Enums\AppointmentModality;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\AppointmentSchedule;
use App\Models\Doctor;
use App\Rules\Infrastructure\EffectivelyActiveConsultingRoom;
use App\Rules\Infrastructure\EffectivelyActiveSpace;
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

        foreach (['appointment_schedule_id', 'doctor_id', 'facility_space_id', 'consulting_room_id', 'consulting_room', 'patient_name', 'notes'] as $nullable) {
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
            'facility_space_id' => ['nullable', 'integer', Rule::exists('facility_spaces', 'id')->whereNull('deleted_at'), new EffectivelyActiveSpace(requireBookable: true)],
            'consulting_room_id' => ['nullable', 'integer', Rule::exists('consulting_rooms', 'id')->whereNull('deleted_at'), new EffectivelyActiveConsultingRoom],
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

            $doctorId = is_numeric($this->input('doctor_id')) ? (int) $this->input('doctor_id') : null;
            $scheduleId = is_numeric($this->input('appointment_schedule_id')) ? (int) $this->input('appointment_schedule_id') : null;
            $specialtyId = is_numeric($this->input('medical_specialty_id')) ? (int) $this->input('medical_specialty_id') : null;

            if ($doctorId !== null && ! $validator->errors()->has('doctor_id')) {
                $doctor = Doctor::query()->whereKey($doctorId)->where('is_active', true)->first();

                if ($doctor !== null && ! $doctor->hasOperationalFacility()) {
                    $validator->errors()->add('doctor_id', 'El doctor seleccionado debe estar asociado a un centro de salud y una sucursal activos.');

                    return;
                }

                if ($doctor !== null && $scheduleId !== null) {
                    $schedule = AppointmentSchedule::query()->find($scheduleId);

                    if (
                        $schedule !== null
                        && $schedule->health_center_id !== null
                        && $schedule->ambulatory_id !== null
                        && ! $doctor->isAssignedToFacility((int) $schedule->health_center_id, (int) $schedule->ambulatory_id)
                    ) {
                        $validator->errors()->add('doctor_id', 'El doctor no está asignado al centro de salud y sucursal de esta agenda.');
                    }

                    if (
                        $schedule !== null
                        && $schedule->ambulatory_id !== null
                        && $specialtyId !== null
                        && ! $doctor->offersSpecialtyAtBranch((int) $schedule->ambulatory_id, $specialtyId)
                    ) {
                        $validator->errors()->add('doctor_id', 'El doctor no ofrece esta especialidad en la sucursal de la agenda.');
                    }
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
