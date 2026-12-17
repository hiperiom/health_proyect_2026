<?php

namespace App\Http\Requests\ConsultingRoom;

use App\Models\ConsultingRoom;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateConsultingRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        return $item instanceof ConsultingRoom && ($this->user()?->can('update', $item) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code') && is_string($this->input('code'))) {
            $this->merge([
                'code' => strtoupper(trim($this->input('code'))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var ConsultingRoom|null $item */
        $item = $this->route('item');

        return [
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('consulting_rooms', 'code')
                    ->ignore($item?->id)
                    ->whereNull('deleted_at'),
            ],
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('consulting_rooms', 'name')
                    ->ignore($item?->id)
                    ->whereNull('deleted_at'),
            ],
            'floor' => ['nullable', 'string', 'max:60'],
            'wing' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'El código del consultorio es obligatorio.',
            'code.unique' => 'Ya existe un consultorio registrado con ese código.',
            'name.required' => 'El nombre del consultorio es obligatorio.',
            'name.unique' => 'Ya existe un consultorio registrado con ese nombre.',
        ];
    }
}
