<?php

namespace Database\Seeders;

use App\Models\MedicalSpecialty;
use Illuminate\Database\Seeder;

class MedicalSpecialtySeeder extends Seeder
{
    public function run(): void
    {
        $rootSpecialties = [
            [
                'name' => 'Medicina Interna',
                'description' => 'Atención integral de enfermedades del adulto, diagnóstico complejo y seguimiento crónico.',
            ],
            [
                'name' => 'Cardiología',
                'description' => 'Diagnóstico, prevención y tratamiento de patologías del sistema cardiovascular.',
            ],
            [
                'name' => 'Pediatría',
                'description' => 'Cuidado médico preventivo y asistencial desde recién nacidos hasta la adolescencia.',
            ],
            [
                'name' => 'Ginecología y Obstetricia',
                'description' => 'Salud integral de la mujer, control prenatal y atención obstétrica.',
            ],
            [
                'name' => 'Traumatología y Ortopedia',
                'description' => 'Tratamiento de lesiones musculoesqueléticas, fracturas y trastornos articulares.',
            ],
            [
                'name' => 'Neurología',
                'description' => 'Estudio y manejo de trastornos del sistema nervioso central y periférico.',
            ],
        ];

        $parentsByName = [];

        foreach ($rootSpecialties as $specialty) {
            $record = MedicalSpecialty::query()->firstOrCreate(
                ['name' => $specialty['name']],
                [
                    'description' => $specialty['description'],
                    'parent_id' => null,
                ]
            );
            $parentsByName[$specialty['name']] = $record;
        }

        $subSpecialties = [
            [
                'name' => 'Cardiología Pediátrica',
                'description' => 'Diagnóstico y tratamiento de cardiopatías congénitas y adquiridas en niños.',
                'parent' => 'Cardiología',
            ],
            [
                'name' => 'Neonatología',
                'description' => 'Atención especializada del recién nacido sano y de alto riesgo.',
                'parent' => 'Pediatría',
            ],
        ];

        foreach ($subSpecialties as $sub) {
            $parent = $parentsByName[$sub['parent']] ?? null;

            MedicalSpecialty::query()->firstOrCreate(
                ['name' => $sub['name']],
                [
                    'description' => $sub['description'],
                    'parent_id' => $parent?->id,
                ]
            );
        }
    }
}
