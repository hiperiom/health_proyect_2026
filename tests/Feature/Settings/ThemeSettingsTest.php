<?php

use App\Enums\ClinicalThemePreset;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function createThemeTestUser(string $roleSlug = Role::SUPERUSER_SLUG): User
{
    $role = Role::query()->firstOrCreate(
        ['slug' => $roleSlug],
        ['name' => ucfirst($roleSlug)],
    );

    $user = User::factory()->create([
        'active_role_id' => $role->id,
    ]);
    $user->roles()->sync([$role->id]);

    return $user;
}

it('redirects guests when attempting to update clinical theme settings', function (): void {
    $this->patch('/settings/theme', [
        'preset' => ClinicalThemePreset::SurgicalEmerald->value,
    ])->assertRedirect('/login');
});

it('forbids non-superuser roles from updating clinical theme settings', function (string $roleSlug): void {
    $user = createThemeTestUser($roleSlug);

    $this->actingAs($user)
        ->patch('/settings/theme', [
            'preset' => ClinicalThemePreset::SurgicalEmerald->value,
            'custom' => null,
        ])
        ->assertForbidden();

    $user->refresh();

    expect($user->theme_settings)->toBeNull();
})->with(['administrador', 'doctor', 'paciente']);

it('forbids updating clinical theme settings when a superuser is acting under another active role', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario'],
    );
    $doctorRole = Role::query()->firstOrCreate(
        ['slug' => 'doctor'],
        ['name' => 'Doctor'],
    );

    $user = User::factory()->create([
        'active_role_id' => $doctorRole->id,
    ]);
    $user->roles()->sync([$superRole->id, $doctorRole->id]);

    $this->actingAs($user)
        ->patch('/settings/theme', [
            'preset' => ClinicalThemePreset::SurgicalEmerald->value,
            'custom' => null,
        ])
        ->assertForbidden();

    $user->refresh();

    expect($user->theme_settings)->toBeNull();
});

it('persists each predefined clinical theme preset and shares it via Inertia', function (string $preset): void {
    $user = createThemeTestUser();

    $response = $this->actingAs($user)
        ->from('/dashboard')
        ->patch('/settings/theme', [
            'preset' => $preset,
            'custom' => null,
        ]);

    $response
        ->assertRedirect('/dashboard')
        ->assertPlainCookie('clinical_theme', $preset);

    $user->refresh();

    expect($user->theme_settings)->toBe([
        'preset' => $preset,
        'custom' => null,
    ]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('themeSettings', [
                'preset' => $preset,
                'custom' => null,
            ])
        );
})->with(ClinicalThemePreset::presetValues());

it('persists normalized custom theme colors and injects data-clinic-theme into the Blade shell', function (): void {
    $user = createThemeTestUser();

    $this->actingAs($user)
        ->from('/dashboard')
        ->patch('/settings/theme', [
            'preset' => ClinicalThemePreset::Custom->value,
            'custom' => [
                'primary' => '#0369A1',
                'background' => '#F3F7FC',
                'surface' => '#FFFFFF',
                'text' => '#0C1B2E',
            ],
        ])
        ->assertRedirect('/dashboard')
        ->assertPlainCookie('clinical_theme', ClinicalThemePreset::Custom->value);

    $user->refresh();

    expect($user->theme_settings)->toBe([
        'preset' => 'custom',
        'custom' => [
            'primary' => '#0369a1',
            'background' => '#f3f7fc',
            'surface' => '#ffffff',
            'text' => '#0c1b2e',
        ],
    ]);

    $pageResponse = $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('themeSettings.preset', 'custom')
            ->where('themeSettings.custom.primary', '#0369a1')
            ->where('themeSettings.custom.background', '#f3f7fc')
            ->where('themeSettings.custom.surface', '#ffffff')
            ->where('themeSettings.custom.text', '#0c1b2e')
        );

    expect($pageResponse->getContent())->toContain('data-clinic-theme="custom"');
});

it('validates clinical theme presets and hex colors', function (): void {
    $user = createThemeTestUser();

    $this->actingAs($user)
        ->from('/dashboard')
        ->patch('/settings/theme', [
            'preset' => 'non-existent-theme',
        ])
        ->assertSessionHasErrors('preset');

    $this->actingAs($user)
        ->from('/dashboard')
        ->patch('/settings/theme', [
            'preset' => ClinicalThemePreset::Custom->value,
        ])
        ->assertSessionHasErrors(['custom', 'custom.primary', 'custom.background', 'custom.surface']);

    $this->actingAs($user)
        ->from('/dashboard')
        ->patch('/settings/theme', [
            'preset' => ClinicalThemePreset::Custom->value,
            'custom' => [
                'primary' => 'not-a-hex',
                'background' => '#123',
                'surface' => '#ffffff',
                'text' => 'invalid',
            ],
        ])
        ->assertSessionHasErrors(['custom.primary', 'custom.background', 'custom.text']);
});
