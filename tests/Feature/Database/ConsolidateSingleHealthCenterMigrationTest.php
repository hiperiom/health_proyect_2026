<?php

use App\Contracts\DoctorServiceInterface;
use App\Contracts\MedicalSpecialtyServiceInterface;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

it('consolidates initial database into a single health center and branch with all specialties and doctors', function (): void {
    expect(HealthCenter::withTrashed()->count())->toBe(1)
        ->and(Ambulatory::withTrashed()->count())->toBe(1);

    $center = HealthCenter::query()->firstOrFail();
    $branch = Ambulatory::query()->firstOrFail();

    expect($center->is_active)->toBeTrue()
        ->and($branch->is_active)->toBeTrue()
        ->and($branch->health_center_id)->toBe($center->id);

    $activeSpecialtyIds = MedicalSpecialty::query()
        ->orderBy('id')
        ->pluck('id')
        ->all();

    $branchSpecialtyIds = DB::table('ambulatory_medical_specialty')
        ->where('ambulatory_id', $branch->id)
        ->orderBy('medical_specialty_id')
        ->pluck('medical_specialty_id')
        ->map(fn ($id): int => (int) $id)
        ->all();

    $centerSpecialtyIds = DB::table('health_center_medical_specialty')
        ->where('health_center_id', $center->id)
        ->orderBy('medical_specialty_id')
        ->pluck('medical_specialty_id')
        ->map(fn ($id): int => (int) $id)
        ->all();

    expect($branchSpecialtyIds)->toBe($activeSpecialtyIds)
        ->and($centerSpecialtyIds)->toBe($activeSpecialtyIds)
        ->and(
            DB::table('health_center_medical_specialty')
                ->where('health_center_id', '!=', $center->id)
                ->count()
        )->toBe(0);

    $activeDoctorIds = Doctor::query()
        ->orderBy('id')
        ->pluck('id')
        ->all();

    $branchDoctorIds = DB::table('ambulatory_doctor')
        ->where('ambulatory_id', $branch->id)
        ->orderBy('doctor_id')
        ->pluck('doctor_id')
        ->map(fn ($id): int => (int) $id)
        ->all();

    $centerDoctorIds = DB::table('health_center_doctor')
        ->where('health_center_id', $center->id)
        ->orderBy('doctor_id')
        ->pluck('doctor_id')
        ->map(fn ($id): int => (int) $id)
        ->all();

    expect($branchDoctorIds)->toBe($activeDoctorIds)
        ->and($centerDoctorIds)->toBe($activeDoctorIds)
        ->and(
            DB::table('health_center_doctor')
                ->where('health_center_id', '!=', $center->id)
                ->count()
        )->toBe(0);

    $doctors = Doctor::query()->with('user:id,active_health_center_id,active_ambulatory_id')->get();
    foreach ($doctors as $doctor) {
        expect(
            DB::table('doctor_medical_specialty')
                ->where('doctor_id', $doctor->id)
                ->count()
        )->toBeGreaterThanOrEqual(1);

        expect($doctor->user?->active_health_center_id)->toBe($center->id)
            ->and($doctor->user?->active_ambulatory_id)->toBe($branch->id);
    }
});

it('merges extra health centers, branches, specialties, doctors, users, and bookings into a single center and branch', function (): void {
    $primaryCenter = HealthCenter::query()->firstOrFail();
    $primaryBranch = Ambulatory::query()->firstOrFail();

    $extraCenter = HealthCenter::factory()->create(['name' => 'Centro Extra', 'is_active' => true]);
    $extraBranch = Ambulatory::factory()->create([
        'name' => 'Sucursal Extra',
        'health_center_id' => $extraCenter->id,
        'is_active' => true,
    ]);

    $extraSpecialty = MedicalSpecialty::factory()->create(['name' => 'Especialidad Extra Consolidación']);
    $extraBranch->medicalSpecialties()->sync([$extraSpecialty->id]);

    $extraDoctorUser = User::factory()->create([
        'name' => 'Dr. Extra Consolidación',
        'active_health_center_id' => $extraCenter->id,
        'active_ambulatory_id' => $extraBranch->id,
    ]);
    $extraDoctor = Doctor::query()->create([
        'user_id' => $extraDoctorUser->id,
        'license_number' => 'MPPS-CONSOL-1',
        'is_active' => true,
    ]);
    $extraDoctor->specialties()->sync([$extraSpecialty->id]);
    $extraBranch->doctors()->sync([$extraDoctor->id]);

    $doctorWithoutSpecialtyUser = User::factory()->create([
        'name' => 'Dr. Sin Especialidad',
        'active_health_center_id' => null,
        'active_ambulatory_id' => null,
    ]);
    $doctorWithoutSpecialty = Doctor::query()->create([
        'user_id' => $doctorWithoutSpecialtyUser->id,
        'license_number' => 'MPPS-CONSOL-2',
        'is_active' => true,
    ]);

    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);
    $doctorRoleUserWithoutRecord = User::factory()->create([
        'name' => 'Usuario Rol Doctor Sin Perfil',
        'active_health_center_id' => null,
        'active_ambulatory_id' => null,
    ]);
    $doctorRoleUserWithoutRecord->roles()->sync([$doctorRole->id]);

    $patient = User::factory()->create([
        'active_health_center_id' => $extraCenter->id,
        'active_ambulatory_id' => $extraBranch->id,
    ]);

    $booking = AppointmentBooking::query()->create([
        'code' => 'CIT-CONSOL-001',
        'patient_user_id' => $patient->id,
        'health_center_id' => $extraCenter->id,
        'ambulatory_id' => $extraBranch->id,
        'outpatient_center' => $extraBranch->name,
        'outpatient_location' => $extraCenter->name,
        'medical_specialty_id' => $extraSpecialty->id,
        'specialty_name' => $extraSpecialty->name,
        'doctor_id' => $extraDoctor->id,
        'doctor_name' => $extraDoctorUser->name,
        'appointment_date' => now()->addDays(3)->toDateString(),
        'appointment_time' => '10:00',
        'consultation_reason' => 'Control de consolidación',
        'status' => 'confirmed',
    ]);

    $migration = require database_path('migrations/2026_12_12_072810_consolidate_single_health_center_and_branch.php');
    $migration->up();

    expect(HealthCenter::withTrashed()->count())->toBe(1)
        ->and(Ambulatory::withTrashed()->count())->toBe(1);

    $extraDoctorUser->refresh();
    $doctorWithoutSpecialtyUser->refresh();
    $doctorRoleUserWithoutRecord->refresh();
    $patient->refresh();
    $booking->refresh();

    $createdDoctorRecord = Doctor::query()->where('user_id', $doctorRoleUserWithoutRecord->id)->first();
    expect($createdDoctorRecord)->not->toBeNull()
        ->and($createdDoctorRecord->is_active)->toBeTrue();

    expect($patient->active_health_center_id)->toBe($primaryCenter->id)
        ->and($patient->active_ambulatory_id)->toBe($primaryBranch->id)
        ->and($extraDoctorUser->active_health_center_id)->toBe($primaryCenter->id)
        ->and($extraDoctorUser->active_ambulatory_id)->toBe($primaryBranch->id)
        ->and($doctorWithoutSpecialtyUser->active_health_center_id)->toBe($primaryCenter->id)
        ->and($doctorWithoutSpecialtyUser->active_ambulatory_id)->toBe($primaryBranch->id)
        ->and($doctorRoleUserWithoutRecord->active_health_center_id)->toBe($primaryCenter->id)
        ->and($doctorRoleUserWithoutRecord->active_ambulatory_id)->toBe($primaryBranch->id)
        ->and($booking->health_center_id)->toBe($primaryCenter->id)
        ->and($booking->ambulatory_id)->toBe($primaryBranch->id);

    foreach ([$extraDoctor->id, $doctorWithoutSpecialty->id, $createdDoctorRecord->id] as $docId) {
        expect(
            DB::table('ambulatory_doctor')
                ->where('ambulatory_id', $primaryBranch->id)
                ->where('doctor_id', $docId)
                ->exists()
        )->toBeTrue()
            ->and(
                DB::table('health_center_doctor')
                    ->where('health_center_id', $primaryCenter->id)
                    ->where('doctor_id', $docId)
                    ->exists()
            )->toBeTrue()
            ->and(
                DB::table('doctor_medical_specialty')
                    ->where('doctor_id', $docId)
                    ->count()
            )->toBeGreaterThanOrEqual(1);
    }

    expect(
        DB::table('ambulatory_medical_specialty')
            ->where('ambulatory_id', $primaryBranch->id)
            ->where('medical_specialty_id', $extraSpecialty->id)
            ->exists()
    )->toBeTrue()
        ->and(
            DB::table('health_center_medical_specialty')
                ->where('health_center_id', $primaryCenter->id)
                ->where('medical_specialty_id', $extraSpecialty->id)
                ->exists()
        )->toBeTrue()
        ->and(
            DB::table('ambulatory_medical_specialty')
                ->where('ambulatory_id', '!=', $primaryBranch->id)
                ->count()
        )->toBe(0)
        ->and(
            DB::table('health_center_medical_specialty')
                ->where('health_center_id', '!=', $primaryCenter->id)
                ->count()
        )->toBe(0)
        ->and(
            DB::table('ambulatory_doctor')
                ->where('ambulatory_id', '!=', $primaryBranch->id)
                ->count()
        )->toBe(0)
        ->and(
            DB::table('health_center_doctor')
                ->where('health_center_id', '!=', $primaryCenter->id)
                ->count()
        )->toBe(0);
});

it('automatically links newly created specialties and doctors to active health center and branch', function (): void {
    Notification::fake();

    $actor = User::factory()->create();
    $this->actingAs($actor);

    $center = HealthCenter::query()->firstOrFail();
    $branch = Ambulatory::query()->firstOrFail();

    /** @var MedicalSpecialtyServiceInterface $specialtyService */
    $specialtyService = app(MedicalSpecialtyServiceInterface::class);
    $specialty = $specialtyService->store([
        'name' => 'Inmunología Clínica AutoLink',
        'description' => 'Especialidad de prueba con enlace automático.',
        'parent_id' => null,
    ]);

    expect($specialty->ambulatories()->pluck('ambulatories.id')->all())->toContain($branch->id)
        ->and($specialty->healthCenters()->pluck('health_centers.id')->all())->toContain($center->id);

    /** @var DoctorServiceInterface $doctorService */
    $doctorService = app(DoctorServiceInterface::class);
    $result = $doctorService->store([
        'email' => 'dr.autolink@medicalapp.com',
        'status' => 'active',
        'first_name' => 'Carlos',
        'last_name' => 'Mendoza',
        'nacionality' => 'V',
        'dni' => '21987654',
        'birth_date' => '1988-06-15',
        'gender' => 'M',
        'phone_mobile' => '04141112233',
        'license_number' => 'MPPS-AUTO-01',
        'specialty_ids' => [$specialty->id],
    ]);

    $doctor = $result['doctor']->load(['ambulatories', 'healthCenters', 'specialties', 'user']);

    expect($doctor->ambulatories->pluck('id')->all())->toContain($branch->id)
        ->and($doctor->healthCenters->pluck('id')->all())->toContain($center->id)
        ->and($doctor->specialties->pluck('id')->all())->toContain($specialty->id)
        ->and($doctor->user->active_health_center_id)->toBe($center->id)
        ->and($doctor->user->active_ambulatory_id)->toBe($branch->id);
});
