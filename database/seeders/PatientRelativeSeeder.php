<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\FamilyRelationshipType;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\UserStatus;
use App\Models\Municipality;
use App\Models\PatientRelative;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Models\UsersProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class PatientRelativeSeeder extends Seeder
{
    public function run(): void
    {
        $patientRole = Role::query()->firstOrCreate(
            ['slug' => 'paciente'],
            ['name' => 'Paciente'],
        );

        $stateId = State::query()->where('is_active', true)->orderBy('id')->value('id')
            ?? State::query()->orderBy('id')->value('id');

        $municipalityId = $stateId !== null
            ? (Municipality::query()->where('state_id', $stateId)->where('is_active', true)->orderBy('id')->value('id')
                ?? Municipality::query()->where('state_id', $stateId)->orderBy('id')->value('id'))
            : null;

        $defaultPasswordHash = Hash::make('password');

        $familiesByTitularEmail = [
            'paciente@test.com' => [
                [
                    'relationship_type' => FamilyRelationshipType::Father->value,
                    'email' => 'roberto.torres.padre@test.com',
                    'first_name' => 'Roberto Antonio',
                    'last_name' => 'Torres Medina',
                    'nacionality' => Nacionality::Venezuelan->value,
                    'dni' => '8452101',
                    'birth_date' => '1961-05-18',
                    'gender' => Gender::Male->value,
                    'phone_mobile' => '0414-3210981',
                    'phone_landline' => '0212-5550101',
                    'address' => 'Urb. Los Palos Grandes, Av. Andrés Bello, Residencias Parque',
                ],
                [
                    'relationship_type' => FamilyRelationshipType::Mother->value,
                    'email' => 'elena.morales.madre@test.com',
                    'first_name' => 'Elena Sofía',
                    'last_name' => 'Morales de Torres',
                    'nacionality' => Nacionality::Venezuelan->value,
                    'dni' => '9631402',
                    'birth_date' => '1964-11-03',
                    'gender' => Gender::Female->value,
                    'phone_mobile' => '0412-3210982',
                    'phone_landline' => '0212-5550102',
                    'address' => 'Urb. Los Palos Grandes, Av. Andrés Bello, Residencias Parque',
                ],
                [
                    'relationship_type' => FamilyRelationshipType::Child->value,
                    'email' => 'mateo.torres.hijo@test.com',
                    'first_name' => 'Mateo Alejandro',
                    'last_name' => 'Torres Navarro',
                    'nacionality' => Nacionality::Venezuelan->value,
                    'dni' => '29415803',
                    'birth_date' => '2014-07-24',
                    'gender' => Gender::Male->value,
                    'phone_mobile' => '0414-3210983',
                    'phone_landline' => null,
                    'address' => 'Urb. Santa Eduvigis, Transversal 4, Edificio Mirador',
                ],
                [
                    'relationship_type' => FamilyRelationshipType::Child->value,
                    'email' => 'valeria.torres.hija@test.com',
                    'first_name' => 'Valeria Camila',
                    'last_name' => 'Torres Navarro',
                    'nacionality' => Nacionality::Venezuelan->value,
                    'dni' => '31842604',
                    'birth_date' => '2018-02-12',
                    'gender' => Gender::Female->value,
                    'phone_mobile' => '0424-3210984',
                    'phone_landline' => null,
                    'address' => 'Urb. Santa Eduvigis, Transversal 4, Edificio Mirador',
                ],
            ],
            'superusuario@test.com' => [
                [
                    'relationship_type' => FamilyRelationshipType::Father->value,
                    'email' => 'hector.salazar.padre@test.com',
                    'first_name' => 'Héctor Rafael',
                    'last_name' => 'Salazar Briceño',
                    'nacionality' => Nacionality::Venezuelan->value,
                    'dni' => '7845121',
                    'birth_date' => '1959-09-14',
                    'gender' => Gender::Male->value,
                    'phone_mobile' => '0414-7894511',
                    'phone_landline' => '0212-5550201',
                    'address' => 'Urb. Altamira, Calle Ávila, Quinta Los Cedros',
                ],
                [
                    'relationship_type' => FamilyRelationshipType::Mother->value,
                    'email' => 'carmen.diaz.madre@test.com',
                    'first_name' => 'Carmen Lucía',
                    'last_name' => 'Díaz de Salazar',
                    'nacionality' => Nacionality::Venezuelan->value,
                    'dni' => '8965232',
                    'birth_date' => '1963-01-29',
                    'gender' => Gender::Female->value,
                    'phone_mobile' => '0412-7894512',
                    'phone_landline' => '0212-5550202',
                    'address' => 'Urb. Altamira, Calle Ávila, Quinta Los Cedros',
                ],
                [
                    'relationship_type' => FamilyRelationshipType::Child->value,
                    'email' => 'santiago.salazar.hijo@test.com',
                    'first_name' => 'Santiago Andrés',
                    'last_name' => 'Salazar Romero',
                    'nacionality' => Nacionality::Venezuelan->value,
                    'dni' => '28741903',
                    'birth_date' => '2013-10-08',
                    'gender' => Gender::Male->value,
                    'phone_mobile' => '0416-7894513',
                    'phone_landline' => null,
                    'address' => 'Urb. La Castellana, Av. Principal, Torre Este',
                ],
                [
                    'relationship_type' => FamilyRelationshipType::Child->value,
                    'email' => 'sofia.salazar.hija@test.com',
                    'first_name' => 'Sofía Valentina',
                    'last_name' => 'Salazar Romero',
                    'nacionality' => Nacionality::Venezuelan->value,
                    'dni' => '30952804',
                    'birth_date' => '2017-06-19',
                    'gender' => Gender::Female->value,
                    'phone_mobile' => '0424-7894514',
                    'phone_landline' => null,
                    'address' => 'Urb. La Castellana, Av. Principal, Torre Este',
                ],
            ],
        ];

        foreach ($familiesByTitularEmail as $titularEmail => $relatives) {
            $titular = User::query()->where('email', $titularEmail)->first();

            if ($titular === null) {
                continue;
            }

            foreach ($relatives as $entry) {
                $fullName = trim($entry['first_name'].' '.$entry['last_name']);

                $relativeUser = User::query()->updateOrCreate(
                    ['email' => $entry['email']],
                    [
                        'name' => $fullName,
                        'password' => $defaultPasswordHash,
                        'password_updated' => true,
                        'email_verified_at' => now(),
                        'status' => UserStatus::Active,
                        'active_role_id' => $patientRole->id,
                    ],
                );

                $relativeUser->roles()->syncWithoutDetaching([$patientRole->id]);

                UsersProfile::query()->updateOrCreate(
                    ['user_id' => $relativeUser->id],
                    [
                        'first_name' => $entry['first_name'],
                        'last_name' => $entry['last_name'],
                        'nacionality' => $entry['nacionality'],
                        'dni' => $entry['dni'],
                        'birth_date' => $entry['birth_date'],
                        'gender' => $entry['gender'],
                        'phone_mobile' => $entry['phone_mobile'],
                        'phone_landline' => $entry['phone_landline'],
                        'state_id' => $stateId !== null ? (int) $stateId : null,
                        'municipality_id' => $municipalityId !== null ? (int) $municipalityId : null,
                        'address' => $entry['address'],
                        'created_by_user_id' => $titular->id,
                    ],
                );

                PatientRelative::query()->updateOrCreate(
                    [
                        'user_id' => $titular->id,
                        'relative_user_id' => $relativeUser->id,
                    ],
                    [
                        'relationship_type' => $entry['relationship_type'],
                    ],
                );
            }
        }
    }
}
