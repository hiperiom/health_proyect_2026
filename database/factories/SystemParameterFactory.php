<?php

namespace Database\Factories;

use App\Models\SystemParameter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SystemParameter>
 */
class SystemParameterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => SystemParameter::KEY_APP_NAME,
            'value' => fake()->company(),
            'group' => SystemParameter::GROUP_GENERAL,
            'label' => 'Nombre de la aplicación',
            'description' => 'Nombre comercial o institucional mostrado en la barra lateral, pestañas del navegador, pantallas de acceso y notificaciones.',
            'updated_by' => null,
        ];
    }
}
