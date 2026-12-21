<?php

use App\Enums\UserStatus;
use App\Models\Municipality;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Models\UsersProfile;
use Inertia\Testing\AssertableInertia as Assert;

test('registration screen can be rendered with password rules prop', function (): void {
    $response = $this->get(route('register'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/Register')
            ->where('passwordRules', fn (string $rules): bool => $rules !== '')
        );
});

test('new users registering via register form receive the paciente role and are redirected to the welcome choice screen', function (): void {
    $response = $this->post(route('register.store'), [
        'name' => 'María Pérez',
        'email' => 'maria.perez@example.com',
        'password' => 'Clinica#2026',
        'password_confirmation' => 'Clinica#2026',
    ]);

    $this->assertAuthenticated();

    $user = User::query()->where('email', 'maria.perez@example.com')->firstOrFail();
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();

    expect($user->status)->toBe(UserStatus::Active)
        ->and($user->active_role_id)->toBe($patientRole->id)
        ->and($user->requires_profile_completion)->toBeTrue()
        ->and($user->roles()->where('roles.id', $patientRole->id)->exists())->toBeTrue();

    $response->assertRedirect(route('register.welcome'));

    $this->get(route('register.welcome'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/RegisterWelcome')
            ->where('userName', 'María Pérez')
            ->where('userEmail', 'maria.perez@example.com')
        );
});

test('welcome screen redirects directly to patient dashboard if user already completed profile', function (): void {
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $user = User::factory()->create([
        'active_role_id' => $patientRole->id,
        'requires_profile_completion' => false,
    ]);
    $user->roles()->sync([$patientRole->id]);

    $this->actingAs($user)
        ->get(route('register.welcome'))
        ->assertRedirect(route('patient-dashboard.index'));
});

test('choosing to go to login logs out the user and requires completing profile upon next login', function (): void {
    $this->post(route('register.store'), [
        'name' => 'Carlos Gómez',
        'email' => 'carlos.gomez@example.com',
        'password' => 'Clinica#2026',
        'password_confirmation' => 'Clinica#2026',
    ])->assertRedirect(route('register.welcome'));

    $this->post(route('register.welcome.login'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status');

    $this->assertGuest();

    $loginResponse = $this->post(route('login.store'), [
        'email' => 'carlos.gomez@example.com',
        'password' => 'Clinica#2026',
    ]);

    $this->assertAuthenticated();
    $loginResponse->assertRedirect(route('patient.profile.complete'));
});

test('newly registered patient cannot enter dashboards or book appointments until profile is completed', function (): void {
    $this->post(route('register.store'), [
        'name' => 'Lucía Rojas',
        'email' => 'lucia.rojas@example.com',
        'password' => 'Clinica#2026',
        'password_confirmation' => 'Clinica#2026',
    ]);

    $this->get(route('dashboard'))
        ->assertRedirect(route('patient.profile.complete'));

    $this->get(route('patient-dashboard.index'))
        ->assertRedirect(route('patient.profile.complete'));

    $this->get(route('new-appointment.index'))
        ->assertRedirect(route('patient.profile.complete'));

    $this->post(route('new-appointment.store'), [])
        ->assertForbidden();
});

test('patient profile completion page renders with pre-split first and last name and validates input', function (): void {
    $this->post(route('register.store'), [
        'name' => 'Ana Sofía Martínez',
        'email' => 'ana.martinez@example.com',
        'password' => 'Clinica#2026',
        'password_confirmation' => 'Clinica#2026',
    ]);

    $this->get(route('patient.profile.complete'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/CompletePatientProfile')
            ->where('userEmail', 'ana.martinez@example.com')
            ->where('profile.firstName', 'Ana')
            ->where('profile.lastName', 'Sofía Martínez')
            ->has('availableNacionalities')
            ->has('availableGenders')
        );

    $existingOwner = User::factory()->create();
    UsersProfile::factory()->create([
        'user_id' => $existingOwner->id,
        'created_by_user_id' => $existingOwner->id,
        'dni' => '20999888',
    ]);

    // Missing required fields & non-numeric DNI
    $this->post(route('patient.profile.complete.store'), [
        'first_name' => '',
        'last_name' => '',
        'nacionality' => 'V',
        'dni' => 'ABC123',
        'birth_date' => '',
        'gender' => '',
        'phone_mobile' => '',
    ])->assertSessionHasErrors([
        'first_name',
        'last_name',
        'dni',
        'birth_date',
        'gender',
        'phone_mobile',
    ]);

    // Duplicate DNI
    $this->post(route('patient.profile.complete.store'), [
        'first_name' => 'Ana',
        'last_name' => 'Martínez',
        'nacionality' => 'V',
        'dni' => '20999888',
        'birth_date' => '1994-05-12',
        'gender' => 'F',
        'phone_mobile' => '04141234567',
    ])->assertSessionHasErrors(['dni']);
});

test('completing patient profile saves users_profiles record, clears flag, and unlocks patient dashboard without 403', function (): void {
    $state = State::factory()->create(['name' => 'Miranda', 'is_active' => true]);
    $municipality = Municipality::factory()->create([
        'state_id' => $state->id,
        'name' => 'Chacao',
        'is_active' => true,
    ]);

    $this->post(route('register.store'), [
        'name' => 'Pedro Blanco',
        'email' => 'pedro.blanco@example.com',
        'password' => 'Clinica#2026',
        'password_confirmation' => 'Clinica#2026',
    ])->assertRedirect(route('register.welcome'));

    $response = $this->post(route('patient.profile.complete.store'), [
        'first_name' => 'Pedro Antonio',
        'last_name' => 'Blanco Silva',
        'nacionality' => 'V',
        'dni' => '24555666',
        'birth_date' => '1991-08-20',
        'gender' => 'M',
        'phone_mobile' => '04121234567',
        'phone_landline' => '',
        'state_id' => (string) $state->id,
        'municipality_id' => (string) $municipality->id,
        'address' => 'Av. Francisco de Miranda',
    ]);

    $response->assertRedirect(route('patient-dashboard.index'));

    $user = User::query()->where('email', 'pedro.blanco@example.com')->firstOrFail();
    $profile = $user->usersProfile()->first();

    expect($user->name)->toBe('Pedro Antonio Blanco Silva')
        ->and($user->requires_profile_completion)->toBeFalse()
        ->and($profile)->not->toBeNull()
        ->and($profile?->dni)->toBe('24555666')
        ->and($profile?->state_id)->toBe($state->id)
        ->and($profile?->municipality_id)->toBe($municipality->id)
        ->and($profile?->address)->toBe('Av. Francisco de Miranda');

    $this->get(route('patient-dashboard.index'))->assertOk();
    $this->get(route('new-appointment.index'))->assertOk();
    $this->get(route('dashboard'))->assertRedirect(route('patient-dashboard.index'));
});

test('completing profile through settings also clears requires_profile_completion', function (): void {
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $user = User::factory()->create([
        'name' => 'Elena Díaz',
        'email' => 'elena.diaz@example.com',
        'active_role_id' => $patientRole->id,
        'requires_profile_completion' => true,
    ]);
    $user->roles()->sync([$patientRole->id]);

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'email' => 'elena.diaz@example.com',
            'first_name' => 'Elena',
            'last_name' => 'Díaz',
            'nacionality' => 'V',
            'dni' => '25666777',
            'birth_date' => '1993-02-14',
            'gender' => 'F',
            'phone_mobile' => '04241112233',
        ])
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh()->requires_profile_completion)->toBeFalse();

    $this->get(route('patient-dashboard.index'))->assertOk();
});

test('registration rejects passwords that do not meet strength or confirmation requirements', function (string $password, string $confirmation): void {
    $response = $this->from(route('register'))->post(route('register.store'), [
        'name' => 'Usuario Prueba',
        'email' => 'prueba.clave@example.com',
        'password' => $password,
        'password_confirmation' => $confirmation,
    ]);

    $response->assertRedirect(route('register'))
        ->assertSessionHasErrors('password');

    $this->assertGuest();
})->with([
    'too short' => ['Aa1!', 'Aa1!'],
    'missing uppercase' => ['clinica#2026', 'clinica#2026'],
    'missing lowercase' => ['CLINICA#2026', 'CLINICA#2026'],
    'missing number' => ['Clinica#Abcd', 'Clinica#Abcd'],
    'missing special character' => ['Clinica2026', 'Clinica2026'],
    'mismatched confirmation' => ['Clinica#2026', 'Clinica#2027'],
]);
