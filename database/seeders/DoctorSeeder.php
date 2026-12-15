<?php

namespace Database\Seeders;

use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\UserStatus;
use App\Models\Ambulatory;
use App\Models\Doctor;
use App\Models\DoctorBranchSpecialty;
use App\Models\DoctorTitle;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Municipality;
use App\Models\Parish;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Models\UsersProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DoctorSeeder extends Seeder
{
    public function run(): void
    {
        $doctorRole = Role::query()->firstOrCreate(
            ['slug' => 'doctor'],
            ['name' => 'Doctor'],
        );

        $healthCenter = HealthCenter::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        $branch = $healthCenter !== null
            ? Ambulatory::query()
                ->where('health_center_id', $healthCenter->id)
                ->where('is_active', true)
                ->orderBy('id')
                ->first()
            : Ambulatory::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->first();

        $stateId = State::query()->where('is_active', true)->orderBy('id')->value('id')
            ?? State::query()->orderBy('id')->value('id');
        $municipalityId = $stateId !== null
            ? (Municipality::query()->where('state_id', $stateId)->where('is_active', true)->orderBy('id')->value('id')
                ?? Municipality::query()->where('state_id', $stateId)->orderBy('id')->value('id'))
            : null;
        $parishId = $municipalityId !== null
            ? (Parish::query()->where('municipality_id', $municipalityId)->where('is_active', true)->orderBy('id')->value('id')
                ?? Parish::query()->where('municipality_id', $municipalityId)->orderBy('id')->value('id'))
            : null;

        $doctors = [
            [
                'email' => 'carlos.mendoza@test.com',
                'first_name' => 'Carlos Eduardo',
                'last_name' => 'Mendoza Rojas',
                'dni' => '15482910',
                'nacionality' => Nacionality::Venezuelan->value,
                'birth_date' => '1981-04-14',
                'gender' => Gender::Male->value,
                'phone_mobile' => '0414-5551021',
                'address' => 'Av. Francisco de Miranda, Torre Clínica Piso 3, Chacao',
                'photo_path' => 'avatars/doctors/doctor-04.svg',
                'license_number' => 'MPPS-458210',
                'hire_date' => '2021-03-15',
                'bio' => 'Cardiólogo clínico e internista con más de 12 años de experiencia en riesgo cardiovascular, ecocardiografía y manejo de hipertensión arterial.',
                'rating_average' => 4.9,
                'rating_count' => 42,
                'specialties' => ['Cardiología', 'Medicina Interna'],
                'titles' => [
                    [
                        'title' => 'Médico Cirujano',
                        'institution' => 'Universidad Central de Venezuela (UCV)',
                        'year' => 2006,
                        'is_verified' => true,
                    ],
                    [
                        'title' => 'Especialista en Cardiología Clínica',
                        'institution' => 'Hospital Universitario de Caracas',
                        'year' => 2011,
                        'is_verified' => true,
                    ],
                ],
            ],
            [
                'email' => 'maria.salazar@test.com',
                'first_name' => 'María Fernanda',
                'last_name' => 'Salazar Peña',
                'dni' => '18234671',
                'nacionality' => Nacionality::Venezuelan->value,
                'birth_date' => '1985-09-22',
                'gender' => Gender::Female->value,
                'phone_mobile' => '0412-5552048',
                'address' => 'Urb. Altamira, Av. San Juan Bosco, Edif. Salud Piso 2',
                'photo_path' => 'avatars/doctors/doctor-03.svg',
                'license_number' => 'MPPS-512340',
                'hire_date' => '2022-01-10',
                'bio' => 'Pediatra y neonatóloga enfocada en control del niño sano, inmunización, seguimiento del recién nacido y manejo integral pediátrico.',
                'rating_average' => 4.8,
                'rating_count' => 38,
                'specialties' => ['Pediatría', 'Neonatología'],
                'titles' => [
                    [
                        'title' => 'Médico Cirujano',
                        'institution' => 'Universidad de Los Andes (ULA)',
                        'year' => 2010,
                        'is_verified' => true,
                    ],
                    [
                        'title' => 'Especialista en Puericultura y Pediatría',
                        'institution' => 'Hospital de Niños J.M. de los Ríos',
                        'year' => 2014,
                        'is_verified' => true,
                    ],
                ],
            ],
            [
                'email' => 'valeria.gutierrez@test.com',
                'first_name' => 'Valeria Sofía',
                'last_name' => 'Gutiérrez Morales',
                'dni' => '19410285',
                'nacionality' => Nacionality::Venezuelan->value,
                'birth_date' => '1987-11-08',
                'gender' => Gender::Female->value,
                'phone_mobile' => '0424-5553094',
                'address' => 'Av. Principal de Las Mercedes, Centro Médico Este, Piso 1',
                'photo_path' => 'avatars/doctors/doctor-07.svg',
                'license_number' => 'MPPS-589120',
                'hire_date' => '2022-08-01',
                'bio' => 'Especialista en ginecología y obstetricia dedicada al control prenatal, salud integral femenina y ecografía obstétrica de alta resolución.',
                'rating_average' => 4.9,
                'rating_count' => 51,
                'specialties' => ['Ginecología y Obstetricia'],
                'titles' => [
                    [
                        'title' => 'Médico Cirujano',
                        'institution' => 'Universidad de Carabobo (UC)',
                        'year' => 2012,
                        'is_verified' => true,
                    ],
                    [
                        'title' => 'Especialista en Ginecología y Obstetricia',
                        'institution' => 'Maternidad Concepción Palacios',
                        'year' => 2016,
                        'is_verified' => true,
                    ],
                ],
            ],
            [
                'email' => 'alejandro.herrera@test.com',
                'first_name' => 'Alejandro José',
                'last_name' => 'Herrera Castillo',
                'dni' => '16895432',
                'nacionality' => Nacionality::Venezuelan->value,
                'birth_date' => '1983-02-19',
                'gender' => Gender::Male->value,
                'phone_mobile' => '0416-5554175',
                'address' => 'Av. Libertador, Torre Médica Central, Consultorio 203',
                'photo_path' => 'avatars/doctors/doctor-08.svg',
                'license_number' => 'MPPS-493760',
                'hire_date' => '2020-11-02',
                'bio' => 'Traumatólogo y ortopedista con formación complementaria en evaluación neuromuscular, medicina deportiva y rehabilitación osteoarticular.',
                'rating_average' => 4.7,
                'rating_count' => 29,
                'specialties' => ['Traumatología y Ortopedia', 'Neurología'],
                'titles' => [
                    [
                        'title' => 'Médico Cirujano',
                        'institution' => 'Universidad del Zulia (LUZ)',
                        'year' => 2008,
                        'is_verified' => true,
                    ],
                    [
                        'title' => 'Especialista en Traumatología y Ortopedia',
                        'institution' => 'Hospital Ortopédico Infantil',
                        'year' => 2013,
                        'is_verified' => true,
                    ],
                ],
            ],
        ];

        $defaultPasswordHash = Hash::make('12345678');
        $defaultCreatorId = User::query()->where('email', 'superusuario@test.com')->value('id')
            ?? User::query()->orderBy('id')->value('id');

        foreach ($doctors as $entry) {
            $fullName = trim($entry['first_name'].' '.$entry['last_name']);

            $user = User::query()->updateOrCreate(
                ['email' => $entry['email']],
                [
                    'name' => $fullName,
                    'password' => $defaultPasswordHash,
                    'email_verified_at' => now(),
                    'status' => UserStatus::Active,
                    'active_role_id' => $doctorRole->id,
                ],
            );

            $user->roles()->syncWithoutDetaching([$doctorRole->id]);
            $creatorId = $defaultCreatorId ?? $user->id;

            UsersProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'first_name' => $entry['first_name'],
                    'last_name' => $entry['last_name'],
                    'nacionality' => $entry['nacionality'],
                    'dni' => $entry['dni'],
                    'birth_date' => $entry['birth_date'],
                    'gender' => $entry['gender'],
                    'phone_mobile' => $entry['phone_mobile'],
                    'photo_path' => $entry['photo_path'],
                    'state_id' => $stateId,
                    'municipality_id' => $municipalityId,
                    'parish_id' => $parishId,
                    'address' => $entry['address'],
                    'created_by_user_id' => $creatorId,
                ],
            );

            $doctor = Doctor::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'license_number' => $entry['license_number'],
                    'hire_date' => $entry['hire_date'],
                    'bio' => $entry['bio'],
                    'rating_average' => $entry['rating_average'],
                    'rating_count' => $entry['rating_count'],
                    'is_active' => true,
                    'created_by_user_id' => $creatorId,
                ],
            );

            $specialtyIds = [];
            foreach ($entry['specialties'] as $specialtyName) {
                $specialty = MedicalSpecialty::query()->firstOrCreate(
                    ['name' => $specialtyName],
                    ['is_active' => true],
                );
                $specialtyIds[] = $specialty->id;
            }

            $doctor->specialties()->sync($specialtyIds);

            foreach ($entry['titles'] as $index => $titleData) {
                DoctorTitle::query()->updateOrCreate(
                    [
                        'doctor_id' => $doctor->id,
                        'title' => $titleData['title'],
                    ],
                    [
                        'institution' => $titleData['institution'],
                        'year' => $titleData['year'],
                        'is_verified' => $titleData['is_verified'],
                        'sort_order' => $index,
                    ],
                );
            }

            if ($healthCenter !== null && $branch !== null) {
                $doctor->healthCenters()->syncWithoutDetaching([$healthCenter->id]);
                $doctor->ambulatories()->syncWithoutDetaching([$branch->id]);

                $healthCenter->medicalSpecialties()->syncWithoutDetaching($specialtyIds);
                $branch->medicalSpecialties()->syncWithoutDetaching($specialtyIds);

                foreach ($specialtyIds as $specialtyId) {
                    DoctorBranchSpecialty::query()->firstOrCreate([
                        'doctor_id' => $doctor->id,
                        'ambulatory_id' => $branch->id,
                        'medical_specialty_id' => $specialtyId,
                    ]);
                }

                $userUpdates = [];
                if ($user->active_health_center_id === null) {
                    $userUpdates['active_health_center_id'] = $healthCenter->id;
                }
                if ($user->active_ambulatory_id === null) {
                    $userUpdates['active_ambulatory_id'] = $branch->id;
                }
                if ($userUpdates !== []) {
                    $user->update($userUpdates);
                }
            }
        }
    }
}
