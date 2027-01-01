<?php

namespace App\Http\Requests\Branch;

use App\Models\Ambulatory;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $branch = $this->route('branch');

        return $branch instanceof Ambulatory
            && ($this->user()?->can('update', $branch) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $rawMap = trim((string) $this->input('google_maps_url', ''));

        if ($rawMap === '') {
            $this->merge(['google_maps_url' => null]);
        } elseif (preg_match('/^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $rawMap, $matches) === 1) {
            $this->merge([
                'google_maps_url' => "https://www.google.com/maps?q={$matches[1]},{$matches[2]}",
            ]);
        } else {
            $this->merge(['google_maps_url' => $rawMap]);
        }

        if ($this->has('code') && trim((string) $this->input('code')) === '') {
            $this->merge(['code' => null]);
        }

        foreach (['opening_time', 'closing_time'] as $timeField) {
            if ($this->has($timeField)) {
                $rawTime = trim((string) $this->input($timeField, ''));
                $this->merge([
                    $timeField => $rawTime === '' ? null : substr($rawTime, 0, 5),
                ]);
            }
        }

        if ($this->has('is_active')) {
            $this->merge([
                'is_active' => filter_var($this->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Ambulatory|null $branch */
        $branch = $this->route('branch');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('ambulatories', 'name')->ignore($branch?->id)->whereNull('deleted_at'),
            ],
            'code' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:2000'],
            'google_maps_url' => [
                'nullable',
                'string',
                'max:1000',
                'url:http,https',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || $value === '') {
                        return;
                    }

                    $host = strtolower((string) parse_url($value, PHP_URL_HOST));
                    $allowedHosts = [
                        'google.com',
                        'www.google.com',
                        'maps.google.com',
                        'maps.app.goo.gl',
                        'goo.gl',
                    ];

                    $isAllowed = in_array($host, $allowedHosts, true)
                        || str_ends_with($host, '.google.com');

                    if (! $isAllowed) {
                        $fail('La ubicación debe ser un enlace válido de Google Maps o coordenadas (ej. 10.4959, -66.8537).');
                    }
                },
            ],
            'opening_time' => ['required', 'date_format:H:i'],
            'closing_time' => ['required', 'date_format:H:i', 'after:opening_time'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre de la sucursal es obligatorio.',
            'name.unique' => 'Ya existe una sucursal registrada con este nombre.',
            'google_maps_url.url' => 'Ingresa un enlace válido de Google Maps o coordenadas latitud, longitud.',
            'opening_time.required' => 'La hora de apertura es obligatoria.',
            'opening_time.date_format' => 'La hora de apertura debe tener el formato HH:MM.',
            'closing_time.required' => 'La hora de cierre es obligatoria.',
            'closing_time.date_format' => 'La hora de cierre debe tener el formato HH:MM.',
            'closing_time.after' => 'La hora de cierre debe ser posterior a la hora de apertura.',
            'image.image' => 'El archivo seleccionado debe ser una fotografía válida.',
            'image.mimes' => 'La fotografía debe estar en formato JPG, PNG o WebP.',
            'image.max' => 'La fotografía no debe superar los 2 MB.',
        ];
    }
}
