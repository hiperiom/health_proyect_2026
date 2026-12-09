<?php

namespace App\Http\Requests\Parish;

use App\Models\Parish;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateParishRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Parish|null $item */
        $item = $this->route('item');

        return $item !== null && ($this->user()?->can('update', $item) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Parish $item */
        $item = $this->route('item');
        $municipalityId = $this->input('municipality_id');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('parishes', 'name')
                    ->ignore($item->id)
                    ->where('municipality_id', $municipalityId)
                    ->whereNull('deleted_at'),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'value' => ['nullable', 'string', 'max:255'],
            'municipality_id' => [
                'required',
                'integer',
                Rule::exists('municipalities', 'id'),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre de la parroquia es obligatorio.',
            'name.unique' => 'Ya existe una parroquia con este nombre en el municipio seleccionado.',
            'municipality_id.required' => 'Debes seleccionar un municipio.',
            'municipality_id.exists' => 'El municipio seleccionado no es válido.',
        ];
    }
}
