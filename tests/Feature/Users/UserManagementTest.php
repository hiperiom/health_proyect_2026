<?php

use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Module;
use App\Models\Municipality;
use App\Models\Permission;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Models\UsersProfile;
use App\Notifications\AccountPasswordSetupNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Notification::fake();
});

function usersRoute(string $name, array $params = [], string $role = 'administrador'): string
{
    return route($name, array_merge(['role' => $role], $params));
}

function createAuthorizedUsersActor(bool $asSuperuser = true, ?string $email = null): User
{
    $slug = $asSuperuser ? Role::SUPERUSER_SLUG : 'administrador';
    $name = $asSuperuser ? 'Superusuario' : 'Administrador';

    $role = Role::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $name],
    );

    $module = Module::query()->firstOrCreate(
        ['name' => 'users'],
        ['display_name' => 'Usuarios', 'description' => 'Gestión de usuarios'],
    );
    $role->modules()->syncWithoutDetaching([$module->id]);

    $permissionSlugs = ['users.read', 'users.create', 'users.update', 'users.delete', 'users.assignRole', 'users.resetPassword'];
    $permissionIds = [];
    foreach ($permissionSlugs as $permSlug) {
        $perm = Permission::query()->firstOrCreate(
            ['slug' => $permSlug],
            ['name' => $permSlug, 'module' => 'users'],
        );
        $permissionIds[] = $perm->id;
    }

    $attributes = ['active_role_id' => $role->id];
    if ($email !== null) {
        $attributes['email'] = $email;
    }

    $actor = User::factory()->create($attributes);
    $actor->roles()->sync([$role->id]);
    $actor->permissions()->syncWithoutDetaching($permissionIds);

    return $actor;
}

/**
 * Payload válido base para el formulario fusionado de usuarios.
 *
 * @return array<string, mixed>
 */
function validUserPayload(array $overrides = []): array
{
    return array_merge([
        'email' => 'nuevo.usuario@example.com',
        'status' => UserStatus::Active->value,
        'first_name' => 'Juan',
        'last_name' => 'Pérez',
        'nacionality' => Nacionality::Venezuelan->value,
        'dni' => '12345678',
        'birth_date' => '1990-05-15',
        'gender' => Gender::Male->value,
        'phone_mobile' => '04141234567',
        'phone_landline' => '',
    ], $overrides);
}

test('store creates a user with the user profile and default paciente role', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($admin)
        ->post(usersRoute('users.store'), validUserPayload())
        ->assertRedirect(usersRoute('users.index'))
        ->assertSessionMissing('inertia.flash_data.temporary_password');

    $created = User::query()->where('email', 'nuevo.usuario@example.com')->firstOrFail();

    $this->assertDatabaseHas('users', [
        'id' => $created->id,
        'name' => 'Juan Pérez',
        'email' => 'nuevo.usuario@example.com',
        'status' => UserStatus::Active->value,
    ]);

    $this->assertDatabaseHas('users_profiles', [
        'user_id' => $created->id,
        'first_name' => 'Juan',
        'last_name' => 'Pérez',
        'dni' => '12345678',
    ]);

    $this->assertTrue(
        $created->roles()->where('slug', UserRole::Paciente->value)->exists()
    );

    Notification::assertSentTo($created, AccountPasswordSetupNotification::class);
});

test('store fails validation when required fields are missing', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($admin)
        ->post(usersRoute('users.store'), [])
        ->assertSessionHasErrors([
            'email',
            'status',
            'first_name',
            'last_name',
            'nacionality',
            'dni',
            'birth_date',
            'gender',
            'phone_mobile',
        ]);
});

test('store fails when the email is already taken', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($admin)
        ->post(usersRoute('users.store'), validUserPayload(['email' => $admin->email]))
        ->assertSessionHasErrors('email');
});

test('store fails when the dni is already taken', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);

    $existing = User::factory()->create();
    UsersProfile::factory()->create(['dni' => '99887766', 'user_id' => $existing->id, 'created_by_user_id' => $admin->id]);

    $this->actingAs($admin)
        ->post(usersRoute('users.store'), validUserPayload(['dni' => '99887766']))
        ->assertSessionHasErrors('dni');
});

test('store fails when birth_date is before the year 1900', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($admin)
        ->post(usersRoute('users.store'), validUserPayload(['birth_date' => '1899-12-31']))
        ->assertSessionHasErrors('birth_date');
});

test('store fails when birth_date is after the current year', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $nextYear = ((int) date('Y')) + 1;

    $this->actingAs($admin)
        ->post(usersRoute('users.store'), validUserPayload(['birth_date' => $nextYear.'-01-01']))
        ->assertSessionHasErrors('birth_date');
});

test('update edits the user account and the user profile', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $user = User::factory()->create([
        'status' => UserStatus::Active->value,
    ]);
    $profile = UsersProfile::factory()->create([
        'user_id' => $user->id,
        'created_by_user_id' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->patch(usersRoute('users.update', ['user' => $user]), [
            'email' => 'actualizado@example.com',
            'status' => UserStatus::Inactive->value,
            'first_name' => 'Carlos',
            'last_name' => 'Gómez',
            'nacionality' => Nacionality::Foreigner->value,
            'dni' => '87654321',
            'birth_date' => '1985-03-20',
            'gender' => Gender::Female->value,
            'phone_mobile' => '04241234567',
            'phone_landline' => '02121234567',
        ])
        ->assertRedirect(usersRoute('users.index'));

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'name' => 'Carlos Gómez',
        'email' => 'actualizado@example.com',
        'status' => UserStatus::Inactive->value,
    ]);

    $this->assertDatabaseHas('users_profiles', [
        'id' => $profile->id,
        'first_name' => 'Carlos',
        'last_name' => 'Gómez',
        'dni' => '87654321',
        'phone_landline' => '02121234567',
    ]);
});

test('admin can reset another user password and send password setup notification', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $user = User::factory()->create();
    $originalHash = $user->password;

    $this->actingAs($admin)
        ->patch(usersRoute('users.reset-password', ['user' => $user]))
        ->assertRedirect(usersRoute('users.index'));

    Notification::assertSentTo($user, AccountPasswordSetupNotification::class);
    $this->assertNotSame($originalHash, $user->refresh()->password);
    $this->assertFalse($user->password_updated);
});

test('user cannot reset their own password', function () {
    $user = createAuthorizedUsersActor(asSuperuser: false);
    $originalHash = $user->password;

    $this->actingAs($user)
        ->patch(usersRoute('users.reset-password', ['user' => $user]))
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    Notification::assertNothingSent();
    $this->assertSame($originalHash, $user->refresh()->password);
});

test('non-superuser cannot reset a superuser password', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $superuser = User::factory()->superusuario()->create(['email' => 'super.uno@test.com']);
    $originalHash = $superuser->password;

    $this->actingAs($admin)
        ->patch(usersRoute('users.reset-password', ['user' => $superuser]))
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    Notification::assertNothingSent();
    $this->assertSame($originalHash, $superuser->refresh()->password);
});

test('user cannot delete their own account', function () {
    $user = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($user)
        ->delete(usersRoute('users.destroy', ['user' => $user]))
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->assertDatabaseHas('users', ['id' => $user->id]);
});

test('non-superuser cannot delete a superuser', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $superuser = User::factory()->superusuario()->create(['email' => 'super.dos@test.com']);

    $this->actingAs($admin)
        ->delete(usersRoute('users.destroy', ['user' => $superuser]))
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->assertDatabaseHas('users', ['id' => $superuser->id]);
});

test('superuser can delete another superuser when more than one exists', function () {
    $actingSuperuser = createAuthorizedUsersActor(asSuperuser: true, email: 'super.actor@test.com');
    $targetSuperuser = User::factory()->superusuario()->create(['email' => 'super.target@test.com']);

    $this->actingAs($actingSuperuser)
        ->delete(usersRoute('users.destroy', ['user' => $targetSuperuser], Role::SUPERUSER_SLUG))
        ->assertRedirect(usersRoute('users.index', [], Role::SUPERUSER_SLUG));

    $this->assertDatabaseMissing('users', ['id' => $targetSuperuser->id]);
});

test('superuser cannot remove their own superuser role', function () {
    $superuser = createAuthorizedUsersActor(asSuperuser: true, email: 'super.tres@test.com');
    $paciente = Role::query()->where('slug', UserRole::Paciente->value)->firstOrFail();

    $this->actingAs($superuser)
        ->patch(usersRoute('users.assignRoles', ['user' => $superuser], Role::SUPERUSER_SLUG), [
            'role_ids' => [$paciente->id],
        ])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->assertTrue(
        $superuser->refresh()->roles()->where('slug', UserRole::Superusuario->value)->exists()
    );
});

test('superuser can remove the superuser role from another superuser when more than one exists', function () {
    $actingSuperuser = createAuthorizedUsersActor(asSuperuser: true, email: 'super.actor2@test.com');
    $targetSuperuser = User::factory()->superusuario()->create(['email' => 'super.target2@test.com']);
    $paciente = Role::query()->where('slug', UserRole::Paciente->value)->firstOrFail();

    $this->actingAs($actingSuperuser)
        ->patch(usersRoute('users.assignRoles', ['user' => $targetSuperuser], Role::SUPERUSER_SLUG), [
            'role_ids' => [$paciente->id],
        ])
        ->assertRedirect(usersRoute('users.index', [], Role::SUPERUSER_SLUG));

    $this->assertFalse(
        $targetSuperuser->refresh()->roles()->where('slug', UserRole::Superusuario->value)->exists()
    );
});

test('non-superuser cannot assign the superuser role', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $user = User::factory()->create();
    $superuserRole = Role::query()->where('slug', UserRole::Superusuario->value)->firstOrFail();

    $this->actingAs($admin)
        ->patch(usersRoute('users.assignRoles', ['user' => $user]), [
            'role_ids' => [$superuserRole->id],
        ])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->assertFalse(
        $user->refresh()->roles()->where('slug', UserRole::Superusuario->value)->exists()
    );
});

test('user cannot deactivate their own account', function () {
    $user = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($user)
        ->patch(usersRoute('users.update', ['user' => $user]), [
            'status' => UserStatus::Inactive->value,
        ])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->assertSame(UserStatus::Active, $user->refresh()->status);
});

test('non-superuser cannot deactivate the last active superuser', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $superuser = User::factory()->superusuario()->create(['email' => 'super.cuatro@test.com']);

    $this->actingAs($admin)
        ->patch(usersRoute('users.update', ['user' => $superuser]), [
            'status' => UserStatus::Inactive->value,
        ])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->assertSame(UserStatus::Active, $superuser->refresh()->status);
});

test('non-superuser cannot change the roles of a superuser through update', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $superuser = User::factory()->superusuario()->create(['email' => 'super.cinco@test.com']);
    $paciente = Role::query()->where('slug', UserRole::Paciente->value)->firstOrFail();

    $this->actingAs($admin)
        ->patch(usersRoute('users.update', ['user' => $superuser]), [
            'role_ids' => [$paciente->id],
        ])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->assertTrue(
        $superuser->refresh()->roles()->where('slug', UserRole::Superusuario->value)->exists()
    );
});

test('user role is updated through the pivot table', function () {
    $user = User::factory()->create();
    $paciente = Role::query()->where('slug', UserRole::Paciente->value)->firstOrFail();
    $user->roles()->attach($paciente);

    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $doctorRole = Role::query()->where('slug', UserRole::Doctor->value)->firstOrFail();

    $this->actingAs($admin)
        ->patch(usersRoute('users.update', ['user' => $user]), [
            'role_ids' => [$doctorRole->id],
        ])
        ->assertRedirect(usersRoute('users.index'));

    $this->assertTrue(
        $user->fresh()->roles()->where('slug', UserRole::Doctor->value)->exists()
    );

    $this->assertFalse(
        $user->fresh()->roles()->where('slug', UserRole::Paciente->value)->exists()
    );
});

test('users can be filtered by role slug in the index', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $doctorRole = Role::query()->where('slug', UserRole::Doctor->value)->firstOrFail();
    $pacienteRole = Role::query()->where('slug', UserRole::Paciente->value)->firstOrFail();

    $doctor = User::factory()->create();
    $doctor->roles()->attach($doctorRole);

    $paciente = User::factory()->create();
    $paciente->roles()->attach($pacienteRole);

    $this->actingAs($admin)
        ->get(usersRoute('users.index').'?role='.UserRole::Doctor->value)
        ->assertInertia(fn ($page) => $page
            ->where('filters.role', UserRole::Doctor->value)
            ->has('items.data', 1)
            ->where('items.data.0.id', $doctor->id)
        );
});

test('index exposes role filter options with slug values', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($admin)
        ->get(usersRoute('users.index'))
        ->assertInertia(fn ($page) => $page
            ->where('availableRoles.0.value', UserRole::Paciente->value)
            ->where('availableRoles.1.value', UserRole::Doctor->value)
        );
});

test('index returns user fields and select options', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($admin)
        ->get(usersRoute('users.index'))
        ->assertInertia(fn ($page) => $page
            ->has('items')
            ->has('availableStatuses')
            ->has('availableNacionalities')
            ->has('availableGenders')
        );
});

test('check-email returns exists false for a new email', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($admin)
        ->get(usersRoute('users.check-email', ['email' => 'nuevo@example.com']))
        ->assertOk()
        ->assertJson(['exists' => false]);
});

test('check-email returns exists true for a taken email', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($admin)
        ->get(usersRoute('users.check-email', ['email' => $admin->email]))
        ->assertOk()
        ->assertJson(['exists' => true]);
});

test('check-email ignores the provided user id', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($admin)
        ->get(usersRoute('users.check-email', ['email' => $admin->email, 'ignore_id' => $admin->id]))
        ->assertOk()
        ->assertJson(['exists' => false]);
});

test('check-email requires a valid email parameter', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($admin)
        ->get(usersRoute('users.check-email'))
        ->assertSessionHasErrors('email');
});

test('check-email redirects guests to the login page', function () {
    $this->get(usersRoute('users.check-email', ['email' => 'test@example.com']))
        ->assertRedirect('/login');
});

test('admin can upload a user profile photo', function () {
    Storage::fake('public');

    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $user = User::factory()->create();
    $profile = UsersProfile::factory()->create([
        'user_id' => $user->id,
        'created_by_user_id' => $admin->id,
    ]);

    $file = UploadedFile::fake()->image('foto.png', 512, 512);

    $this->actingAs($admin)
        ->post(usersRoute('users.photo.store', ['user' => $user]), ['photo' => $file])
        ->assertRedirect();

    $this->assertNotSame(null, $profile->refresh()->photo_path);
    Storage::disk('public')->assertExists($profile->photo_path);

    $this->assertDatabaseHas('audit_logs', [
        'target_resource' => 'users.photo.store',
        'action' => 'INSERT',
    ]);
});

test('admin can remove a user profile photo', function () {
    Storage::fake('public');

    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $user = User::factory()->create();
    $profile = UsersProfile::factory()->create([
        'user_id' => $user->id,
        'created_by_user_id' => $admin->id,
        'photo_path' => 'users-profiles/photos/old.png',
    ]);
    Storage::disk('public')->put($profile->photo_path, 'fake-content');

    $this->actingAs($admin)
        ->delete(usersRoute('users.photo.destroy', ['user' => $user]))
        ->assertRedirect();

    $this->assertSame(null, $profile->refresh()->photo_path);
    Storage::disk('public')->assertMissing($profile->photo_path);
});

test('photo upload is rejected for unsupported formats', function () {
    Storage::fake('public');

    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $user = User::factory()->create();
    UsersProfile::factory()->create([
        'user_id' => $user->id,
        'created_by_user_id' => $admin->id,
    ]);

    $file = UploadedFile::fake()->create('documento.txt', 100, 'text/plain');

    $this->actingAs($admin)
        ->post(usersRoute('users.photo.store', ['user' => $user]), ['photo' => $file])
        ->assertSessionHasErrors('photo');
});

test('edit page includes paginated items and filters alongside the edited user', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $user = User::factory()->create();

    $this->actingAs($admin)
        ->get(usersRoute('users.edit', ['user' => $user]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('users/Index')
            ->where('item.id', $user->id)
            ->has('items.data')
            ->has('filters')
        );
});

test('assign roles requires at least one role', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $user = User::factory()->create();
    $paciente = Role::query()->where('slug', UserRole::Paciente->value)->firstOrFail();
    $user->roles()->sync([$paciente->id]);

    $this->actingAs($admin)
        ->patch(usersRoute('users.assignRoles', ['user' => $user]), [
            'role_ids' => [],
        ])
        ->assertSessionHasErrors('role_ids');

    $this->assertTrue(
        $user->refresh()->roles()->where('slug', UserRole::Paciente->value)->exists()
    );
});

test('store and update reject non-numeric dni values', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);

    $this->actingAs($admin)
        ->post(usersRoute('users.store'), validUserPayload(['dni' => 'abc123']))
        ->assertSessionHasErrors('dni');

    $user = User::factory()->create();
    UsersProfile::factory()->create([
        'user_id' => $user->id,
        'created_by_user_id' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->patch(usersRoute('users.update', ['user' => $user]), ['dni' => 'abc123'])
        ->assertSessionHasErrors('dni');

    $this->actingAs($admin)
        ->get(usersRoute('users.check-dni', ['dni' => 'abc123']))
        ->assertSessionHasErrors('dni');
});

test('update clears municipality_id when state_id or municipality_id is emptied', function () {
    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $state = State::query()->create(['name' => 'Zulia', 'is_active' => true]);
    $municipality = Municipality::query()->create([
        'state_id' => $state->id,
        'name' => 'Maracaibo',
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $profile = UsersProfile::factory()->create([
        'user_id' => $user->id,
        'created_by_user_id' => $admin->id,
        'state_id' => $state->id,
        'municipality_id' => $municipality->id,
    ]);

    $this->actingAs($admin)
        ->patch(usersRoute('users.update', ['user' => $user]), [
            'state_id' => '',
            'municipality_id' => '',
        ])
        ->assertRedirect(usersRoute('users.index'));

    $this->assertDatabaseHas('users_profiles', [
        'id' => $profile->id,
        'state_id' => null,
        'municipality_id' => null,
    ]);
});

test('photo upload returns an error toast when user has no profile yet', function () {
    Storage::fake('public');

    $admin = createAuthorizedUsersActor(asSuperuser: false);
    $user = User::factory()->create();
    $file = UploadedFile::fake()->image('foto.png', 512, 512);

    $this->actingAs($admin)
        ->post(usersRoute('users.photo.store', ['user' => $user]), ['photo' => $file])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');
});
