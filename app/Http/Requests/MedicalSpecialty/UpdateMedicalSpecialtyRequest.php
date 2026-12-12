<?php

namespace App\Http\Requests\MedicalSpecialty;

use App\Contracts\MedicalSpecialtyServiceInterface;
use App\Models\MedicalSpecialty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMedicalSpecialtyRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var MedicalSpecialty|null $item */
        $item = $this->route('item');

        return $item !== null && ($this->user()?->can('update', $item) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('parent_id') === '' || $this->input('parent_id') === 'none') {
            $this->merge(['parent_id' => null]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(MedicalSpecialtyServiceInterface $service): array
    {
        /** @var MedicalSpecialty $item */
        $item = $this->route('item');
        $disallowedParentIds = $service->getDescendantIds($item->id);
        $disallowedParentIds[] = $item->id;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('medical_specialties', 'name')
                    ->ignore($item->id)
                    ->whereNull('deleted_at'),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('medical_specialties', 'id')->whereNull('deleted_at'),
                Rule::notIn($disallowedParentIds),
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
            'name.required' => 'El nombre de la especialidad es obligatorio.',
            'name.unique' => 'Ya existe una especialidad médica registrada con este nombre.',
            'image.image' => 'El archivo seleccionado debe ser una imagen válida.',
            'image.mimes' => 'La imagen debe estar en formato JPG, PNG o WebP.',
            'image.max' => 'La imagen no debe superar los 2 MB.',
            'parent_id.exists' => 'La especialidad padre seleccionada no es válida.',
            'parent_id.not_in' => 'Una especialidad no puede depender de sí misma ni de una de sus subespecialidades.',
        ];
    }
}
