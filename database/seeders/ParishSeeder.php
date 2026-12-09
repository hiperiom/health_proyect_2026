<?php

namespace Database\Seeders;

use App\Models\Municipality;
use App\Models\Parish;
use Illuminate\Database\Seeder;

class ParishSeeder extends Seeder
{
    public function run(): void
    {
        $samplesByMunicipality = [
            'Libertador' => [
                ['name' => 'Catedral', 'value' => 'DC-0101', 'description' => 'Parroquia histórica central del municipio Libertador.'],
                ['name' => 'El Recreo', 'value' => 'DC-0102', 'description' => 'Parroquia urbana con centros asistenciales y comerciales.'],
                ['name' => 'San Bernardino', 'value' => 'DC-0103', 'description' => 'Zona residencial y polo de clínicas y hospitales.'],
                ['name' => 'La Candelaria', 'value' => 'DC-0104', 'description' => 'Parroquia céntrica de alta densidad poblacional.'],
            ],
            'Chacao' => [
                ['name' => 'Chacao', 'value' => 'MI-0201', 'description' => 'Parroquia capital del municipio Chacao.'],
            ],
            'Baruta' => [
                ['name' => 'Nuestra Señora del Rosario de Baruta', 'value' => 'MI-0301', 'description' => 'Parroquia principal del municipio Baruta.'],
                ['name' => 'El Cafetal', 'value' => 'MI-0302', 'description' => 'Parroquia residencial al este de Caracas.'],
                ['name' => 'Las Minas de Baruta', 'value' => 'MI-0303', 'description' => 'Parroquia urbana del municipio Baruta.'],
            ],
            'Valencia' => [
                ['name' => 'Catedral', 'value' => 'CA-0401', 'description' => 'Parroquia céntrica del municipio Valencia.'],
                ['name' => 'San José', 'value' => 'CA-0402', 'description' => 'Parroquia norte del municipio Valencia.'],
            ],
            'Maracaibo' => [
                ['name' => 'Chiquinquirá', 'value' => 'ZU-0501', 'description' => 'Parroquia tradicional del municipio Maracaibo.'],
                ['name' => 'Olegario Villalobos', 'value' => 'ZU-0502', 'description' => 'Parroquia urbana del norte de Maracaibo.'],
            ],
        ];

        foreach ($samplesByMunicipality as $municipalityName => $parishes) {
            $municipality = Municipality::query()
                ->where('name', $municipalityName)
                ->first();

            if ($municipality === null) {
                continue;
            }

            foreach ($parishes as $parish) {
                Parish::query()->firstOrCreate(
                    [
                        'municipality_id' => $municipality->id,
                        'name' => $parish['name'],
                    ],
                    [
                        'description' => $parish['description'],
                        'value' => $parish['value'],
                    ]
                );
            }
        }
    }
}
