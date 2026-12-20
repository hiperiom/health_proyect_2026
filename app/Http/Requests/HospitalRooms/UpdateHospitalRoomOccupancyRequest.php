<?php

namespace App\Http\Requests\HospitalRooms;

use App\Enums\RoomOccupancyStatus;
use App\Models\HospitalRoom;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateHospitalRoomOccupancyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        return $item instanceof HospitalRoom && ($this->user()?->can('update', $item) ?? false);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'occupancy_status' => [
                'required',
                'string',
                Rule::in(array_map(static fn (RoomOccupancyStatus $s): string => $s->value, RoomOccupancyStatus::cases())),
            ],
        ];
    }
}
