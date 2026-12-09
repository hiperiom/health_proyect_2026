<?php

use App\Models\AuditLog;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('redirects guests away from audit logs', function (): void {
    $this->get('/audit-logs')->assertRedirect('/login');
});

it('forbids roles without audit-logs module access', function (): void {
    Module::query()->firstOrCreate(
        ['name' => 'audit-logs'],
        ['display_name' => 'Auditoría', 'description' => 'Registro de auditoría']
    );

    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $user = User::factory()->create(['active_role_id' => $patientRole->id]);
    $user->roles()->sync([$patientRole->id]);

    $this->actingAs($user)
        ->get('/audit-logs')
        ->assertForbidden();
});

it('allows superuser to view and filter audit logs', function (): void {
    Module::query()->firstOrCreate(
        ['name' => 'audit-logs'],
        ['display_name' => 'Auditoría', 'description' => 'Registro de auditoría']
    );

    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    AuditLog::query()->create([
        'user_id' => $user->id,
        'action' => 'INSERT',
        'target_resource' => 'users.store',
        'target_id' => 42,
        'payload' => ['method' => 'POST', 'path' => 'users'],
        'ip_address' => '192.168.1.10',
        'performed_at' => now(),
    ]);

    AuditLog::query()->create([
        'user_id' => $user->id,
        'action' => 'DELETE',
        'target_resource' => 'roles.destroy',
        'target_id' => 9,
        'payload' => ['method' => 'DELETE', 'path' => 'roles/9'],
        'ip_address' => '10.0.0.5',
        'performed_at' => now()->subMinute(),
    ]);

    $this->actingAs($user)
        ->get('/audit-logs?action=DELETE&search=roles')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('audit-logs/Index')
            ->has('items.data', 1)
            ->where('items.data.0.action', 'DELETE')
            ->where('items.data.0.target_resource', 'roles.destroy')
        );
});
