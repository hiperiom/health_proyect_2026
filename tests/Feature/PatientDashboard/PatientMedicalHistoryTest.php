<?php

use App\Contracts\DoctorDashboardServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\ClinicalRecordStatus;
use App\Enums\ClinicalVisibility;
use App\Enums\FamilyRelationshipType;
use App\Enums\Gender;
use App\Enums\MedicalHistoryCategory;
use App\Enums\RelativeDelegationStatus;
use App\Enums\RelativeManagementMode;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalHistory;
use App\Models\MedicalRecord;
use App\Models\Module;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\PatientRelative;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use App\Models\UsersProfile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function pmhCreateRoleWithPermissions(string $slug, string $name, array $modulePermissions): Role
{
    $role = Role::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);

    foreach ($modulePermissions as $moduleName => $permissionSlugs) {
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
    }

    return $role;
}

function pmhAttachActiveFacility(Doctor $doctor): array
{
    $center = HealthCenter::factory()->create(['is_active' => true]);
    $ambulatory = Ambulatory::factory()->create([
        'health_center_id' => $center->id,
        'is_active' => true,
    ]);
    $doctor->healthCenters()->sync([$center->id]);
    $doctor->ambulatories()->sync([$ambulatory->id]);

    return [$center, $ambulatory];
}

it('allows patient owner and authorized representative to manage all 5 antecedent types while enforcing anti-IDOR and legacy record sync', function (): void {
    $patientRole = pmhCreateRoleWithPermissions('paciente', 'Paciente', [
        'patient-dashboard' => ['patient-dashboard.read'],
    ]);

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $representative = User::factory()->create(['active_role_id' => $patientRole->id]);
    $representative->roles()->sync([$patientRole->id]);

    $stranger = User::factory()->create(['active_role_id' => $patientRole->id]);
    $stranger->roles()->sync([$patientRole->id]);

    PatientRelative::query()->create([
        'user_id' => $representative->id,
        'relative_user_id' => $patient->id,
        'relationship_type' => FamilyRelationshipType::Child->value,
        'management_mode' => RelativeManagementMode::MinorDependent->value,
        'delegation_status' => RelativeDelegationStatus::Active->value,
    ]);

    // 1. Allergy
    $this->actingAs($patient)
        ->post('/dashboard/paciente/patient-dashboard/medical-history', [
            'type' => 'allergy',
            'substance' => 'Penicilina',
            'category' => 'medication',
            'criticality' => 'high',
            'reaction' => 'Urticaria',
        ])
        ->assertRedirect('/dashboard/paciente/patient-dashboard/medical-history');

    // 2. Condition
    $this->actingAs($patient)
        ->post('/dashboard/paciente/patient-dashboard/medical-history', [
            'type' => 'condition',
            'display_name' => 'Asma bronquial',
            'category' => 'chronic',
            'severity' => 'moderate',
            'onset_date' => '2020-05-10',
        ])
        ->assertRedirect('/dashboard/paciente/patient-dashboard/medical-history');

    // 3. Surgery
    $this->actingAs($patient)
        ->post('/dashboard/paciente/patient-dashboard/medical-history', [
            'type' => 'surgery',
            'title' => 'Apendicectomía',
            'description' => 'Sin complicaciones',
            'event_date' => '2019-03-14',
        ])
        ->assertRedirect('/dashboard/paciente/patient-dashboard/medical-history');

    // 4. Hospitalization (by authorized representative)
    $this->actingAs($representative)
        ->post('/dashboard/paciente/patient-dashboard/medical-history', [
            'beneficiary_user_id' => $patient->id,
            'type' => 'hospitalization',
            'title' => 'Neumonía comunitaria',
            'description' => '3 días en observación',
            'event_date' => '2022-01-20',
        ])
        ->assertRedirect("/dashboard/paciente/patient-dashboard/medical-history?beneficiary_user_id={$patient->id}");

    // 5. Permanent medication
    $this->actingAs($patient)
        ->post('/dashboard/paciente/patient-dashboard/medical-history', [
            'type' => 'medication',
            'title' => 'Salbutamol inhalador',
            'description' => '2 inhalaciones SOS',
        ])
        ->assertRedirect('/dashboard/paciente/patient-dashboard/medical-history');

    $record = MedicalRecord::query()->where('patient_user_id', $patient->id)->firstOrFail();

    expect($record->allergies)->toContain('Penicilina');
    expect($record->chronic_medications)->toContain('Salbutamol inhalador (2 inhalaciones SOS)');
    expect($record->surgical_history)->toContain('Apendicectomía (2019)');

    $allergy = PatientAllergy::query()->where('medical_record_id', $record->id)->firstOrFail();
    $condition = PatientCondition::query()->where('medical_record_id', $record->id)->firstOrFail();
    $surgery = MedicalHistory::query()->where('medical_record_id', $record->id)->where('category', MedicalHistoryCategory::Surgical)->firstOrFail();
    $hosp = MedicalHistory::query()->where('medical_record_id', $record->id)->where('category', MedicalHistoryCategory::Hospitalization)->firstOrFail();
    $med = MedicalHistory::query()->where('medical_record_id', $record->id)->where('category', MedicalHistoryCategory::Pharmacological)->firstOrFail();

    expect($allergy->recorded_by_role)->toBe('paciente');
    expect($condition->recorded_by_role)->toBe('paciente');
    expect($surgery->status)->toBe(ClinicalRecordStatus::Draft);
    expect($surgery->signed_at)->toBeNull();
    expect($hosp->author_role_slug)->toBe('paciente');
    expect($med->signed_at)->toBeNull();

    // Index page exposes all 5 counts and pendingValidation = 5
    $this->actingAs($patient)
        ->get('/dashboard/paciente/patient-dashboard/medical-history')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_medical_history/Index')
            ->where('antecedents.summary.allergies', 1)
            ->where('antecedents.summary.conditions', 1)
            ->where('antecedents.summary.surgeries', 1)
            ->where('antecedents.summary.hospitalizations', 1)
            ->where('antecedents.summary.medications', 1)
            ->where('antecedents.summary.pendingValidation', 5),
        );

    // Update & delete own unvalidated item works
    $this->actingAs($patient)
        ->patch("/dashboard/paciente/patient-dashboard/medical-history/allergy/{$allergy->id}", [
            'substance' => 'Amoxicilina',
            'category' => 'medication',
            'criticality' => 'high',
            'reaction' => 'Erupción severa',
        ])
        ->assertRedirect('/dashboard/paciente/patient-dashboard/medical-history');

    expect($allergy->refresh()->substance)->toBe('Amoxicilina');
    expect($record->refresh()->allergies)->toContain('Amoxicilina');

    // Stranger cannot view or mutate patient antecedents (anti-IDOR)
    $this->actingAs($stranger)
        ->get("/dashboard/paciente/patient-dashboard/medical-history?beneficiary_user_id={$patient->id}")
        ->assertForbidden();

    $this->actingAs($stranger)
        ->post('/dashboard/paciente/patient-dashboard/medical-history', [
            'beneficiary_user_id' => $patient->id,
            'type' => 'allergy',
            'substance' => 'Látex',
            'category' => 'latex',
            'criticality' => 'medium',
        ])
        ->assertForbidden();

    $this->actingAs($stranger)
        ->delete("/dashboard/paciente/patient-dashboard/medical-history/allergy/{$allergy->id}", [
            'beneficiary_user_id' => $patient->id,
        ])
        ->assertForbidden();
});

it('prevents patients from editing or deleting doctor-created or validated items and syncs across telemedicine, consultation, and doctor dashboard', function (): void {
    $patientRole = pmhCreateRoleWithPermissions('paciente', 'Paciente', [
        'patient-dashboard' => ['patient-dashboard.read'],
    ]);
    $doctorRole = pmhCreateRoleWithPermissions('doctor', 'Doctor', [
        'telemedicine' => ['telemedicine.read', 'telemedicine.create'],
        'medical-consultation' => ['medical-consultation.read'],
        'doctor-dashboard' => ['doctor-dashboard.read'],
    ]);

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $doctorUser = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctorUser->roles()->sync([$doctorRole->id]);
    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id]);
    [$center, $ambulatory] = pmhAttachActiveFacility($doctor);

    $record = MedicalRecord::factory()->create([
        'patient_user_id' => $patient->id,
        'status' => 'active',
    ]);

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctorUser->name,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'appointment_modality' => AppointmentModality::Video,
        'status' => AppointmentBookingStatus::Confirmed->value,
        'appointment_date' => now()->toDateString(),
    ]);

    $session = TelemedicineSession::query()
        ->where('appointment_booking_id', $booking->id)
        ->first();

    if ($session === null) {
        $session = TelemedicineSession::query()->create([
            'code' => 'TLM-TEST-001',
            'openvidu_session_id' => 'ov-test-001',
            'appointment_booking_id' => $booking->id,
            'doctor_user_id' => $doctorUser->id,
            'patient_user_id' => $patient->id,
            'specialty_name' => 'Medicina General',
            'reason' => 'Control',
            'status' => 'active',
            'scheduled_at' => now(),
        ]);
    } else {
        $session->update([
            'doctor_user_id' => $doctorUser->id,
            'patient_user_id' => $patient->id,
            'status' => 'active',
        ]);
    }

    // Patient creates an allergy and a surgery
    $this->actingAs($patient)->post('/dashboard/paciente/patient-dashboard/medical-history', [
        'type' => 'allergy',
        'substance' => 'Ibuprofeno',
        'category' => 'medication',
        'criticality' => 'high',
    ]);
    $this->actingAs($patient)->post('/dashboard/paciente/patient-dashboard/medical-history', [
        'type' => 'surgery',
        'title' => 'Colecistectomía',
        'event_date' => '2021-06-01',
    ]);

    // Doctor-created signed history (immutable for patient)
    $doctorHistory = MedicalHistory::query()->create([
        'history_code' => 'HIS-2027-99999',
        'medical_record_id' => $record->id,
        'category' => MedicalHistoryCategory::Hospitalization,
        'title' => 'Ingreso por arritmia',
        'status' => ClinicalRecordStatus::Signed,
        'visibility' => ClinicalVisibility::PatientVisible,
        'author_user_id' => $doctorUser->id,
        'author_role_slug' => 'doctor',
        'signed_at' => now(),
        'signed_by_user_id' => $doctorUser->id,
        'occurred_at' => now(),
    ]);

    $patientAllergy = PatientAllergy::query()->where('medical_record_id', $record->id)->firstOrFail();
    $patientSurgery = MedicalHistory::query()->where('medical_record_id', $record->id)->where('category', MedicalHistoryCategory::Surgical)->firstOrFail();

    // Patient cannot edit or delete doctor-created signed entry
    $this->actingAs($patient)
        ->patch("/dashboard/paciente/patient-dashboard/medical-history/hospitalization/{$doctorHistory->id}", [
            'title' => 'Modificado ilegal',
        ])
        ->assertForbidden();

    $this->actingAs($patient)
        ->delete("/dashboard/paciente/patient-dashboard/medical-history/hospitalization/{$doctorHistory->id}")
        ->assertForbidden();

    // Telemedicine index hydrates structured antecedents
    $this->actingAs($doctorUser)
        ->get('/dashboard/doctor/telemedicine')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('telemedicine/Index')
            ->where('sessions.0.medical_history_snapshot.allergy_names.0', 'Ibuprofeno')
            ->where('sessions.0.medical_history_snapshot.surgery_titles.0', 'Colecistectomía')
            ->where('sessions.0.medical_history_snapshot.hospitalization_titles.0', 'Ingreso por arritmia'),
        );

    // Doctor validates allergy from telemedicine
    $this->actingAs($doctorUser)
        ->postJson("/dashboard/doctor/telemedicine/{$session->id}/antecedents/allergy/{$patientAllergy->id}/validate")
        ->assertOk()
        ->assertJsonPath('medical_history_snapshot.allergies.0.is_verified_by_doctor', true);

    expect($patientAllergy->refresh()->recorded_by_role)->toBe('doctor');

    // Once validated, patient can no longer edit or delete that allergy
    $this->actingAs($patient)
        ->delete("/dashboard/paciente/patient-dashboard/medical-history/allergy/{$patientAllergy->id}")
        ->assertForbidden();

    // Medical consultation index includes antecedents + validation endpoint signs surgery
    $this->actingAs($doctorUser)
        ->get("/dashboard/doctor/medical-consultation?booking={$booking->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medical_consultation/Index')
            ->where('medicalRecord.antecedents.summary.allergies', 1)
            ->where('medicalRecord.antecedents.summary.surgeries', 1)
            ->where('medicalRecord.antecedents.summary.hospitalizations', 1),
        );

    $this->actingAs($doctorUser)
        ->postJson("/dashboard/doctor/medical-consultation/{$record->id}/antecedents/surgery/{$patientSurgery->id}/validate")
        ->assertOk()
        ->assertJsonPath('antecedents.surgeries.0.is_verified_by_doctor', true);

    expect($patientSurgery->refresh()->signed_at)->not->toBeNull();
    expect($patientSurgery->status)->toBe(ClinicalRecordStatus::Signed);
    expect($patientSurgery->signature_hash)->not->toBeNull();

    // DoctorDashboardService includes structured antecedents in clinicalSnapshot
    $dashboardService = app(DoctorDashboardServiceInterface::class);
    $home = $dashboardService->getHomeDashboardPayload($doctorUser, now()->toDateString());
    $allHomeBookings = array_merge($home['consultationBookings'] ?? [], $home['managementBookings'] ?? []);
    $found = collect($allHomeBookings)->firstWhere('id', $booking->id);

    expect($found)->not->toBeNull();
    expect($found['clinicalSnapshot']['allergies'][0]['substance'])->toBe('Ibuprofeno');
    expect($found['clinicalSnapshot']['allergies'][0]['isPatientReported'])->toBeFalse();
    expect($found['clinicalSnapshot']['surgeries'][0]['title'])->toBe('Colecistectomía');
    expect($found['clinicalSnapshot']['hospitalizations'][0]['title'])->toBe('Ingreso por arritmia');
});

it('enriches doctor telemedicine patient payload with short_name, gender, pediatric age, representative, NHC, allergies summary, and reason fallback', function (): void {
    $patientRole = pmhCreateRoleWithPermissions('paciente', 'Paciente', [
        'patient-dashboard' => ['patient-dashboard.read'],
    ]);
    $doctorRole = pmhCreateRoleWithPermissions('doctor', 'Doctor', [
        'telemedicine' => ['telemedicine.read', 'telemedicine.create'],
    ]);

    $representative = User::factory()->create([
        'name' => 'María Elena Gómez Pérez',
        'active_role_id' => $patientRole->id,
    ]);
    $representative->roles()->sync([$patientRole->id]);
    UsersProfile::factory()->create([
        'user_id' => $representative->id,
        'first_name' => 'María Elena',
        'last_name' => 'Gómez Pérez',
        'gender' => Gender::Female,
    ]);

    $child = User::factory()->create([
        'name' => 'Sofía Valentina Gómez Pérez',
        'active_role_id' => $patientRole->id,
    ]);
    $child->roles()->sync([$patientRole->id]);
    UsersProfile::factory()->create([
        'user_id' => $child->id,
        'first_name' => 'Sofía Valentina',
        'last_name' => 'Gómez Pérez',
        'gender' => Gender::Female,
        'birth_date' => now()->subYears(8)->toDateString(),
    ]);

    PatientRelative::query()->create([
        'user_id' => $representative->id,
        'relative_user_id' => $child->id,
        'relationship_type' => FamilyRelationshipType::Child->value,
        'management_mode' => RelativeManagementMode::MinorDependent->value,
        'delegation_status' => RelativeDelegationStatus::Active->value,
    ]);

    $doctorUser = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctorUser->roles()->sync([$doctorRole->id]);
    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id]);
    [$center, $ambulatory] = pmhAttachActiveFacility($doctor);

    $record = MedicalRecord::factory()->create([
        'patient_user_id' => $child->id,
        'mrn' => 'HCE-PED-0099',
        'status' => 'active',
    ]);

    PatientAllergy::query()->create([
        'medical_record_id' => $record->id,
        'substance' => 'Amoxicilina',
        'category' => 'medication',
        'criticality' => 'high',
        'clinical_status' => 'active',
        'recorded_by_user_id' => $child->id,
        'recorded_by_role' => 'paciente',
        'recorded_at' => now(),
    ]);

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $child->id,
        'booked_by_user_id' => $representative->id,
        'doctor_id' => $doctor->id,
        'doctor_name' => $doctorUser->name,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'appointment_modality' => AppointmentModality::Video,
        'status' => AppointmentBookingStatus::Confirmed->value,
        'consultation_reason' => 'Control pediátrico por tos persistente',
    ]);

    $session = TelemedicineSession::query()
        ->where('appointment_booking_id', $booking->id)
        ->firstOrFail();

    $session->update([
        'doctor_user_id' => $doctorUser->id,
        'patient_user_id' => $child->id,
        'reason' => '',
        'status' => 'active',
    ]);

    $this->actingAs($doctorUser)
        ->get('/dashboard/doctor/telemedicine')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('telemedicine/Index')
            ->where('sessions.0.reason', 'Control pediátrico por tos persistente')
            ->where('sessions.0.patient.short_name', 'Sofía Gómez')
            ->where('sessions.0.patient.initials', 'SG')
            ->where('sessions.0.patient.gender', 'F')
            ->where('sessions.0.patient.age', 8)
            ->where('sessions.0.patient.age_label', '8 años')
            ->where('sessions.0.patient.is_pediatric', true)
            ->where('sessions.0.patient.representative_name', 'María Gómez')
            ->where('sessions.0.patient.medical_record_number', 'HCE-PED-0099')
            ->where('sessions.0.patient.hce_url', "/dashboard/doctor/clinical-timeline?record={$record->id}")
            ->where('sessions.0.patient.allergies_summary', 'Amoxicilina'),
        );
});
