<?php

use App\Models\Role;
use App\Models\SidebarItemVisibility;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function createSidebarUserWithRole(string $slug, string $name): User
{
    $role = Role::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $name],
    );

    $user = User::factory()->create([
        'active_role_id' => $role->id,
    ]);
    $user->roles()->sync([$role->id]);

    return $user;
}

it('allows superuser to hide and restore sidebar items and shares them via Inertia', function (): void {
    $superuser = createSidebarUserWithRole(Role::SUPERUSER_SLUG, 'Superusuario');

    $this->actingAs($superuser)
        ->from('/dashboard')
        ->patch('/sidebar-visibility', [
            'hidden_items' => ['module:users', 'section:experimentales'],
        ])
        ->assertRedirect('/dashboard');

    expect(
        SidebarItemVisibility::query()
            ->where('is_visible', false)
            ->orderBy('item_key')
            ->pluck('item_key')
            ->all()
    )->toBe(['module:users', 'section:experimentales']);

    $this->actingAs($superuser)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sidebarHiddenItems', ['module:users', 'section:experimentales'])
        );

    // Superuser can restore all hidden items
    $this->actingAs($superuser)
        ->from('/dashboard')
        ->patch('/sidebar-visibility', [
            'hidden_items' => [],
        ])
        ->assertRedirect('/dashboard');

    expect(SidebarItemVisibility::query()->count())->toBe(0);

    $this->actingAs($superuser)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sidebarHiddenItems', [])
        );
});

it('forbids non-superuser roles from updating sidebar visibility', function (): void {
    $doctor = createSidebarUserWithRole('doctor', 'Doctor');

    $this->actingAs($doctor)
        ->patch('/sidebar-visibility', [
            'hidden_items' => ['module:users'],
        ])
        ->assertForbidden();

    expect(SidebarItemVisibility::query()->count())->toBe(0);
});

it('validates hidden sidebar item key format', function (): void {
    $superuser = createSidebarUserWithRole(Role::SUPERUSER_SLUG, 'Superusuario');

    $this->actingAs($superuser)
        ->from('/dashboard')
        ->patch('/sidebar-visibility', [
            'hidden_items' => ['invalid key with spaces!'],
        ])
        ->assertSessionHasErrors('hidden_items.0');
});
