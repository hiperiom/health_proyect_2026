<?php

namespace Database\Seeders;

use App\Models\ConsultingRoom;
use Illuminate\Database\Seeder;

class ConsultingRoomSeeder extends Seeder
{
    public function run(): void
    {
        $rooms = [
            ['code' => 'CON-101', 'name' => 'Consultorio 101', 'floor' => 'Planta Baja', 'wing' => 'Ala Norte', 'description' => 'Consultorio de medicina general y triaje ambulatorio.'],
            ['code' => 'CON-102', 'name' => 'Consultorio 102', 'floor' => 'Planta Baja', 'wing' => 'Ala Norte', 'description' => 'Consultorio equipado para cardiología y electrocardiografía.'],
            ['code' => 'CON-103', 'name' => 'Consultorio 103', 'floor' => 'Planta Baja', 'wing' => 'Ala Sur', 'description' => 'Consultorio de pediatría y control de niño sano.'],
            ['code' => 'CON-104', 'name' => 'Consultorio 104', 'floor' => 'Planta Baja', 'wing' => 'Ala Sur', 'description' => 'Consultorio de medicina interna y seguimiento crónico.'],
            ['code' => 'CON-201', 'name' => 'Consultorio 201', 'floor' => 'Piso 1', 'wing' => 'Torre Clínica', 'description' => 'Consultorio de ginecología, obstetricia y ecografía básica.'],
            ['code' => 'CON-202', 'name' => 'Consultorio 202', 'floor' => 'Piso 1', 'wing' => 'Torre Clínica', 'description' => 'Consultorio de dermatología y procedimientos menores.'],
            ['code' => 'CON-203', 'name' => 'Consultorio 203', 'floor' => 'Piso 1', 'wing' => 'Ala Norte', 'description' => 'Consultorio de traumatología y ortopedia.'],
            ['code' => 'CON-204', 'name' => 'Consultorio 204', 'floor' => 'Piso 1', 'wing' => 'Ala Sur', 'description' => 'Consultorio de neurología y evaluación clínica especializada.'],
            ['code' => 'CON-301', 'name' => 'Consultorio 301', 'floor' => 'Piso 2', 'wing' => 'Torre Clínica', 'description' => 'Consultorio de oftalmología y optometría clínica.'],
            ['code' => 'CON-302', 'name' => 'Consultorio 302', 'floor' => 'Piso 2', 'wing' => 'Torre Clínica', 'description' => 'Consultorio multipropósito para interconsultas y especialidades.'],
        ];

        foreach ($rooms as $room) {
            ConsultingRoom::query()->firstOrCreate(
                ['code' => $room['code']],
                [...$room, 'is_active' => true],
            );
        }
    }
}
