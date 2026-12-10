<?php

namespace App\Http\Requests\HospitalRoom;

use App\Enums\HospitalFloor;
use App\Enums\HospitalRoomType;
use App\Enums\RoomGenderPolicy;
use App\Enums\RoomIsolationType;
use App\Enums\RoomOccupancyStatus;
use App\Models\HospitalRoom;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateHospitalRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        return $item instanceof HospitalRoom && ($this->user()?->can('update', $item) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('code') && is_string($this->input('code'))) {
            $merge['code'] = strtoupper(trim($this->input('code')));
        }

        if ($this->has('daily_rate') && trim((string) $this->input('daily_rate')) === '') {
            $merge['daily_rate'] = null;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var HospitalRoom|null $item */
        $item = $this->route('item');

        return [
            'code' => ['required', 'string', 'max:30', Rule::unique('hospital_rooms', 'code')->ignore($item?->id)->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:120'],
            'floor' => ['required', 'string', Rule::in(array_map(static fn (HospitalFloor $f): string => $f->value, HospitalFloor::cases()))],
            'wing' => ['nullable', 'string', 'max:80'],
            'room_type' => ['required', 'string', Rule::in(array_map(static fn (HospitalRoomType $t): string => $t->value, HospitalRoomType::cases()))],
            'bed_capacity' => ['required', 'integer', 'min:1', 'max:20'],
            'gender_policy' => ['required', 'string', Rule::in(array_map(static fn (RoomGenderPolicy $g): string => $g->value, RoomGenderPolicy::cases()))],
            'occupancy_status' => ['required', 'string', Rule::in(array_map(static fn (RoomOccupancyStatus $s): string => $s->value, RoomOccupancyStatus::cases()))],
            'isolation_type' => ['required', 'string', Rule::in(array_map(static fn (RoomIsolationType $i): string => $i->value, RoomIsolationType::cases()))],
            'has_oxygen' => ['sometimes', 'boolean'],
            'has_suction' => ['sometimes', 'boolean'],
            'has_monitor' => ['sometimes', 'boolean'],
            'has_private_bathroom' => ['sometimes', 'boolean'],
            'has_companion_bed' => ['sometimes', 'boolean'],
            'has_nurse_call' => ['sometimes', 'boolean'],
            'has_air_conditioning' => ['sometimes', 'boolean'],
            'daily_rate' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'El código de la habitación es obligatorio.',
            'code.unique' => 'Ya existe una habitación registrada con ese código.',
            'name.required' => 'El nombre o número de habitación es obligatorio.',
            'floor.required' => 'Debes seleccionar el piso donde se ubica la habitación.',
        ];
    }
}
