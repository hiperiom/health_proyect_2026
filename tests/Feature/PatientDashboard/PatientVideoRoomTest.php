<?php

use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\FamilyRelationshipType;
use App\Enums\RelativeDelegationStatus;
use App\Enums\RelativeManagementMode;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\Module;
use App\Models\PatientRelative;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function createRoleWithModulePermissions(string $slug, string $name, string $moduleName, array $permissionSlugs): Role
{
    $role = Role::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
    $module = Module::query()->where('name', $moduleName)->firstOrFail();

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

it('allows the owning patient and authorized representative to load state, request OpenVidu token, and upload PDF/JPG/PNG studies up to 10 MB', function (): void {
    Storage::fake('local');

    $patientRole = createRoleWithModulePermissions('paciente', 'Paciente', 'patient-dashboard', ['patient-dashboard.read']);
    $doctorRole = createRoleWithModulePermissions('doctor', 'Doctor', 'telemedicine', ['telemedicine.read', 'telemedicine.create']);

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $representative = User::factory()->create(['active_role_id' => $patientRole->id]);
    $representative->roles()->sync([$patientRole->id]);

    PatientRelative::query()->create([
        'user_id' => $representative->id,
        'relative_user_id' => $patient->id,
        'relationship_type' => FamilyRelationshipType::Child->value,
        'management_mode' => RelativeManagementMode::MinorDependent->value,
        'delegation_status' => RelativeDelegationStatus::Active->value,
    ]);

    $doctorUser = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctorUser->roles()->sync([$doctorRole->id]);
    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id]);
    $center = HealthCenter::factory()->create(['is_active' => true]);
    $ambulatory = Ambulatory::factory()->create([
        'health_center_id' => $center->id,
        'is_active' => true,
    ]);
    $doctor->healthCenters()->sync([$center->id]);
    $doctor->ambulatories()->sync([$ambulatory->id]);

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctorUser->name,
        'appointment_modality' => AppointmentModality::Video,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    // Owner loads state
    $this->actingAs($patient)
        ->getJson("/dashboard/paciente/patient-dashboard/appointments/{$booking->id}/video-room/state")
        ->assertOk()
        ->assertJsonPath('session.booking_id', $booking->id)
        ->assertJsonPath('session.booking_code', $booking->code)
        ->assertJsonCount(0, 'attachments');

    // Authorized representative also gets access to token
    $this->actingAs($representative)
        ->postJson("/dashboard/paciente/patient-dashboard/appointments/{$booking->id}/video-room/token")
        ->assertOk()
        ->assertJsonPath('participant_role', 'patient')
        ->assertJsonStructure(['connection' => ['session_id', 'mode']]);

    // Upload PDF
    $pdfRes = $this->actingAs($patient)
        ->postJson("/dashboard/paciente/patient-dashboard/appointments/{$booking->id}/video-room/documents", [
            'file' => UploadedFile::fake()->create('rm_cerebral.pdf', 1200, 'application/pdf'),
        ])
        ->assertCreated()
        ->assertJsonPath('document.file_kind', 'pdf')
        ->assertJsonPath('document.mime_type', 'application/pdf');

    $pdfId = (int) $pdfRes->json('document.id');

    // Upload JPG
    $jpgRes = $this->actingAs($patient)
        ->postJson("/dashboard/paciente/patient-dashboard/appointments/{$booking->id}/video-room/documents", [
            'file' => UploadedFile::fake()->image('electroencefalograma.jpg', 800, 600),
        ])
        ->assertCreated()
        ->assertJsonPath('document.file_kind', 'image')
        ->assertJsonPath('document.mime_type', 'image/jpeg');

    $jpgId = (int) $jpgRes->json('document.id');

    // Upload PNG
    $this->actingAs($patient)
        ->postJson("/dashboard/paciente/patient-dashboard/appointments/{$booking->id}/video-room/documents", [
            'file' => UploadedFile::fake()->image('placa.png', 640, 480),
        ])
        ->assertCreated()
        ->assertJsonPath('document.file_kind', 'image')
        ->assertJsonPath('document.mime_type', 'image/png');

    // Patient preview & download work with nosniff and private cache control
    $this->actingAs($patient)
        ->get("/dashboard/paciente/patient-dashboard/appointments/{$booking->id}/video-room/documents/{$pdfId}/preview")
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($patient)
        ->get("/dashboard/paciente/patient-dashboard/appointments/{$booking->id}/video-room/documents/{$jpgId}/download")
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Assigned doctor can list and preview the patient's uploaded studies via telemedicine routes
    $session = TelemedicineSession::query()->where('appointment_booking_id', $booking->id)->firstOrFail();

    $this->actingAs($doctorUser)
        ->getJson("/dashboard/doctor/telemedicine/{$session->id}/attachments")
        ->assertOk()
        ->assertJsonCount(3, 'attachments');

    $this->actingAs($doctorUser)
        ->get("/dashboard/doctor/telemedicine/{$session->id}/documents/{$jpgId}/preview")
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('enforces anti-IDOR, booking status guards, and file type/size validation for the patient video room', function (): void {
    Storage::fake('local');

    $patientRole = createRoleWithModulePermissions('paciente', 'Paciente', 'patient-dashboard', ['patient-dashboard.read']);
    $doctorRole = createRoleWithModulePermissions('doctor', 'Doctor', 'telemedicine', ['telemedicine.read', 'telemedicine.create']);

    $owner = User::factory()->create(['active_role_id' => $patientRole->id]);
    $owner->roles()->sync([$patientRole->id]);

    $intruder = User::factory()->create(['active_role_id' => $patientRole->id]);
    $intruder->roles()->sync([$patientRole->id]);

    $assignedDoctorUser = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $assignedDoctorUser->roles()->sync([$doctorRole->id]);
    $assignedDoctor = Doctor::factory()->create(['user_id' => $assignedDoctorUser->id]);

    $otherDoctorUser = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $otherDoctorUser->roles()->sync([$doctorRole->id]);

    $videoBooking = AppointmentBooking::factory()->create([
        'patient_user_id' => $owner->id,
        'doctor_id' => $assignedDoctor->id,
        'appointment_modality' => AppointmentModality::Video,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $pendingBooking = AppointmentBooking::factory()->create([
        'patient_user_id' => $owner->id,
        'doctor_id' => $assignedDoctor->id,
        'appointment_modality' => AppointmentModality::Video,
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
    ]);

    $inPersonBooking = AppointmentBooking::factory()->create([
        'patient_user_id' => $owner->id,
        'doctor_id' => $assignedDoctor->id,
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    // Intruder gets 403 on state, token, upload
    $this->actingAs($intruder)
        ->getJson("/dashboard/paciente/patient-dashboard/appointments/{$videoBooking->id}/video-room/state")
        ->assertForbidden();

    $this->actingAs($intruder)
        ->postJson("/dashboard/paciente/patient-dashboard/appointments/{$videoBooking->id}/video-room/token")
        ->assertForbidden();

    $this->actingAs($intruder)
        ->postJson("/dashboard/paciente/patient-dashboard/appointments/{$videoBooking->id}/video-room/documents", [
            'file' => UploadedFile::fake()->create('hack.pdf', 100, 'application/pdf'),
        ])
        ->assertForbidden();

    // Pending video booking returns 409
    $this->actingAs($owner)
        ->getJson("/dashboard/paciente/patient-dashboard/appointments/{$pendingBooking->id}/video-room/state")
        ->assertStatus(409);

    // In-person booking returns 403
    $this->actingAs($owner)
        ->getJson("/dashboard/paciente/patient-dashboard/appointments/{$inPersonBooking->id}/video-room/state")
        ->assertForbidden();

    // Reject unsupported extension (.txt) and files > 10 MB
    $this->actingAs($owner)
        ->postJson("/dashboard/paciente/patient-dashboard/appointments/{$videoBooking->id}/video-room/documents", [
            'file' => UploadedFile::fake()->create('nota.txt', 20, 'text/plain'),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);

    $this->actingAs($owner)
        ->postJson("/dashboard/paciente/patient-dashboard/appointments/{$videoBooking->id}/video-room/documents", [
            'file' => UploadedFile::fake()->create('pesado.pdf', 11000, 'application/pdf'),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);

    // Upload valid doc and verify unassigned doctor cannot preview it
    $uploaded = $this->actingAs($owner)
        ->postJson("/dashboard/paciente/patient-dashboard/appointments/{$videoBooking->id}/video-room/documents", [
            'file' => UploadedFile::fake()->create('estudio.pdf', 200, 'application/pdf'),
        ])
        ->assertCreated();

    $docId = (int) $uploaded->json('document.id');
    $session = TelemedicineSession::query()->where('appointment_booking_id', $videoBooking->id)->firstOrFail();

    $this->actingAs($otherDoctorUser)
        ->get("/dashboard/doctor/telemedicine/{$session->id}/documents/{$docId}/preview")
        ->assertForbidden();

    // Verify patient still blocked from standalone telemedicine endpoints
    $this->actingAs($owner)
        ->getJson("/dashboard/paciente/telemedicine/{$session->id}/attachments")
        ->assertForbidden();
});
