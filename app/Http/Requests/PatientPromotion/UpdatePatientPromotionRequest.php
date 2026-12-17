<?php

namespace App\Http\Requests\PatientPromotion;

use App\Enums\AppointmentModality;
use App\Models\PatientPromotion;
use App\Support\RichTextSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePatientPromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var PatientPromotion|null $item */
        $item = $this->route('item');

        return $item !== null && ($this->user()?->can('update', $item) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $modality = $this->input('appointment_modality');
        if ($modality === '' || $modality === 'none') {
            $this->merge(['appointment_modality' => null]);
        }

        foreach (['starts_at', 'ends_at', 'terms'] as $nullableField) {
            $value = $this->input($nullableField);

            if ($value === '' || ($nullableField === 'terms' && is_string($value) && RichTextSanitizer::toPlainText($value) === '')) {
                $this->merge([$nullableField => null]);
            }
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:300'],
            'badge_label' => ['required', 'string', 'max:40'],
            'icon' => ['required', 'string', Rule::in(PatientPromotion::ALLOWED_ICONS)],
            'cta_label' => ['required', 'string', 'max:60'],
            'cta_variant' => ['required', 'string', Rule::in(PatientPromotion::ALLOWED_CTA_VARIANTS)],
            'appointment_modality' => ['nullable', 'string', Rule::in(AppointmentModality::values())],
            'terms' => ['nullable', 'string', 'max:5000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'display_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_featured' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'El título de la promoción es obligatorio.',
            'title.max' => 'El título no debe superar los 150 caracteres.',
            'description.required' => 'La descripción corta es obligatoria.',
            'description.max' => 'La descripción no debe superar los 300 caracteres.',
            'badge_label.required' => 'La etiqueta de oferta (ej. 20% DCTO) es obligatoria.',
            'badge_label.max' => 'La etiqueta de oferta no debe superar los 40 caracteres.',
            'icon.in' => 'El icono seleccionado no es válido.',
            'cta_label.required' => 'El texto del botón CTA es obligatorio.',
            'cta_variant.in' => 'El estilo del botón CTA no es válido.',
            'appointment_modality.in' => 'La modalidad de cita seleccionada no es válida.',
            'ends_at.after_or_equal' => 'La fecha de fin debe ser igual o posterior a la fecha de inicio.',
            'display_order.required' => 'El orden de visualización es obligatorio.',
            'display_order.integer' => 'El orden de visualización debe ser un número entero.',
            'display_order.min' => 'El orden de visualización no puede ser negativo.',
        ];
    }
}
