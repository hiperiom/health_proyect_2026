<?php

namespace App\Http\Requests\HealthCenter;

use App\Models\HealthCenter;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateHealthCenterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        return $item instanceof HealthCenter
            && ($this->user()?->can('update', $item) ?? false);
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
        /** @var HealthCenter|null $item */
        $item = $this->route('item');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('health_centers', 'name')
                    ->ignore($item?->id)
                    ->whereNull('deleted_at'),
            ],
            'center_type' => [
                'required',
                'string',
                Rule::in(array_keys(HealthCenter::CENTER_TYPES)),
            ],
            'tax_id' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:191'],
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
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', 'exists:ambulatories,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre del centro de salud es obligatorio.',
            'name.unique' => 'Ya existe otro centro de salud registrado con este nombre.',
            'center_type.required' => 'Selecciona el tipo de centro de salud.',
            'email.email' => 'Ingresa un correo institucional válido.',
            'google_maps_url.url' => 'Ingresa un enlace válido de Google Maps o coordenadas latitud, longitud.',
            'image.image' => 'El archivo seleccionado debe ser una fotografía válida.',
            'image.mimes' => 'La fotografía debe estar en formato JPG, PNG o WebP.',
            'image.max' => 'La fotografía no debe superar los 2 MB.',
        ];
    }
}
