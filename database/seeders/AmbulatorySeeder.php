<?php

namespace Database\Seeders;

use App\Models\Ambulatory;
use Illuminate\Database\Seeder;

class AmbulatorySeeder extends Seeder
{
    public function run(): void
    {
        $records = [
            [
                'name' => 'Ambulatorio Sede Central Chacao',
                'description' => 'Sede principal con consulta externa multidisciplinaria, laboratorio clínico, cardiología e imagenología.',
                'google_maps_url' => 'https://www.google.com/maps?q=10.4959,-66.8537',
                'is_active' => true,
            ],
            [
                'name' => 'Ambulatorio Norte Altamira',
                'description' => 'Centro ambulatorio especializado en pediatría, medicina interna, vacunación y triaje respiratorio.',
                'google_maps_url' => 'https://www.google.com/maps?q=10.4962,-66.8489',
                'is_active' => true,
            ],
            [
                'name' => 'Ambulatorio Este Las Mercedes',
                'description' => 'Unidad ambulatoria de atención rápida, ginecología, dermatología y toma de muestras clínicas.',
                'google_maps_url' => 'https://www.google.com/maps?q=10.4810,-66.8582',
                'is_active' => true,
            ],
            [
                'name' => 'Ambulatorio Oeste El Paraíso',
                'description' => 'Centro de atención primaria y seguimiento crónico de pacientes hipertensos y diabéticos.',
                'google_maps_url' => 'https://www.google.com/maps?q=10.4856,-66.9355',
                'is_active' => false,
            ],
        ];

        foreach ($records as $record) {
            Ambulatory::query()->updateOrCreate(
                ['name' => $record['name']],
                $record,
            );
        }
    }
}
