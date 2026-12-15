<?php

use App\Http\Controllers\PlaceholderModuleController;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('renders every unimplemented module placeholder only for an active superusuario', function () {
    $this->seed(DatabaseSeeder::class);

    $firstSlug = array_key_first(PlaceholderModuleController::MODULES);
    $this->get('/'.$firstSlug)->assertRedirect('/login');
    $this->get('/arbol-familiar')->assertRedirect('/login');

    $superRole = Role::query()->where('slug', Role::SUPERUSER_SLUG)->firstOrFail();
    $superuser = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $superRole->id,
    ]);
    $superuser->roles()->sync([$superRole->id]);

    foreach (PlaceholderModuleController::MODULES as $slug => $meta) {
        $this->actingAs($superuser)
            ->get('/'.$slug)
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page->component($meta['component']));
    }

    // Any other role — even an administrator — is locked out of the
    // unimplemented placeholders, both in the sidebar and by URL.
    $adminRole = Role::query()->where('slug', 'administrador')->firstOrFail();
    $admin = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $adminRole->id,
    ]);
    $admin->roles()->sync([$adminRole->id]);

    $this->actingAs($admin)
        ->get('/'.$firstSlug)
        ->assertForbidden();

    $this->get('/arbol-familiar')->assertForbidden();
});
