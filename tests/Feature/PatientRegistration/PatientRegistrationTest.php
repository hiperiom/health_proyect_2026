<?php

use App\Enums\UserStatus;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use App\Notifications\PatientPasswordSetupNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    $module = Module::query()->where('name', 'patient-registration')->first();
    if ($module !== null) {
        $permIds = Permission::query()->where('module', 'patient-registration')->pluck('id')->all();
        foreach (['superusuario', 'administrador', 'asistencial'] as $slug) {
            $role = Role::query()->where('slug', $slug)->first();
            if ($role === null) {
                continue;
            }
            $role->modules()->syncWithoutDetaching([$module->id]);
            foreach ($permIds as $permId) {
                DB::table('roles_modules_permissions')->insertOrIgnore([
                    'role_id' => $role->id,
                    'module_id' => $module->id,
                    'permission_id' => $permId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
});

it('redirects guests to login when accessing patient registration', function () {
    $this->get('/dashboard/asistencial/patient-registration')
        ->assertRedirect(route('login'));

    $this->post('/dashboard/asistencial/patient-registration', [])
        ->assertRedirect(route('login'));
});

it('forbids roles without patient-registration access', function () {
    $patient = User::factory()->paciente()->create([
        'email' => fake()->unique()->safeEmail(),
        'email_verified_at' => now(),
    ]);
    $doctor = User::factory()->doctor()->create([
        'email' => fake()->unique()->safeEmail(),
        'email_verified_at' => now(),
    ]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/patient-registration')
        ->assertForbidden();

    $this->actingAs($doctor)
        ->get('/dashboard/doctor/patient-registration')
        ->assertForbidden();
});

it('allows asistencial staff to view form, check uniqueness, and register a patient with password setup link', function () {
    Notification::fake();

    $assistant = User::factory()->asistencial()->create([
        'email' => fake()->unique()->safeEmail(),
        'email_verified_at' => now(),
    ]);

    $this->actingAs($assistant)
        ->get('/dashboard/asistencial/patient-registration')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('patient_registration/Index')
            ->where('canCreate', true)
            ->has('availableNacionalities')
            ->has('availableGenders')
        );

    $this->actingAs($assistant)
        ->getJson('/dashboard/asistencial/patient-registration/check-email?email=nuevo.paciente@example.com')
        ->assertSuccessful()
        ->assertJson(['exists' => false]);

    $this->actingAs($assistant)
        ->getJson('/dashboard/asistencial/patient-registration/check-dni?dni=29876543')
        ->assertSuccessful()
        ->assertJson(['exists' => false]);

    $response = $this->actingAs($assistant)->post('/dashboard/asistencial/patient-registration', [
        'email' => 'Nuevo.Paciente@Example.com',
        'first_name' => 'Ana María',
        'last_name' => 'Gómez Rivas',
        'nacionality' => 'V',
        'dni' => '29876543',
        'birth_date' => '1994-05-12',
        'gender' => 'F',
        'phone_mobile' => '04141234567',
        'phone_landline' => '02129876543',
        'address' => 'Av. Principal Los Dos Caminos',
    ]);

    $response->assertRedirect(route('patient-registration.index'));

    $patient = User::query()->where('email', 'nuevo.paciente@example.com')->first();
    expect($patient)->not->toBeNull();
    expect($patient->status)->toBe(UserStatus::Active);
    expect($patient->password_updated)->toBeFalse();
    expect($patient->requires_profile_completion)->toBeFalse();
    expect($patient->roles->pluck('slug')->all())->toContain('paciente');

    $profile = UsersProfile::query()->where('user_id', $patient->id)->first();
    expect($profile)->not->toBeNull();
    expect($profile->created_by_user_id)->toBe($assistant->id);
    expect($profile->dni)->toBe('29876543');
    expect($profile->first_name)->toBe('Ana María');
    expect($profile->last_name)->toBe('Gómez Rivas');

    Notification::assertSentTo(
        $patient,
        PatientPasswordSetupNotification::class,
        function (PatientPasswordSetupNotification $notification) use ($patient): bool {
            $mail = $notification->toMail($patient);

            expect($mail->actionUrl)->toContain('/reset-password/');
            expect($mail->actionUrl)->toContain(urlencode('nuevo.paciente@example.com'));

            $renderedLines = implode(' ', $mail->introLines).' '.implode(' ', $mail->outroLines);
            expect($renderedLines)->not->toContain('Tu contraseña temporal es:');

            return true;
        },
    );

    // Check uniqueness endpoints now report true
    $this->actingAs($assistant)
        ->getJson('/dashboard/asistencial/patient-registration/check-email?email=nuevo.paciente@example.com')
        ->assertSuccessful()
        ->assertJson(['exists' => true]);

    $this->actingAs($assistant)
        ->getJson('/dashboard/asistencial/patient-registration/check-dni?dni=29876543')
        ->assertSuccessful()
        ->assertJson(['exists' => true]);
});

it('completes the external password reset flow and marks password_updated true', function () {
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create([
        'email' => 'reset.flow@example.com',
        'password' => Hash::make('TempRandom!123456'),
        'password_updated' => false,
        'requires_profile_completion' => false,
        'active_role_id' => $patientRole->id,
        'email_verified_at' => now(),
    ]);
    $patient->roles()->sync([$patientRole->id]);

    $token = Password::broker()->createToken($patient);

    $this->get(route('password.reset', ['token' => $token, 'email' => $patient->email]))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('auth/ResetPassword')
            ->where('email', 'reset.flow@example.com')
            ->has('passwordRules')
        );

    $newPassword = 'NewStrong!Password2026';

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'reset.flow@example.com',
        'password' => $newPassword,
        'password_confirmation' => $newPassword,
    ])->assertRedirect(route('login'));

    $patient->refresh();
    expect($patient->password_updated)->toBeTrue();
    expect(Hash::check($newPassword, $patient->password))->toBeTrue();
});

it('rejects duplicate email, duplicate dni, or non-numeric dni', function () {
    $assistant = User::factory()->asistencial()->create([
        'email' => fake()->unique()->safeEmail(),
        'email_verified_at' => now(),
    ]);

    $existing = User::factory()->paciente()->create([
        'email' => 'duplicado@example.com',
    ]);
    UsersProfile::factory()->create([
        'user_id' => $existing->id,
        'created_by_user_id' => $assistant->id,
        'dni' => '11223344',
    ]);

    $this->actingAs($assistant)
        ->post('/dashboard/asistencial/patient-registration', [
            'email' => 'duplicado@example.com',
            'first_name' => 'Carlos',
            'last_name' => 'Mendoza',
            'nacionality' => 'V',
            'dni' => '11223344',
            'birth_date' => '1990-01-01',
            'gender' => 'M',
            'phone_mobile' => '04140000000',
        ])
        ->assertSessionHasErrors(['email', 'dni']);

    $this->actingAs($assistant)
        ->post('/dashboard/asistencial/patient-registration', [
            'email' => 'otro@example.com',
            'first_name' => 'Carlos',
            'last_name' => 'Mendoza',
            'nacionality' => 'V',
            'dni' => 'ABC123',
            'birth_date' => '1990-01-01',
            'gender' => 'M',
            'phone_mobile' => '04140000000',
        ])
        ->assertSessionHasErrors(['dni']);
});
