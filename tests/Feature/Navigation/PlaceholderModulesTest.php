<?php

use App\Http\Controllers\PlaceholderModuleController;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('renders every unimplemented module placeholder component for authenticated users and redirects guests', function () {
    $this->seed(DatabaseSeeder::class);

    $firstSlug = array_key_first(PlaceholderModuleController::MODULES);
    $this->get('/'.$firstSlug)->assertRedirect('/login');

    $adminRole = Role::query()->where('slug', 'administrador')->firstOrFail();
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $adminRole->id,
    ]);
    $user->roles()->sync([$adminRole->id]);

    foreach (PlaceholderModuleController::MODULES as $slug => $meta) {
        $this->actingAs($user)
            ->get('/'.$slug)
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page->component($meta['component']));
    }
});
