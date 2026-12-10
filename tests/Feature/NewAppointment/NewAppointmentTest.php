<?php

use App\Enums\ModuleType;
use App\Models\AppointmentBooking;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function createRoleWithNewAppointmentPermissions(string $slug, string $name, array $permissionSlugs): Role
{
    $role = Role::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
    $module = Module::query()->where('name', 'new-appointment')->firstOrFail();

    $role->modules()->syncWithoutDetaching([$module->id]);

    $permissionIds = Permission::query()
        ->whereIn('slug', $permissionSlugs)
        ->pluck('id');

    foreach ($permissionIds as $permissionId) {
        $exists = DB::table('roles_modules_permissions')
            ->where('role_id', $role->id)
            ->where('module_id', $module->id)
            ->where('permission_id', $permissionId)
            ->exists();

        if (! $exists) {
            DB::table('roles_modules_permissions')->insert([
                'role_id' => $role->id,
                'module_id' => $module->id,
                'permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    return $role;
}

it('registers Nueva Cita as a registration module and enforces active-role permissions', function (): void {
    $this->get('/new-appointment')->assertRedirect('/login');

    $module = Module::query()->where('name', 'new-appointment')->firstOrFail();
    expect($module->display_name)->toBe('Nueva Cita')
        ->and($module->type)->toBe(ModuleType::Registration);

    expect(Permission::query()->where('slug', 'new-appointment.read')->exists())->toBeTrue()
        ->and(Permission::query()->where('slug', 'new-appointment.create')->exists())->toBeTrue();

    // Role without module access gets 403
    $restrictedRole = Role::query()->firstOrCreate(['slug' => 'sin-acceso-citas'], ['name' => 'Sin Acceso Citas']);
    $restrictedUser = User::factory()->create(['active_role_id' => $restrictedRole->id]);
    $restrictedUser->roles()->sync([$restrictedRole->id]);

    $this->actingAs($restrictedUser)
        ->get('/new-appointment')
        ->assertForbidden();

    // Role with only read permission can view the wizard but cannot create appointments
    $readOnlyRole = createRoleWithNewAppointmentPermissions('solo-lectura-citas', 'Solo Lectura Citas', ['new-appointment.read']);
    $readOnlyUser = User::factory()->create(['active_role_id' => $readOnlyRole->id]);
    $readOnlyUser->roles()->sync([$readOnlyRole->id]);

    $this->actingAs($readOnlyUser)
        ->get('/new-appointment')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->where('canCreate', false)
            ->has('outpatientCenters', 8)
            ->has('timeSlots', 19)
            ->has('consultationReasons', 30)
        );

    $this->actingAs($readOnlyUser)
        ->post('/new-appointment', [
            'outpatient_center' => 'Centro Norte',
            'specialty_name' => 'Cardiología',
            'doctor_name' => 'Dra. Elena R.',
            'appointment_date' => now()->addDay()->toDateString(),
            'appointment_time' => '09:30',
            'consultation_reason' => 'Control de presión arterial',
        ])
        ->assertForbidden();
});

it('validates required fields and rejects non-pdf lab exam uploads', function (): void {
    Storage::fake('public');

    $patientRole = createRoleWithNewAppointmentPermissions('paciente', 'Paciente', ['new-appointment.read', 'new-appointment.create']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->post('/new-appointment', [
            'outpatient_center' => '',
            'specialty_name' => '',
            'doctor_name' => '',
            'appointment_date' => now()->subDay()->toDateString(),
            'appointment_time' => 'invalid',
            'consultation_reason' => 'ab',
            'exams' => [
                [
                    'title' => 'Rayos X',
                    'exam_date' => now()->addDays(2)->toDateString(),
                    'file' => UploadedFile::fake()->create('nota.txt', 10, 'text/plain'),
                ],
            ],
        ])
        ->assertSessionHasErrors([
            'outpatient_center',
            'specialty_name',
            'doctor_name',
            'appointment_date',
            'appointment_time',
            'consultation_reason',
            'exams.0.exam_date',
            'exams.0.file',
        ]);
});

it('registers a complete appointment booking with attached PDF lab exams and shows it in recent bookings', function (): void {
    Storage::fake('public');

    $patientRole = createRoleWithNewAppointmentPermissions('paciente', 'Paciente', ['new-appointment.read', 'new-appointment.create']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $pdf = UploadedFile::fake()->create('hemograma-completo.pdf', 150, 'application/pdf');
    $appointmentDate = now()->addDays(3)->toDateString();

    $this->actingAs($patient)
        ->post('/new-appointment', [
            'outpatient_center' => 'Clínica San José',
            'outpatient_location' => 'Zona Sur',
            'specialty_name' => 'Cardiología',
            'doctor_name' => 'Dra. Elena R.',
            'doctor_specialty_label' => 'Cardióloga',
            'appointment_date' => $appointmentDate,
            'appointment_time' => '10:30',
            'consultation_reason' => 'Control de presión arterial',
            'exams' => [
                [
                    'exam_date' => now()->subDays(2)->toDateString(),
                    'title' => 'Hemograma completo',
                    'observations' => 'Realizado en ayunas de 12 horas.',
                    'file' => $pdf,
                ],
            ],
        ])
        ->assertRedirect('/new-appointment');

    $booking = AppointmentBooking::query()->where('patient_user_id', $patient->id)->firstOrFail();

    expect($booking->code)->toStartWith('CIT-'.now()->format('Y').'-')
        ->and($booking->outpatient_center)->toBe('Clínica San José')
        ->and($booking->specialty_name)->toBe('Cardiología')
        ->and($booking->doctor_name)->toBe('Dra. Elena R.')
        ->and($booking->appointment_time)->toBe('10:30')
        ->and($booking->status)->toBe('confirmed')
        ->and($booking->lab_exams)->toBeArray()->toHaveCount(1)
        ->and($booking->lab_exams[0]['title'])->toBe('Hemograma completo')
        ->and($booking->lab_exams[0]['file_name'])->toBe('hemograma-completo.pdf');

    Storage::disk('public')->assertExists($booking->lab_exams[0]['file_path']);

    // Verify recent booking appears on the Inertia page
    $this->actingAs($patient)
        ->get('/new-appointment')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->has('recentBookings', 1)
            ->where('recentBookings.0.code', $booking->code)
            ->where('recentBookings.0.exams_count', 1)
        );
});
