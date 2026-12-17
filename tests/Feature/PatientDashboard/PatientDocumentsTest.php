<?php

use App\Contracts\SystemParameterServiceInterface;
use App\Enums\ModuleType;
use App\Models\AppointmentBooking;
use App\Models\Module;
use App\Models\PatientDocument;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function createUserWithPatientDashboardRole(): User
{
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $user = User::factory()->create(['active_role_id' => $patientRole->id]);
    $user->roles()->sync([$patientRole->id]);

    return $user;
}

it('requires authentication and patient-dashboard module access for patient documents', function (): void {
    $this->get('/patient-dashboard/documents')->assertRedirect('/login');

    $module = Module::query()->where('name', 'patient-dashboard')->firstOrFail();
    expect($module->type)->toBe(ModuleType::Query);

    $restrictedRole = Role::query()->firstOrCreate(['slug' => 'sin-acceso-docs'], ['name' => 'Sin Acceso Docs']);
    $restrictedUser = User::factory()->create(['active_role_id' => $restrictedRole->id]);
    $restrictedUser->roles()->sync([$restrictedRole->id]);

    $this->actingAs($restrictedUser)
        ->get('/patient-dashboard/documents')
        ->assertForbidden();
});

it('lists, filters, searches, uploads, previews, downloads, updates, and deletes patient pdf documents securely', function (): void {
    Storage::fake('local');

    $patient = createUserWithPatientDashboardRole();
    $otherPatient = createUserWithPatientDashboardRole();

    $booking = AppointmentBooking::query()->create([
        'code' => 'CIT-DOC-001',
        'patient_user_id' => $patient->id,
        'outpatient_center' => 'Sucursal Central',
        'outpatient_location' => 'Clínica Principal',
        'specialty_name' => 'Cardiología',
        'doctor_name' => 'Dr. Lucas Mendoza',
        'appointment_date' => now()->addDays(3)->toDateString(),
        'appointment_time' => '09:00',
        'consultation_reason' => 'Control cardiológico',
        'status' => 'confirmed',
    ]);

    $bookingPdfPath = "patient-documents/{$patient->id}/cita-doc.pdf";
    Storage::disk('local')->put($bookingPdfPath, '%PDF-1.4 fake appointment pdf content');

    $fromBooking = PatientDocument::factory()->create([
        'patient_user_id' => $patient->id,
        'appointment_booking_id' => $booking->id,
        'uploaded_by_user_id' => $patient->id,
        'description' => 'Electrocardiograma de control',
        'document_date' => now()->subDays(5)->toDateString(),
        'original_name' => 'ecg-control.pdf',
        'stored_path' => $bookingPdfPath,
        'disk' => 'local',
        'size_bytes' => 154_000,
    ]);

    $otherPdfPath = "patient-documents/{$otherPatient->id}/ajeno.pdf";
    Storage::disk('local')->put($otherPdfPath, '%PDF-1.4 other patient pdf');

    $otherDoc = PatientDocument::factory()->create([
        'patient_user_id' => $otherPatient->id,
        'uploaded_by_user_id' => $otherPatient->id,
        'description' => 'Informe privado de otro paciente',
        'stored_path' => $otherPdfPath,
        'disk' => 'local',
    ]);

    // 1. Upload manual PDF document
    $manualPdf = UploadedFile::fake()->create('hematologia.pdf', 1200, 'application/pdf');

    $this->actingAs($patient)
        ->post('/patient-dashboard/documents', [
            'description' => 'Hematología completa anual',
            'document_date' => now()->subDay()->toDateString(),
            'file' => $manualPdf,
        ])
        ->assertRedirect('/patient-dashboard/documents');

    $manualDoc = PatientDocument::query()
        ->where('patient_user_id', $patient->id)
        ->whereNull('appointment_booking_id')
        ->firstOrFail();

    expect($manualDoc->disk)->toBe('local')
        ->and($manualDoc->description)->toBe('Hematología completa anual');
    Storage::disk('local')->assertExists($manualDoc->stored_path);

    // 2. Dashboard reflects total count (2) and excludes other patient's document
    $this->actingAs($patient)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_dashboard/Index')
            ->where('documentsCount', 2)
        );

    // 3. Index lists only patient's 2 documents and supports search & source filtering
    $this->actingAs($patient)
        ->get('/patient-dashboard/documents')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_documents/Index')
            ->where('stats.totalDocuments', 2)
            ->where('stats.fromAppointmentsCount', 1)
            ->where('stats.standaloneCount', 1)
            ->has('documents.data', 2)
        );

    $this->actingAs($patient)
        ->get('/patient-dashboard/documents?source=appointment&search=CIT-DOC-001')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_documents/Index')
            ->has('documents.data', 1)
            ->where('documents.data.0.id', $fromBooking->id)
            ->where('documents.data.0.appointment.code', 'CIT-DOC-001')
        );

    // 4. Secure preview & download headers
    $previewResponse = $this->actingAs($patient)
        ->get("/patient-dashboard/documents/{$fromBooking->id}/preview")
        ->assertOk();

    expect($previewResponse->headers->get('content-type'))->toContain('application/pdf')
        ->and($previewResponse->headers->get('content-disposition'))->toContain('inline')
        ->and($previewResponse->headers->get('x-content-type-options'))->toBe('nosniff');

    $downloadResponse = $this->actingAs($patient)
        ->get("/patient-dashboard/documents/{$fromBooking->id}/download")
        ->assertOk();

    expect($downloadResponse->headers->get('content-disposition'))->toContain('attachment')
        ->and($downloadResponse->headers->get('x-content-type-options'))->toBe('nosniff');

    // 5. IDOR isolation: patient cannot preview, download, update, or delete another patient's document
    $this->actingAs($patient)->get("/patient-dashboard/documents/{$otherDoc->id}/preview")->assertForbidden();
    $this->actingAs($patient)->get("/patient-dashboard/documents/{$otherDoc->id}/download")->assertForbidden();
    $this->actingAs($patient)->patch("/patient-dashboard/documents/{$otherDoc->id}", [
        'description' => 'Intento de modificación',
        'document_date' => now()->toDateString(),
    ])->assertForbidden();
    $this->actingAs($patient)->delete("/patient-dashboard/documents/{$otherDoc->id}")->assertForbidden();

    // 6. Update metadata
    $this->actingAs($patient)
        ->patch("/patient-dashboard/documents/{$manualDoc->id}", [
            'description' => 'Hematología y química sanguínea',
            'document_date' => now()->subDays(2)->toDateString(),
        ])
        ->assertRedirect();

    expect($manualDoc->fresh()->description)->toBe('Hematología y química sanguínea');

    // 7. Delete document & remove file from private storage
    $deletedPath = $manualDoc->stored_path;

    $this->actingAs($patient)
        ->delete("/patient-dashboard/documents/{$manualDoc->id}")
        ->assertRedirect('/patient-dashboard/documents');

    expect(PatientDocument::query()->find($manualDoc->id))->toBeNull();
    Storage::disk('local')->assertMissing($deletedPath);
});

it('validates pdf mime type, 5 mb max size, description, and non-future date on upload', function (): void {
    Storage::fake('local');

    $patient = createUserWithPatientDashboardRole();

    $oversizedPdf = UploadedFile::fake()->create('demasiado-grande.pdf', 5200, 'application/pdf');

    $this->actingAs($patient)
        ->post('/patient-dashboard/documents', [
            'description' => 'ab',
            'document_date' => now()->addDays(2)->toDateString(),
            'file' => $oversizedPdf,
        ])
        ->assertSessionHasErrors(['description', 'document_date', 'file']);

    $nonPdf = UploadedFile::fake()->create('imagen.png', 200, 'image/png');

    $this->actingAs($patient)
        ->post('/patient-dashboard/documents', [
            'description' => 'Informe no PDF',
            'document_date' => now()->toDateString(),
            'file' => $nonPdf,
        ])
        ->assertSessionHasErrors(['file']);
});

it('enforces the configured per-user private storage quota on patient document uploads', function (): void {
    Storage::fake('local');

    $patient = createUserWithPatientDashboardRole();
    $superuserRole = Role::query()->where('slug', Role::SUPERUSER_SLUG)->firstOrFail();
    $superuser = User::factory()->create(['active_role_id' => $superuserRole->id]);
    $superuser->roles()->sync([$superuserRole->id]);

    $params = app(SystemParameterServiceInterface::class);
    $params->updateUserPrivateStorageQuotaMb(1, $superuser);

    PatientDocument::factory()->create([
        'patient_user_id' => $patient->id,
        'uploaded_by_user_id' => $patient->id,
        'size_bytes' => 900 * 1024,
        'disk' => 'local',
    ]);

    $this->actingAs($patient)
        ->get('/patient-dashboard/documents')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_documents/Index')
            ->where('storageQuota.quotaMb', 1)
            ->where('storageQuota.usedBytes', 900 * 1024)
        );

    $overflowPdf = UploadedFile::fake()->create('excede-cuota.pdf', 300, 'application/pdf');

    $this->actingAs($patient)
        ->post('/patient-dashboard/documents', [
            'description' => 'Informe que excede cuota',
            'document_date' => now()->toDateString(),
            'file' => $overflowPdf,
        ])
        ->assertSessionHasErrors('file');

    expect(PatientDocument::query()->where('patient_user_id', $patient->id)->count())->toBe(1);
    $params->forgetCache();
});
