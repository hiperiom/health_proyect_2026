<?php

use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard'));
});

test('users with a single role are redirected to the dashboard', function () {
    $user = User::factory()->create();
    $role = Role::where('slug', 'doctor')->firstOrCreate([
        'slug' => 'doctor',
    ], [
        'name' => 'Doctor',
    ]);
    $user->roles()->attach($role->id);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard'));
});

test('users with multiple roles are redirected to role selection', function () {
    $user = User::factory()->create();
    $doctorRole = Role::where('slug', 'doctor')->firstOrCreate([
        'slug' => 'doctor',
    ], [
        'name' => 'Doctor',
    ]);
    $pacienteRole = Role::where('slug', 'paciente')->firstOrCreate([
        'slug' => 'paciente',
    ], [
        'name' => 'Paciente',
    ]);
    $user->roles()->attach([$doctorRole->id, $pacienteRole->id]);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('role.selection'));
});

test('role selection page receives the active role when previously selected', function () {
    $user = User::factory()->create();
    $doctorRole = Role::where('slug', 'doctor')->firstOrCreate([
        'slug' => 'doctor',
    ], [
        'name' => 'Doctor',
    ]);
    $pacienteRole = Role::where('slug', 'paciente')->firstOrCreate([
        'slug' => 'paciente',
    ], [
        'name' => 'Paciente',
    ]);
    $user->roles()->attach([$doctorRole->id, $pacienteRole->id]);
    $user->update(['active_role_id' => $doctorRole->id]);

    $this->actingAs($user);

    $response = $this->get(route('role.selection'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('active_role_id', $doctorRole->id)
    );
});

test('users with multiple roles and no active role are redirected to role selection when accessing dashboard', function () {
    $user = User::factory()->create();
    $doctorRole = Role::where('slug', 'doctor')->firstOrCreate([
        'slug' => 'doctor',
    ], [
        'name' => 'Doctor',
    ]);
    $pacienteRole = Role::where('slug', 'paciente')->firstOrCreate([
        'slug' => 'paciente',
    ], [
        'name' => 'Paciente',
    ]);
    $user->roles()->attach([$doctorRole->id, $pacienteRole->id]);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertRedirect(route('role.selection'));
});

test('users with multiple roles and an active role can access dashboard', function () {
    $user = User::factory()->create();
    $doctorRole = Role::where('slug', 'doctor')->firstOrCreate([
        'slug' => 'doctor',
    ], [
        'name' => 'Doctor',
    ]);
    $pacienteRole = Role::where('slug', 'paciente')->firstOrCreate([
        'slug' => 'paciente',
    ], [
        'name' => 'Paciente',
    ]);
    $user->roles()->attach([$doctorRole->id, $pacienteRole->id]);
    $user->update(['active_role_id' => $doctorRole->id]);

    $doctorDashboardModule = Module::query()->firstOrCreate(
        ['name' => 'doctor-dashboard'],
        ['display_name' => 'Dashboard Doctores']
    );
    $doctorRole->modules()->syncWithoutDetaching([$doctorDashboardModule->id]);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk();
});

test('users with multiple roles can select a role and continue to dashboard', function () {
    $user = User::factory()->create();
    $doctorRole = Role::where('slug', 'doctor')->firstOrCreate([
        'slug' => 'doctor',
    ], [
        'name' => 'Doctor',
    ]);
    $pacienteRole = Role::where('slug', 'paciente')->firstOrCreate([
        'slug' => 'paciente',
    ], [
        'name' => 'Paciente',
    ]);
    $user->roles()->attach([$doctorRole->id, $pacienteRole->id]);

    $this->actingAs($user);

    $response = $this->post(route('role.selection.store'), [
        'role_id' => $doctorRole->id,
    ]);

    $response->assertRedirect(route('dashboard'));
    expect($user->fresh()->active_role_id)->toBe($doctorRole->id);
});

test('users with multiple roles cannot select an unauthorized role', function () {
    $user = User::factory()->create();
    $doctorRole = Role::where('slug', 'doctor')->firstOrCreate([
        'slug' => 'doctor',
    ], [
        'name' => 'Doctor',
    ]);
    $pacienteRole = Role::where('slug', 'paciente')->firstOrCreate([
        'slug' => 'paciente',
    ], [
        'name' => 'Paciente',
    ]);
    $user->roles()->attach($pacienteRole->id);

    $this->actingAs($user);

    $response = $this->post(route('role.selection.store'), [
        'role_id' => $doctorRole->id,
    ]);

    $response->assertRedirect(route('role.selection'));
    expect($user->fresh()->active_role_id)->toBeNull();
});

test('passkey login response redirects to the dashboard', function () {
    $user = User::factory()->create();

    $request = Request::create(route('login', absolute: false), 'GET', server: [
        'HTTP_ACCEPT' => 'application/json',
    ]);
    $request->setLaravelSession($this->app['session.store']);
    $request->setUserResolver(fn () => $user);

    $jsonResponse = app(PasskeyLoginResponse::class)->toResponse($request);

    expect($jsonResponse->getData()->redirect)->toBe(route('dashboard'));
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    if (! Features::canManageTwoFactorAuthentication()) {
        $this->markTestSkipped('Two-factor authentication is not enabled.');
    }

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $this->assertGuest();
    $response->assertRedirect(route('home'));
});

test('users are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('superuser is redirected to role selection on login and can choose any system role', function () {
    $superuser = User::factory()->superusuario()->create([
        'email' => 'super.selector@test.com',
        'password' => 'password',
    ]);

    $doctorRole = Role::query()->firstOrCreate(
        ['slug' => 'doctor'],
        ['name' => 'Doctor']
    );
    Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $response = $this->post(route('login.store'), [
        'email' => $superuser->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('role.selection'));

    $this->get(route('role.selection'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('auth/RoleSelect')
            ->has('roles')
        );

    $this->post(route('role.selection.store'), [
        'role_id' => $doctorRole->id,
    ])->assertRedirect(route('dashboard'));

    $freshSuperuser = $superuser->fresh();
    expect($freshSuperuser->active_role_id)->toBe($doctorRole->id)
        ->and($freshSuperuser->activeRole?->slug)->toBe('doctor');

    $superuserRole = Role::query()->where('slug', Role::SUPERUSER_SLUG)->firstOrFail();

    $this->post(route('switch-role'), [
        'role_id' => $superuserRole->id,
    ])->assertRedirect(route('dashboard'));

    expect($superuser->fresh()->activeRole?->slug)->toBe(Role::SUPERUSER_SLUG);
});

test('user without assigned role gets clear 403 on dashboard and can sign out to login as superusuario', function () {
    $rolelessUser = User::factory()->create([
        'email' => 'sinrol@test.com',
        'password' => 'password',
    ]);

    $superuser = User::factory()->superusuario()->create([
        'email' => 'super.after.logout@test.com',
        'password' => 'password',
    ]);

    $this->actingAs($rolelessUser)
        ->get(route('dashboard'))
        ->assertForbidden()
        ->assertInertia(fn ($page) => $page
            ->component('errors/ErrorPage')
            ->where('status', 403)
            ->where('message', 'Tu cuenta no tiene un rol asignado. Contacta a un administrador o cierra sesión para ingresar con otra cuenta.'));

    $this->post(route('logout'))
        ->assertRedirect(route('home'));

    $this->assertGuest();

    $this->post(route('login.store'), [
        'email' => $superuser->email,
        'password' => 'password',
    ])
        ->assertRedirect(route('role.selection'));

    $this->assertAuthenticatedAs($superuser);
});
