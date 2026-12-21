<?php

use App\Enums\UserStatus;
use App\Models\Ambulatory;
use App\Models\HealthCenter;
use App\Models\PasswordResetCode;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\PasswordResetCodeNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
});

/**
 * Capture the plain 6-digit OTP code sent via PasswordResetCodeNotification.
 */
function captureResetCodeFor(User $user): string
{
    $capturedCode = '';

    Notification::assertSentTo($user, PasswordResetCodeNotification::class, function (PasswordResetCodeNotification $notification) use (&$capturedCode): bool {
        $capturedCode = $notification->code;

        return strlen($capturedCode) === 6 && ctype_digit($capturedCode);
    });

    return $capturedCode;
}

test('forgot password screen renders in request step for guests', function () {
    $this->get(route('password.request'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ForgotPassword')
            ->where('step', 'request')
            ->where('maskedEmail', null)
            ->where('resendCooldownSeconds', 0)
            ->where('expiresInMinutes', 15));
});

test('authenticated users are redirected away from forgot password screen', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('password.request'))
        ->assertRedirect();
});

test('user can complete the full three step password recovery flow in place', function () {
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'brandon@email.com',
        'password' => Hash::make('OldPassword1!'),
        'password_updated' => false,
    ]);

    Event::fake([PasswordReset::class]);

    $originalRememberToken = $user->remember_token;

    if (Schema::hasTable('sessions')) {
        DB::table('sessions')->insert([
            'id' => 'existing-session-id',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Pest',
            'payload' => base64_encode('test'),
            'last_activity' => now()->getTimestamp(),
        ]);
    }

    $this->post(route('password.email'), ['email' => 'brandon@email.com'])
        ->assertRedirect(route('password.request'));

    $code = captureResetCodeFor($user);

    $this->get(route('password.request'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ForgotPassword')
            ->where('step', 'verify')
            ->where('maskedEmail', 'b***@email.com')
            ->where('expiresInMinutes', 15));

    // Simulate pasting code formatted with spaces and hyphen
    $formattedCode = substr($code, 0, 3).' - '.substr($code, 3, 3);

    $this->post(route('password.code.verify'), ['otp_code' => $formattedCode])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('password.request'));

    $this->get(route('password.request'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ForgotPassword')
            ->where('step', 'reset')
            ->where('maskedEmail', 'b***@email.com'));

    $newPassword = 'NewSecurePassword9!';

    $this->post(route('password.code.reset'), [
        'password' => $newPassword,
        'password_confirmation' => $newPassword,
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'))
        ->assertSessionMissing('password_recovery');

    $user->refresh();

    expect(Hash::check($newPassword, $user->password))->toBeTrue()
        ->and($user->password_updated)->toBeTrue()
        ->and($user->remember_token)->not->toBe($originalRememberToken);

    $record = PasswordResetCode::query()->where('user_id', $user->id)->firstOrFail();

    expect($record->isUsed())->toBeTrue()
        ->and($record->verification_token_hash)->toBeNull();

    if (Schema::hasTable('sessions')) {
        expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
    }

    Event::assertDispatched(PasswordReset::class, fn (PasswordReset $event): bool => $event->user->is($user));
});

test('all six official roles preserve roles permissions and active context after recovery', function (string $factoryState, string $expectedRoleSlug) {
    Notification::fake();

    $user = User::factory()->{$factoryState}()->create([
        'password' => Hash::make('OldPassword1!'),
        'requires_profile_completion' => $expectedRoleSlug === 'paciente',
    ]);

    $role = Role::query()->where('slug', $expectedRoleSlug)->firstOrFail();
    $permission = Permission::query()->firstOrCreate(
        ['slug' => 'recovery-test.read'],
        ['name' => 'Recovery Test Read', 'module' => 'recovery-test'],
    );
    $user->permissions()->syncWithoutDetaching([$permission->id]);

    $healthCenter = HealthCenter::query()->first();
    $ambulatory = Ambulatory::query()->first();

    $user->forceFill([
        'active_role_id' => $role->id,
        'active_health_center_id' => $healthCenter?->id,
        'active_ambulatory_id' => $ambulatory?->id,
    ])->save();

    $expectedRoles = $user->roles()->pluck('roles.id')->sort()->values()->all();
    $expectedPermissions = $user->permissions()->pluck('permissions.id')->sort()->values()->all();

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertRedirect(route('password.request'));

    $code = captureResetCodeFor($user);

    $this->post(route('password.code.verify'), ['otp_code' => $code])
        ->assertSessionHasNoErrors();

    $this->post(route('password.code.reset'), [
        'password' => 'RoleSafePass123!',
        'password_confirmation' => 'RoleSafePass123!',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    $user->refresh();

    expect(Hash::check('RoleSafePass123!', $user->password))->toBeTrue()
        ->and($user->roles()->pluck('roles.id')->sort()->values()->all())->toBe($expectedRoles)
        ->and($user->permissions()->pluck('permissions.id')->sort()->values()->all())->toBe($expectedPermissions)
        ->and($user->active_role_id)->toBe($role->id)
        ->and($user->active_health_center_id)->toBe($healthCenter?->id)
        ->and($user->active_ambulatory_id)->toBe($ambulatory?->id)
        ->and($user->requires_profile_completion)->toBe($expectedRoleSlug === 'paciente');
})->with([
    'superusuario' => ['superusuario', 'superusuario'],
    'administrador' => ['administrador', 'administrador'],
    'doctor' => ['doctor', 'doctor'],
    'enfermeria' => ['enfermeria', 'enfermeria'],
    'asistencial' => ['asistencial', 'asistencial'],
    'paciente' => ['paciente', 'paciente'],
]);

test('multi-role user preserves all assigned roles and active role after recovery', function () {
    Notification::fake();

    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);
    $adminRole = Role::query()->firstOrCreate(['slug' => 'administrador'], ['name' => 'Administrador']);

    $user = User::factory()->create([
        'email' => 'multirole@test.com',
        'active_role_id' => $doctorRole->id,
    ]);
    $user->roles()->sync([$doctorRole->id, $adminRole->id]);

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertRedirect(route('password.request'));

    $code = captureResetCodeFor($user);

    $this->post(route('password.code.verify'), ['otp_code' => $code])
        ->assertSessionHasNoErrors();

    $this->post(route('password.code.reset'), [
        'password' => 'MultiRolePass1!',
        'password_confirmation' => 'MultiRolePass1!',
    ])->assertSessionHasNoErrors();

    $user->refresh();

    expect($user->roles()->pluck('slug')->sort()->values()->all())->toBe(['administrador', 'doctor'])
        ->and($user->active_role_id)->toBe($doctorRole->id)
        ->and(Hash::check('MultiRolePass1!', $user->password))->toBeTrue();
});

test('nonexistent email behaves identically without sending mail or creating a code', function () {
    Notification::fake();

    $this->post(route('password.email'), ['email' => 'ghost@example.com'])
        ->assertRedirect(route('password.request'));

    Notification::assertNothingSent();
    expect(PasswordResetCode::query()->count())->toBe(0);

    $this->get(route('password.request'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('step', 'verify')
            ->where('maskedEmail', 'g***@example.com'));

    $this->post(route('password.code.verify'), ['otp_code' => '123456'])
        ->assertSessionHasErrors('otp_code');
});

test('dependent inactive and archived accounts cannot receive reset codes', function (array $attributes) {
    Notification::fake();

    $user = User::factory()->create($attributes);

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertRedirect(route('password.request'));

    Notification::assertNothingSent();
    expect(PasswordResetCode::query()->where('user_id', $user->id)->count())->toBe(0);
})->with([
    'dependent' => [['is_dependent_account' => true]],
    'inactive' => [['status' => UserStatus::Inactive]],
    'archived' => [['status' => UserStatus::Archived]],
]);

test('email input is trimmed and lowercased before issuing code', function () {
    Notification::fake();

    $user = User::factory()->create(['email' => 'doctor@test.com']);

    $this->post(route('password.email'), ['email' => '  Doctor@Test.COM  '])
        ->assertRedirect(route('password.request'));

    captureResetCodeFor($user);

    expect(PasswordResetCode::query()->where('email', 'doctor@test.com')->exists())->toBeTrue();
});

test('invalid otp code formats fail validation', function (string $invalidCode) {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    $this->post(route('password.code.verify'), ['otp_code' => $invalidCode])
        ->assertSessionHasErrors('otp_code');
})->with([
    'empty' => [''],
    'five digits' => ['12345'],
    'seven digits' => ['1234567'],
    'letters' => ['abcdef'],
]);

test('wrong otp attempts persist and lock the code after five failures', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);
    $realCode = captureResetCodeFor($user);
    $wrongCode = $realCode === '000000' ? '111111' : '000000';

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->post(route('password.code.verify'), ['otp_code' => $wrongCode])
            ->assertSessionHasErrors('otp_code');

        $record = PasswordResetCode::query()->where('user_id', $user->id)->firstOrFail();
        expect($record->attempts)->toBe($attempt);
    }

    $record = PasswordResetCode::query()->where('user_id', $user->id)->firstOrFail();
    expect($record->isUsed())->toBeTrue();

    // Even the real code must now be rejected on the 6th attempt
    $this->post(route('password.code.verify'), ['otp_code' => $realCode])
        ->assertSessionHasErrors('otp_code');
});

test('expired otp code is rejected', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);
    $code = captureResetCodeFor($user);

    $this->travel(16)->minutes();

    $this->post(route('password.code.verify'), ['otp_code' => $code])
        ->assertSessionHasErrors('otp_code');

    expect(PasswordResetCode::query()->where('user_id', $user->id)->firstOrFail()->isUsed())->toBeTrue();
});

test('resend respects cooldown and invalidates previous code after sixty seconds', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);
    $firstCode = captureResetCodeFor($user);

    // Too soon
    $this->post(route('password.code.resend'))
        ->assertSessionHasErrors('otp_code');

    $this->travel(61)->seconds();

    Notification::fake();

    $this->post(route('password.code.resend'))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('password.request'));

    $secondCode = captureResetCodeFor($user);

    $this->post(route('password.code.verify'), ['otp_code' => $secondCode])
        ->assertSessionHasNoErrors();

    expect(PasswordResetCode::query()->where('user_id', $user->id)->count())->toBe(2);

    $firstRecord = PasswordResetCode::query()->where('user_id', $user->id)->orderBy('id')->firstOrFail();
    expect($firstRecord->isUsed())->toBeTrue();
});

test('resend cooldown also applies to nonexistent email to prevent enumeration', function () {
    Notification::fake();

    $this->post(route('password.email'), ['email' => 'missing@example.com'])
        ->assertRedirect(route('password.request'));

    $this->post(route('password.code.resend'))
        ->assertSessionHasErrors('otp_code');
});

test('cannot skip verification step or use tampered verification token', function () {
    Notification::fake();

    $this->post(route('password.code.reset'), [
        'password' => 'StrongPass1!',
        'password_confirmation' => 'StrongPass1!',
    ])->assertSessionHasErrors('password');

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);
    $code = captureResetCodeFor($user);

    $this->post(route('password.code.verify'), ['otp_code' => $code]);

    $this->withSession([
        'password_recovery' => [
            'step' => 'reset',
            'email' => $user->email,
            'verification_token' => str_repeat('a', 64),
        ],
    ])->post(route('password.code.reset'), [
        'password' => 'StrongPass1!',
        'password_confirmation' => 'StrongPass1!',
    ])->assertSessionHasErrors('password');
});

test('expired verification window rejects reset and degrades screen back to request step', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);
    $code = captureResetCodeFor($user);

    $this->post(route('password.code.verify'), ['otp_code' => $code]);

    $this->travel(16)->minutes();

    $this->post(route('password.code.reset'), [
        'password' => 'StrongPass1!',
        'password_confirmation' => 'StrongPass1!',
    ])->assertSessionHasErrors('password');

    $this->get(route('password.request'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('step', 'request'));
});

test('password validation rules are enforced on reset', function (string $password, string $confirmation) {
    Notification::fake();

    $user = User::factory()->create(['password' => Hash::make('OriginalPass1!')]);

    $this->post(route('password.email'), ['email' => $user->email]);
    $code = captureResetCodeFor($user);
    $this->post(route('password.code.verify'), ['otp_code' => $code]);

    $this->post(route('password.code.reset'), [
        'password' => $password,
        'password_confirmation' => $confirmation,
    ])->assertSessionHasErrors('password');
})->with([
    'too short' => ['Ab1!xyz', 'Ab1!xyz'],
    'missing uppercase' => ['lowercase1!', 'lowercase1!'],
    'missing lowercase' => ['UPPERCASE1!', 'UPPERCASE1!'],
    'missing number' => ['NoNumbers!!', 'NoNumbers!!'],
    'missing symbol' => ['NoSymbols12', 'NoSymbols12'],
    'confirmation mismatch' => ['StrongPass1!', 'DifferentPass1!'],
]);

test('reusing current password fails without consuming the verified session token', function () {
    Notification::fake();

    $user = User::factory()->create(['password' => Hash::make('CurrentPass1!')]);

    $this->post(route('password.email'), ['email' => $user->email]);
    $code = captureResetCodeFor($user);
    $this->post(route('password.code.verify'), ['otp_code' => $code]);

    $this->post(route('password.code.reset'), [
        'password' => 'CurrentPass1!',
        'password_confirmation' => 'CurrentPass1!',
    ])->assertSessionHasErrors('password');

    // User can immediately submit a different valid password in the same step
    $this->post(route('password.code.reset'), [
        'password' => 'BrandNewPass2@',
        'password_confirmation' => 'BrandNewPass2@',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));

    expect(Hash::check('BrandNewPass2@', $user->refresh()->password))->toBeTrue();
});

test('restart endpoint clears recovery session and returns to request step', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    $this->post(route('password.code.restart'))
        ->assertRedirect(route('password.request'))
        ->assertSessionMissing('password_recovery');

    $this->get(route('password.request'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('step', 'request'));
});

test('send endpoint is rate limited after five requests per minute', function () {
    Notification::fake();

    $user = User::factory()->create(['email' => 'throttle@example.com']);

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('password.email'), ['email' => $user->email]);
    }

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertTooManyRequests();
});

test('legacy reset password screen can be rendered with fortify token', function () {
    $user = User::factory()->create();
    $token = Password::broker()->createToken($user);

    $this->get(route('password.reset', $token))
        ->assertOk();
});

test('legacy password reset endpoint still works with valid fortify token', function () {
    $user = User::factory()->create();
    $token = Password::broker()->createToken($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'password',
        'password_confirmation' => 'password',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('login'));
});

test('legacy password cannot be reset with invalid token', function () {
    $user = User::factory()->create();

    $this->post(route('password.update'), [
        'token' => 'invalid-token',
        'email' => $user->email,
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ])->assertSessionHasErrors('email');
});
