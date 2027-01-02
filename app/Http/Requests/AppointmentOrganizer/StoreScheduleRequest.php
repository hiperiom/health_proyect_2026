<?php

namespace App\Http\Requests\AppointmentOrganizer;

use App\Enums\AppointmentModality;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentSchedule;
use App\Models\Doctor;
use App\Rules\Infrastructure\EffectivelyActiveBranch;
use App\Rules\Infrastructure\EffectivelyActiveConsultingRoom;
use App\Rules\Infrastructure\EffectivelyActiveHealthCenter;
use App\Rules\Infrastructure\EffectivelyActiveSpace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('createSchedule', AppointmentSchedule::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['name', 'health_center_id', 'ambulatory_id', 'doctor_id', 'facility_space_id', 'consulting_room_id', 'consulting_room', 'break_start_time', 'break_end_time', 'notes'] as $nullable) {
            if ($this->has($nullable) && trim((string) $this->input($nullable)) === '') {
                $merge[$nullable] = null;
            }
        }

        if ($this->has('work_days') && is_array($this->input('work_days'))) {
            $merge['work_days'] = array_values(array_unique(array_map('intval', $this->input('work_days'))));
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
            'name' => ['nullable', 'string', 'max:150'],
            'health_center_id' => ['required', 'integer', Rule::exists('health_centers', 'id')->whereNull('deleted_at'), new EffectivelyActiveHealthCenter],
            'ambulatory_id' => ['required', 'integer', Rule::exists('ambulatories', 'id')->whereNull('deleted_at'), new EffectivelyActiveBranch($this->integer('health_center_id') ?: null)],
            'medical_specialty_id' => ['required', 'integer', Rule::exists('medical_specialties', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'doctor_id' => ['required', 'integer', Rule::exists('doctors', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'facility_space_id' => ['nullable', 'integer', Rule::exists('facility_spaces', 'id')->whereNull('deleted_at'), new EffectivelyActiveSpace($this->integer('ambulatory_id') ?: null, requireBookable: true)],
            'consulting_room_id' => ['nullable', 'integer', Rule::exists('consulting_rooms', 'id')->whereNull('deleted_at'), new EffectivelyActiveConsultingRoom($this->integer('ambulatory_id') ?: null)],
            'consulting_room' => ['nullable', 'string', 'max:100'],
            'period_type' => ['required', 'string', Rule::in(array_map(fn (SchedulePeriod $p): string => $p->value, SchedulePeriod::cases()))],
            'start_date' => ['required', 'date'],
            'shift_preset' => ['required', 'string', Rule::in(array_map(fn (ScheduleShiftPreset $s): string => $s->value, ScheduleShiftPreset::cases()))],
            'start_time' => ['required', 'regex:/^([01]\d|2[0-3]):(00|30)$/'],
            'end_time' => ['required', 'regex:/^([01]\d|2[0-3]):(00|30)$/'],
            'break_start_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):(00|30)$/', 'required_with:break_end_time'],
            'break_end_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):(00|30)$/', 'required_with:break_start_time'],
            'patients_per_hour' => ['required', 'integer', Rule::in([1, 2])],
            'visibility' => ['required', 'string', Rule::in(array_map(fn (SlotVisibility $v): string => $v->value, SlotVisibility::cases()))],
            'appointment_modality' => ['sometimes', 'string', Rule::in(AppointmentModality::values())],
            'modality_preset' => ['sometimes', 'string', Rule::in(['100_percent', 'split_50', 'morning_video', 'afternoon_video', 'morning_only', 'afternoon_only', 'custom'])],
            'secondary_modality' => ['sometimes', 'nullable', 'string', Rule::in(AppointmentModality::values())],
            'slot_modalities' => ['sometimes', 'nullable', 'array'],
            'slot_modalities.*' => ['string', Rule::in(AppointmentModality::values())],
            'work_days' => ['required', 'array', 'min:1'],
            'work_days.*' => ['integer', 'between:1,7'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $healthCenterId = is_numeric($this->input('health_center_id')) ? (int) $this->input('health_center_id') : null;
            $ambulatoryId = is_numeric($this->input('ambulatory_id')) ? (int) $this->input('ambulatory_id') : null;
            $specialtyId = is_numeric($this->input('medical_specialty_id')) ? (int) $this->input('medical_specialty_id') : null;
            $doctorId = is_numeric($this->input('doctor_id')) ? (int) $this->input('doctor_id') : null;

            if (
                $healthCenterId !== null
                && $ambulatoryId !== null
                && ! $validator->errors()->has('health_center_id')
                && ! $validator->errors()->has('ambulatory_id')
            ) {
                $branch = Ambulatory::query()
                    ->whereKey($ambulatoryId)
                    ->where('is_active', true)
                    ->first();

                if ($branch === null) {
                    $validator->errors()->add('ambulatory_id', 'La sucursal seleccionada no existe o está inactiva.');
                } else {
                    if ((int) $branch->health_center_id !== $healthCenterId) {
                        $validator->errors()->add('ambulatory_id', 'La sucursal seleccionada no pertenece al centro de salud indicado.');
                    }

                    if (
                        $specialtyId !== null
                        && ! $validator->errors()->has('medical_specialty_id')
                        && ! $branch->medicalSpecialties()->where('medical_specialties.id', $specialtyId)->exists()
                    ) {
                        $validator->errors()->add('medical_specialty_id', 'La especialidad seleccionada no está habilitada para esta sucursal.');
                    }
                }
            }

            if ($doctorId !== null && ! $validator->errors()->has('doctor_id')) {
                $doctor = Doctor::query()
                    ->whereKey($doctorId)
                    ->where('is_active', true)
                    ->first();

                if ($doctor !== null && ! $doctor->hasOperationalFacility()) {
                    $validator->errors()->add('doctor_id', 'El doctor seleccionado debe estar asociado al menos a un centro de salud y una sucursal activos.');

                    return;
                }

                if (
                    $doctor !== null
                    && $healthCenterId !== null
                    && $ambulatoryId !== null
                    && ! $validator->errors()->has('health_center_id')
                    && ! $validator->errors()->has('ambulatory_id')
                    && ! $doctor->isAssignedToFacility($healthCenterId, $ambulatoryId)
                ) {
                    $validator->errors()->add('doctor_id', 'El doctor seleccionado no está asignado al centro de salud y sucursal indicados.');
                }

                if (
                    $doctor !== null
                    && $specialtyId !== null
                    && ! $validator->errors()->has('medical_specialty_id')
                    && (
                        ($ambulatoryId !== null && ! $doctor->offersSpecialtyAtBranch($ambulatoryId, $specialtyId))
                        || ($ambulatoryId === null && ! $doctor->specialties()->where('medical_specialties.id', $specialtyId)->exists())
                    )
                ) {
                    $validator->errors()->add('doctor_id', 'El doctor seleccionado no ofrece la especialidad médica indicada en esta sucursal.');
                }
            }

            $start = $this->toMinutes($this->input('start_time'));
            $end = $this->toMinutes($this->input('end_time'));

            if ($start !== null && $end !== null) {
                if ($end <= $start) {
                    $validator->errors()->add('end_time', 'La hora de fin debe ser posterior a la hora de inicio.');
                }

                $minSlot = ((int) $this->input('patients_per_hour', 2)) === 2 ? 30 : 60;
                if (($end - $start) < $minSlot) {
                    $validator->errors()->add('end_time', "El rango horario debe permitir al menos un cupo de {$minSlot} minutos.");
                }
            }

            $breakStart = $this->toMinutes($this->input('break_start_time'));
            $breakEnd = $this->toMinutes($this->input('break_end_time'));

            if ($breakStart !== null && $breakEnd !== null) {
                if ($breakEnd <= $breakStart) {
                    $validator->errors()->add('break_end_time', 'La hora de fin del descanso debe ser posterior al inicio del descanso.');
                } elseif ($start !== null && $end !== null && ($breakStart < $start || $breakEnd > $end)) {
                    $validator->errors()->add('break_start_time', 'El bloque de descanso debe ubicarse dentro del horario de atención.');
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'health_center_id.required' => 'Debes seleccionar el Centro de Salud para la agenda.',
            'health_center_id.exists' => 'El centro de salud seleccionado no existe o está inactivo.',
            'ambulatory_id.required' => 'Debes seleccionar la Sucursal del centro de salud.',
            'ambulatory_id.exists' => 'La sucursal seleccionada no existe o está inactiva.',
            'medical_specialty_id.required' => 'Debes seleccionar la Especialidad Médica para la agenda.',
            'doctor_id.required' => 'Debes seleccionar el Doctor a quien se le hará la agenda.',
            'doctor_id.exists' => 'El doctor seleccionado no existe o está inactivo.',
            'consulting_room_id.exists' => 'El consultorio seleccionado no existe o está inactivo.',
            'patients_per_hour.in' => 'El máximo permitido es de 2 pacientes por hora (1 cada 60 min o 2 cada 30 min).',
            'start_time.regex' => 'Las horas deben configurarse en bloques exactos de 30 minutos (ej. 08:00 o 08:30).',
            'end_time.regex' => 'Las horas deben configurarse en bloques exactos de 30 minutos (ej. 16:00 o 16:30).',
            'work_days.required' => 'Selecciona al menos un día laboral.',
        ];
    }

    private function toMinutes(mixed $time): ?int
    {
        if (! is_string($time) || ! preg_match('/^(\d{2}):(\d{2})$/', $time, $matches)) {
            return null;
        }

        return ((int) $matches[1]) * 60 + (int) $matches[2];
    }
}
