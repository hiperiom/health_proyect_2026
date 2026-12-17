<?php

use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\UserStatus;
use App\Models\Municipality;
use App\Models\State;
use App\Models\User;
use App\Models\UsersProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});

test('profile page exposes extended user profile fields and catalogs', function () {
    $state = State::query()->create(['name' => 'Miranda', 'value' => 'miranda', 'is_active' => true]);
    $municipality = Municipality::query()->create([
        'name' => 'Chacao',
        'value' => 'chacao',
        'state_id' => $state->id,
        'is_active' => true,
    ]);

    $user = User::factory()->create(['name' => 'Ana Méndez']);
    UsersProfile::query()->create([
        'user_id' => $user->id,
        'created_by_user_id' => $user->id,
        'first_name' => 'Ana',
        'last_name' => 'Méndez',
        'nacionality' => Nacionality::Venezuelan->value,
        'dni' => '19555444',
        'birth_date' => '1991-06-15',
        'gender' => Gender::Female->value,
        'phone_mobile' => '04141112233',
        'phone_landline' => '02129998877',
        'state_id' => $state->id,
        'municipality_id' => $municipality->id,
        'address' => 'Av. Francisco de Miranda',
    ]);

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/Profile')
            ->where('profile.firstName', 'Ana')
            ->where('profile.lastName', 'Méndez')
            ->where('profile.dni', '19555444')
            ->where('profile.stateId', $state->id)
            ->where('profile.municipalityId', $municipality->id)
            ->where('profile.address', 'Av. Francisco de Miranda')
            ->has('availableNacionalities')
            ->has('availableGenders')
            ->has('availableStates')
            ->has('availableMunicipalities')
        );
});

test('full profile creation and update computes user name from first_name and last_name and ignores status tampering', function () {
    $state = State::query()->create(['name' => 'Carabobo', 'value' => 'carabobo', 'is_active' => true]);
    $municipality = Municipality::query()->create([
        'name' => 'Valencia',
        'value' => 'valencia',
        'state_id' => $state->id,
        'is_active' => true,
    ]);

    $user = User::factory()->create([
        'name' => 'Nombre Viejo',
        'status' => UserStatus::Active,
    ]);

    // First save creates UsersProfile and derives users.name from first_name + last_name
    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Intento Manipulado',
            'email' => $user->email,
            'status' => UserStatus::Inactive->value,
            'first_name' => 'Carlos',
            'last_name' => 'Rodríguez',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '21333444',
            'birth_date' => '1990-02-20',
            'gender' => Gender::Male->value,
            'phone_mobile' => '04125556677',
            'phone_landline' => '02418889900',
            'state_id' => $state->id,
            'municipality_id' => $municipality->id,
            'address' => 'Urb. El Viñedo',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();
    $profile = $user->usersProfile()->firstOrFail();

    expect($user->name)->toBe('Carlos Rodríguez')
        ->and($user->status)->toBe(UserStatus::Active)
        ->and($profile->first_name)->toBe('Carlos')
        ->and($profile->last_name)->toBe('Rodríguez')
        ->and($profile->dni)->toBe('21333444')
        ->and($profile->state_id)->toBe($state->id)
        ->and($profile->municipality_id)->toBe($municipality->id)
        ->and($profile->address)->toBe('Urb. El Viñedo');

    // Clearing state_id also clears municipality_id on update
    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'email' => $user->email,
            'first_name' => 'Carlos Alberto',
            'last_name' => 'Rodríguez Silva',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '21333444',
            'birth_date' => '1990-02-20',
            'gender' => Gender::Male->value,
            'phone_mobile' => '04125556677',
            'phone_landline' => '',
            'state_id' => '',
            'municipality_id' => $municipality->id,
            'address' => '',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();
    $profile->refresh();

    expect($user->name)->toBe('Carlos Alberto Rodríguez Silva')
        ->and($profile->state_id)->toBeNull()
        ->and($profile->municipality_id)->toBeNull()
        ->and($profile->phone_landline)->toBeNull()
        ->and($profile->address)->toBeNull();
});

test('profile update validates unique dni and municipality matching state', function () {
    $stateA = State::query()->create(['name' => 'Zulia', 'value' => 'zulia', 'is_active' => true]);
    $stateB = State::query()->create(['name' => 'Aragua', 'value' => 'aragua', 'is_active' => true]);
    $municipalityB = Municipality::query()->create([
        'name' => 'Girardot',
        'value' => 'girardot',
        'state_id' => $stateB->id,
        'is_active' => true,
    ]);

    $otherUser = User::factory()->create();
    UsersProfile::query()->create([
        'user_id' => $otherUser->id,
        'created_by_user_id' => $otherUser->id,
        'first_name' => 'Otro',
        'last_name' => 'Usuario',
        'nacionality' => Nacionality::Venezuelan->value,
        'dni' => '88776655',
        'birth_date' => '1985-01-10',
        'gender' => Gender::Male->value,
        'phone_mobile' => '04161234567',
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'email' => $user->email,
            'first_name' => 'Luis',
            'last_name' => 'Gómez',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '88776655',
            'birth_date' => '1992-05-05',
            'gender' => Gender::Male->value,
            'phone_mobile' => '04141234567',
            'state_id' => $stateA->id,
            'municipality_id' => $municipalityB->id,
        ])
        ->assertSessionHasErrors(['dni', 'municipality_id']);
});

test('self-service check-email and check-dni ignore own user and detect other users', function () {
    $otherUser = User::factory()->create(['email' => 'ocupado@example.com']);
    UsersProfile::query()->create([
        'user_id' => $otherUser->id,
        'created_by_user_id' => $otherUser->id,
        'first_name' => 'Elena',
        'last_name' => 'Torres',
        'nacionality' => Nacionality::Venezuelan->value,
        'dni' => '77665544',
        'birth_date' => '1987-07-07',
        'gender' => Gender::Female->value,
        'phone_mobile' => '04129990000',
    ]);

    $user = User::factory()->create(['email' => 'mio@example.com']);
    UsersProfile::query()->create([
        'user_id' => $user->id,
        'created_by_user_id' => $user->id,
        'first_name' => 'Mario',
        'last_name' => 'Díaz',
        'nacionality' => Nacionality::Venezuelan->value,
        'dni' => '11223344',
        'birth_date' => '1989-09-09',
        'gender' => Gender::Male->value,
        'phone_mobile' => '04128887766',
    ]);

    $this->actingAs($user)
        ->getJson('/settings/profile/check-email?email=mio@example.com')
        ->assertOk()
        ->assertJson(['exists' => false]);

    $this->actingAs($user)
        ->getJson('/settings/profile/check-email?email=ocupado@example.com')
        ->assertOk()
        ->assertJson(['exists' => true]);

    $this->actingAs($user)
        ->getJson('/settings/profile/check-dni?dni=11223344')
        ->assertOk()
        ->assertJson(['exists' => false]);

    $this->actingAs($user)
        ->getJson('/settings/profile/check-dni?dni=77665544')
        ->assertOk()
        ->assertJson(['exists' => true]);
});

test('user can upload and remove own profile photo', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $profile = UsersProfile::query()->create([
        'user_id' => $user->id,
        'created_by_user_id' => $user->id,
        'first_name' => 'Sofía',
        'last_name' => 'Castro',
        'nacionality' => Nacionality::Venezuelan->value,
        'dni' => '33445566',
        'birth_date' => '1995-11-11',
        'gender' => Gender::Female->value,
        'phone_mobile' => '04241112233',
    ]);

    $image = UploadedFile::fake()->image('avatar.jpg', 400, 400);

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->post(route('profile.photo.store'), ['photo' => $image])
        ->assertRedirect(route('profile.edit'));

    $profile->refresh();
    expect($profile->photo_path)->not->toBeNull();
    Storage::disk('public')->assertExists((string) $profile->photo_path);

    $storedPath = (string) $profile->photo_path;

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.photo.destroy'))
        ->assertRedirect(route('profile.edit'));

    $profile->refresh();
    expect($profile->photo_path)->toBeNull();
    Storage::disk('public')->assertMissing($storedPath);
});
