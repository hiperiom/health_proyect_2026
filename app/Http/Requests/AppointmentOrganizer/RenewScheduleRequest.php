<?php

namespace App\Http\Requests\AppointmentOrganizer;

use App\Models\AppointmentSchedule;
use App\Rules\Infrastructure\EffectivelyActiveConsultingRoom;
use App\Rules\Infrastructure\EffectivelyActiveSpace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RenewScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $schedule = $this->route('schedule');

        return $this->user()?->can('renewSchedule', $schedule instanceof AppointmentSchedule ? $schedule : AppointmentSchedule::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['facility_space_id', 'consulting_room_id'] as $nullable) {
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
        $schedule = $this->route('schedule');
        $ambulatoryId = $schedule instanceof AppointmentSchedule ? $schedule->ambulatory_id : null;

        return [
            'facility_space_id' => [
                'nullable',
                'integer',
                Rule::exists('facility_spaces', 'id')->whereNull('deleted_at'),
                new EffectivelyActiveSpace($ambulatoryId, requireBookable: true),
            ],
            'consulting_room_id' => [
                'nullable',
                'integer',
                Rule::exists('consulting_rooms', 'id')->whereNull('deleted_at'),
                new EffectivelyActiveConsultingRoom($ambulatoryId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'facility_space_id.exists' => 'El espacio operativo seleccionado no existe o está inactivo.',
            'consulting_room_id.exists' => 'El consultorio seleccionado no existe o está inactivo.',
        ];
    }
}
