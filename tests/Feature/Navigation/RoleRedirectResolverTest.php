<?php

use App\Contracts\RoleRedirectResolverInterface;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('resolves home route, homeUrl prop, and post-process redirects strictly from the active role', function (): void {
    $resolver = app(RoleRedirectResolverInterface::class);

    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);
    $superRole = Role::query()->where('slug', Role::SUPERUSER_SLUG)->firstOrFail();

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    expect($resolver->homeRouteName($patient))->toBe('patient-dashboard.index')
        ->and($resolver->homeUrl($patient))->toBe(route('patient-dashboard.index'))
        ->and($resolver->homeRouteName($doctor))->toBe('dashboard')
        ->and($resolver->homeUrl($doctor))->toBe(route('dashboard'))
        ->and($resolver->homeRouteNameForRoleSlug('paciente'))->toBe('patient-dashboard.index')
        ->and($resolver->homeUrlForRoleSlug('paciente'))->toBe(route('patient-dashboard.index'))
        ->and($resolver->homeRouteNameForRoleSlug('doctor'))->toBe('dashboard')
        ->and($resolver->homeUrlForRoleSlug('doctor'))->toBe(route('dashboard'))
        ->and($resolver->homeRouteNameForRoleSlug(null))->toBe('dashboard')
        ->and($resolver->homeUrlForRoleSlug(null))->toBe(route('dashboard'));

    // redirectAfterProcess applies role overrides when active role matches and falls back to defaultRoute otherwise
    $patientResponse = $resolver->redirectAfterProcess(
        user: $patient,
        defaultRoute: 'new-appointment.index',
        roleOverrides: ['paciente' => 'patient-dashboard.index'],
    );
    $doctorResponse = $resolver->redirectAfterProcess(
        user: $doctor,
        defaultRoute: 'new-appointment.index',
        roleOverrides: ['paciente' => 'patient-dashboard.index'],
    );

    expect($patientResponse->getTargetUrl())->toBe(route('patient-dashboard.index'))
        ->and($doctorResponse->getTargetUrl())->toBe(route('new-appointment.index'));

    // Switching role to paciente redirects directly to patient-dashboard, and back to superusuario redirects to dashboard
    $superuser = User::factory()->superusuario()->create(['active_role_id' => $superRole->id]);

    $this->actingAs($superuser)
        ->post(route('switch-role'), ['role_id' => $patientRole->id])
        ->assertRedirect(route('patient-dashboard.index'));

    $this->actingAs($superuser->fresh())
        ->get(route('patient-dashboard.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.homeUrl', route('patient-dashboard.index'))
        );

    $this->actingAs($superuser->fresh())
        ->post(route('switch-role'), ['role_id' => $superRole->id])
        ->assertRedirect(route('dashboard'));
});
