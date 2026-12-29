<?php

declare(strict_types=1);

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Module;
use App\Models\Permission;
use App\Models\PushSubscription;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use App\Services\Notifications\WebPushDispatcher;
use App\Support\WebPushEndpointValidator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Minishlink\WebPush\WebPush;

function makeUsersAdminActor(bool $asSuperuser = false): User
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

    $actor = User::factory()->create(['active_role_id' => $role->id]);
    $actor->roles()->sync([$role->id]);
    $actor->permissions()->syncWithoutDetaching($permissionIds);

    return $actor;
}

it('prevents non-superusers from modifying email, profile, or status of a superuser even when multiple exist', function (): void {
    $admin = makeUsersAdminActor(asSuperuser: false);
    $superuserOne = User::factory()->superusuario()->create([
        'email' => 'super.one@example.test',
        'status' => UserStatus::Active->value,
    ]);
    User::factory()->superusuario()->create([
        'email' => 'super.two@example.test',
        'status' => UserStatus::Active->value,
    ]);

    UsersProfile::factory()->create([
        'user_id' => $superuserOne->id,
        'created_by_user_id' => $superuserOne->id,
        'first_name' => 'Original',
        'last_name' => 'Super',
    ]);

    $adminRole = 'administrador';

    $this->actingAs($admin)
        ->patch(route('users.update', ['role' => $adminRole, 'user' => $superuserOne]), [
            'email' => 'attacker@example.test',
            'first_name' => 'Hijacked',
        ])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->actingAs($admin)
        ->patch(route('users.update', ['role' => $adminRole, 'user' => $superuserOne]), [
            'status' => UserStatus::Inactive->value,
        ])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $superuserOne->refresh();
    expect($superuserOne->email)->toBe('super.one@example.test')
        ->and($superuserOne->status)->toBe(UserStatus::Active)
        ->and($superuserOne->usersProfile()->first()?->first_name)->toBe('Original');
});

it('prevents non-superusers from uploading or deleting a superuser profile photo', function (): void {
    Storage::fake('public');

    $admin = makeUsersAdminActor(asSuperuser: false);
    $superuser = User::factory()->superusuario()->create(['email' => 'super.photo@example.test']);
    $profile = UsersProfile::factory()->create([
        'user_id' => $superuser->id,
        'created_by_user_id' => $superuser->id,
        'photo_path' => 'users-profiles/photos/super-original.png',
    ]);
    Storage::disk('public')->put($profile->photo_path, 'original-image-bytes');

    $adminRole = 'administrador';

    $this->actingAs($admin)
        ->post(route('users.photo.store', ['role' => $adminRole, 'user' => $superuser]), [
            'photo' => UploadedFile::fake()->image('evil.png', 256, 256),
        ])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    $this->actingAs($admin)
        ->delete(route('users.photo.destroy', ['role' => $adminRole, 'user' => $superuser]))
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($profile->refresh()->photo_path)->toBe('users-profiles/photos/super-original.png');
    Storage::disk('public')->assertExists('users-profiles/photos/super-original.png');
});

it('prevents non-superusers from escalating permissions on self, superusers, or outside their active role', function (): void {
    $admin = makeUsersAdminActor(asSuperuser: false);
    $superuser = User::factory()->superusuario()->create(['email' => 'super.perms@example.test']);
    $targetUser = User::factory()->paciente()->create();

    $forbiddenPerm = Permission::query()->firstOrCreate(
        ['slug' => 'security-test.escalate'],
        ['name' => 'Escalate Test Permission', 'module' => 'security-test'],
    );
    $governancePerm = Permission::query()->firstOrCreate(
        ['slug' => 'roles.read'],
        ['name' => 'Read Roles', 'module' => 'roles'],
    );
    $allowedPerm = Permission::query()->where('slug', 'users.read')->firstOrFail();

    $initialAdminPermIds = $admin->permissions()->pluck('permissions.id')->sort()->values()->all();

    $adminRole = 'administrador';

    // Cannot modify own direct permissions
    $this->actingAs($admin)
        ->post(route('users.assignPermissions', ['role' => $adminRole, 'user' => $admin]), [
            'permission_ids' => [...$initialAdminPermIds, $forbiddenPerm->id],
        ])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($admin->fresh()->permissions()->pluck('permissions.id')->sort()->values()->all())
        ->toBe($initialAdminPermIds);

    // Cannot modify a superuser's direct permissions
    $this->actingAs($admin)
        ->post(route('users.assignPermissions', ['role' => $adminRole, 'user' => $superuser]), [
            'permission_ids' => [],
        ])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    // Cannot grant permission not held by active role
    $this->actingAs($admin)
        ->post(route('users.assignPermissions', ['role' => $adminRole, 'user' => $targetUser]), [
            'permission_ids' => [$allowedPerm->id, $forbiddenPerm->id],
        ])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    // Cannot grant governance permission
    $this->actingAs($admin)
        ->post(route('users.assignPermissions', ['role' => $adminRole, 'user' => $targetUser]), [
            'permission_ids' => [$governancePerm->id],
        ])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');

    expect($targetUser->fresh()->permissions()->count())->toBe(0);

    // Can grant a subset of permissions legitimately held
    $this->actingAs($admin)
        ->post(route('users.assignPermissions', ['role' => $adminRole, 'user' => $targetUser]), [
            'permission_ids' => [$allowedPerm->id],
        ])
        ->assertRedirect(route('users.index', ['role' => $adminRole]));

    expect($targetUser->fresh()->permissions()->pluck('permissions.slug')->all())->toBe(['users.read']);
});

it('allows an active superuser to update another superuser and assign permissions', function (): void {
    $actingSuperuser = makeUsersAdminActor(asSuperuser: true);
    $targetSuperuser = User::factory()->superusuario()->create(['email' => 'super.target@example.test']);
    $extraPerm = Permission::query()->firstOrCreate(
        ['slug' => 'medical-records.delete'],
        ['name' => 'Delete Medical Records', 'module' => 'medical-records'],
    );

    $superRole = Role::SUPERUSER_SLUG;

    $this->actingAs($actingSuperuser)
        ->patch(route('users.update', ['role' => $superRole, 'user' => $targetSuperuser]), [
            'email' => 'super.updated@example.test',
        ])
        ->assertRedirect(route('users.index', ['role' => $superRole]));

    $this->actingAs($actingSuperuser)
        ->post(route('users.assignPermissions', ['role' => $superRole, 'user' => $targetSuperuser]), [
            'permission_ids' => [$extraPerm->id],
        ])
        ->assertRedirect(route('users.index', ['role' => $superRole]));

    expect($targetSuperuser->fresh()->email)->toBe('super.updated@example.test')
        ->and($targetSuperuser->fresh()->permissions()->pluck('permissions.slug')->all())->toBe(['medical-records.delete']);
});

it('rejects internal, HTTP, non-443, credentialed, and unapproved Web Push endpoints against SSRF', function (string $badEndpoint): void {
    $patient = User::factory()->paciente()->create([
        'email_verified_at' => now(),
    ]);

    $this->actingAs($patient)
        ->postJson('/notifications/push-subscriptions', [
            'endpoint' => $badEndpoint,
            'keys' => ['p256dh' => 'test-p256dh-key', 'auth' => 'test-auth-secret'],
            'content_encoding' => 'aes128gcm',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['endpoint']);

    expect(PushSubscription::query()->count())->toBe(0);
})->with([
    'loopback http' => 'http://127.0.0.1:8080/hook',
    'aws metadata' => 'http://169.254.169.254/latest/meta-data/',
    'docker internal' => 'http://icd11-api/internal',
    'arbitrary https' => 'https://evil.example.com/push',
    'userinfo bypass' => 'https://fcm.googleapis.com@evil.com/push',
    'custom port' => 'https://fcm.googleapis.com:8443/fcm/send/abc',
    'downgraded http fcm' => 'http://fcm.googleapis.com/fcm/send/abc',
]);

it('accepts official HTTPS Web Push provider endpoints', function (string $validEndpoint): void {
    $patient = User::factory()->paciente()->create([
        'email_verified_at' => now(),
    ]);

    $this->actingAs($patient)
        ->postJson('/notifications/push-subscriptions', [
            'endpoint' => $validEndpoint,
            'keys' => ['p256dh' => 'test-p256dh-key', 'auth' => 'test-auth-secret'],
            'content_encoding' => 'aes128gcm',
        ])
        ->assertOk()
        ->assertJsonPath('subscribed', true);
})->with([
    'fcm' => 'https://fcm.googleapis.com/fcm/send/token-123',
    'mozilla' => 'https://updates.push.services.mozilla.com/wpush/v2/token-123',
    'apple' => 'https://web.push.apple.com/token-123',
    'windows' => 'https://wns2-bl2p.notify.windows.com/token-123',
]);

it('rejects private, loopback, and link-local IPs in WebPushEndpointValidator::isPublicIp', function (): void {
    $nonPublicIps = [
        '127.0.0.1',
        '10.0.0.1',
        '172.16.0.5',
        '192.168.1.1',
        '169.254.169.254',
        '::1',
        'fc00::1',
        'fe80::1',
    ];

    foreach ($nonPublicIps as $ip) {
        expect(WebPushEndpointValidator::isPublicIp($ip))->toBeFalse();
    }

    expect(WebPushEndpointValidator::isPublicIp('142.250.190.78'))->toBeTrue();
});

it('blocks pre-existing disallowed push subscription endpoints inside WebPushDispatcher before sending', function (): void {
    config()->set('services.webpush.vapid_public_key', 'test-public');
    config()->set('services.webpush.vapid_private_key', 'test-private');

    $patient = User::factory()->paciente()->create();
    $maliciousEndpoint = 'http://169.254.169.254/latest/meta-data/';

    PushSubscription::query()->create([
        'user_id' => $patient->id,
        'endpoint_hash' => PushSubscription::hashEndpoint($maliciousEndpoint),
        'endpoint' => $maliciousEndpoint,
        'public_key' => 'p256dh-test',
        'auth_token' => 'auth-test',
        'content_encoding' => 'aes128gcm',
    ]);

    $fakeWebPush = Mockery::mock(WebPush::class);
    $fakeWebPush->shouldNotReceive('queueNotification');
    $fakeWebPush->shouldNotReceive('flush');

    $dispatcher = new class($fakeWebPush) extends WebPushDispatcher
    {
        public function __construct(private readonly WebPush $fakeClient) {}

        protected function makeWebPushClient(string $subject, string $publicKey, string $privateKey): WebPush
        {
            return $this->fakeClient;
        }
    };

    $delivered = $dispatcher->sendToUser($patient, ['title' => 'Prueba SSRF']);

    expect($delivered)->toBe(0);
});

it('redacts Web Push auth and p256dh keys inside audit logs without redacting author', function (): void {
    $patient = User::factory()->paciente()->create([
        'email_verified_at' => now(),
    ]);

    $this->actingAs($patient)
        ->postJson('/notifications/push-subscriptions', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/token-audit-test',
            'keys' => [
                'p256dh' => 'secret-p256dh-value',
                'auth' => 'secret-auth-value',
            ],
            'author' => 'Dra. Perez',
            'content_encoding' => 'aes128gcm',
        ])
        ->assertOk();

    $auditLog = AuditLog::query()
        ->where('user_id', $patient->id)
        ->where('target_resource', 'notifications.push.store')
        ->latest('id')
        ->first();

    expect($auditLog)->not->toBeNull();

    $body = $auditLog->payload['body'] ?? [];

    expect($body['keys']['p256dh'] ?? null)->toBe('[REDACTED]')
        ->and($body['keys']['auth'] ?? null)->toBe('[REDACTED]')
        ->and($body['author'] ?? null)->toBe('Dra. Perez');
});
