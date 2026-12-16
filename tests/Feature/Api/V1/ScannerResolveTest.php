<?php

declare(strict_types=1);

use App\Enums\ClinicalActivityType;
use App\Enums\ModuleType;
use App\Models\ClinicalActivity;
use App\Models\MedicalRecord;
use App\Models\Module;
use App\Models\NursingInventoryItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function createScannerSuperuser(): User
{
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

it('requires authentication and valid payload on POST /api/v1/scanner/resolve', function (): void {
    $this->postJson('/api/v1/scanner/resolve', ['codigo' => 'PAC-1'])
        ->assertUnauthorized();

    $user = createScannerSuperuser();

    $this->actingAs($user)
        ->postJson('/api/v1/scanner/resolve', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['codigo']);

    $this->actingAs($user)
        ->postJson('/api/v1/scanner/resolve', ['codigo' => 'A'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['codigo']);
});

it('registers health-scanner module under query type and enforces role permissions', function (): void {
    $this->get('/health-scanner')->assertRedirect('/login');

    $module = Module::query()->where('name', 'health-scanner')->firstOrFail();
    expect($module->display_name)->toBe('Escáner Clínico')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'health-scanner.read')->exists())->toBeTrue();

    $restrictedRole = Role::query()->firstOrCreate(['slug' => 'sin-acceso-scanner'], ['name' => 'Sin Acceso Scanner']);
    $restrictedUser = User::factory()->create(['active_role_id' => $restrictedRole->id]);
    $restrictedUser->roles()->sync([$restrictedRole->id]);

    $this->actingAs($restrictedUser)
        ->get('/health-scanner')
        ->assertForbidden();

    $superuser = createScannerSuperuser();

    $this->actingAs($superuser)
        ->get('/health-scanner')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('health_scanner/Index')
            ->has('sampleCodes')
        );
});

it('resolves a patient by PAC prefix and by MRN code with HTTP 200', function (): void {
    $operator = createScannerSuperuser();
    $patientUser = User::factory()->create(['name' => 'María Rodríguez']);

    UsersProfile::factory()->create([
        'user_id' => $patientUser->id,
        'created_by_user_id' => $operator->id,
        'first_name' => 'María',
        'last_name' => 'Rodríguez',
        'dni' => '22014778',
        'birth_date' => '1990-05-15',
    ]);

    $record = MedicalRecord::query()->create([
        'mrn' => 'MRN-2026-00991',
        'fhir_uuid' => (string) Str::uuid(),
        'patient_user_id' => $patientUser->id,
        'blood_type' => 'O+',
        'allergies' => ['Penicilina'],
        'status' => 'active',
        'opened_by_user_id' => $operator->id,
    ]);

    $this->actingAs($operator)
        ->postJson('/api/v1/scanner/resolve', [
            'codigo' => 'PAC-'.$patientUser->id,
            'source' => 'hid',
        ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('entity_type', 'patient')
        ->assertJsonPath('status', 'resolved')
        ->assertJsonPath('data.mrn', $record->mrn)
        ->assertJsonPath('data.full_name', 'María Rodríguez')
        ->assertJsonPath('data.blood_type', 'O+');

    $this->actingAs($operator)
        ->postJson('/api/v1/scanner/resolve', [
            'codigo' => $record->mrn,
            'source' => 'camera',
        ])
        ->assertOk()
        ->assertJsonPath('entity_type', 'patient')
        ->assertJsonPath('data.user_id', $patientUser->id);
});

it('resolves a lab order by LAB prefix with HTTP 200', function (): void {
    $operator = createScannerSuperuser();
    $patientUser = User::factory()->create(['name' => 'Carlos Pérez']);

    $record = MedicalRecord::query()->create([
        'mrn' => 'MRN-2026-00992',
        'fhir_uuid' => (string) Str::uuid(),
        'patient_user_id' => $patientUser->id,
        'status' => 'active',
        'opened_by_user_id' => $operator->id,
    ]);

    $activity = ClinicalActivity::query()->create([
        'medical_record_id' => $record->id,
        'activity_code' => 'LAB-2026-0042',
        'activity_type' => ClinicalActivityType::LabExam,
        'title' => 'Hematología Completa',
        'lab_test_name' => 'Hematología Completa + Plaquetas',
        'lab_flag' => 'normal',
        'performed_by_user_id' => $operator->id,
    ]);

    $this->actingAs($operator)
        ->postJson('/api/v1/scanner/resolve', [
            'codigo' => $activity->activity_code,
            'source' => 'hid',
        ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('entity_type', 'lab_order')
        ->assertJsonPath('status', 'resolved')
        ->assertJsonPath('data.activity_code', 'LAB-2026-0042')
        ->assertJsonPath('data.mrn', 'MRN-2026-00992');
});

it('resolves valid commercial EAN-13 and GS1 DataMatrix medications and returns 422 for expired or blocked items', function (): void {
    $operator = createScannerSuperuser();

    $validItem = NursingInventoryItem::query()->create([
        'cart_name' => 'Carro Urgencias',
        'item_name' => 'Ceftriaxona 1 g IV',
        'barcode' => '7509988776655',
        'gtin' => '07509988776655',
        'lot_number' => 'LOT-CEF-28A',
        'expires_at' => now()->addMonths(10)->toDateString(),
        'unit' => 'viales',
        'quantity' => 15,
        'min_threshold' => 4,
        'restock_status' => 'ok',
        'is_blocked' => false,
    ]);

    // Commercial EAN-13 lookup -> 200 OK
    $this->actingAs($operator)
        ->postJson('/api/v1/scanner/resolve', [
            'codigo' => $validItem->barcode,
            'source' => 'camera',
        ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('entity_type', 'medication')
        ->assertJsonPath('status', 'resolved')
        ->assertJsonPath('data.item_name', 'Ceftriaxona 1 g IV');

    // GS1 DataMatrix with FNC1 (\x1D) -> 200 OK + decoded GS1 payload
    $gs1Raw = "]d201075099887766551728063010LOT-GS1-OK\x1D21SER-1001";
    $this->actingAs($operator)
        ->postJson('/api/v1/scanner/resolve', [
            'codigo' => $gs1Raw,
            'source' => 'hid',
        ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('gs1.is_gs1', true)
        ->assertJsonPath('gs1.gtin', '07509988776655')
        ->assertJsonPath('gs1.lot', 'LOT-GS1-OK')
        ->assertJsonPath('gs1.expiry_date', '2028-06-30')
        ->assertJsonPath('data.lot_number', 'LOT-GS1-OK');

    // Expired GS1 AI (17) pack date on an otherwise active DB item -> HTTP 422
    $this->actingAs($operator)
        ->postJson('/api/v1/scanner/resolve', [
            'codigo' => '(01)07509988776655(17)230515(10)LOT-OLD',
            'source' => 'hid',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('entity_type', 'medication')
        ->assertJsonPath('status', 'expired')
        ->assertJsonPath('data.expires_at', '2023-05-15');

    // Blocked item -> HTTP 422
    $blockedItem = NursingInventoryItem::query()->create([
        'cart_name' => 'Carro B',
        'item_name' => 'Heparina Sódica 5000 UI',
        'barcode' => '7501112223334',
        'gtin' => '07501112223334',
        'lot_number' => 'LOT-HEP-Q1',
        'expires_at' => now()->addMonths(8)->toDateString(),
        'unit' => 'frascos',
        'quantity' => 5,
        'min_threshold' => 2,
        'restock_status' => 'ok',
        'is_blocked' => true,
        'blocked_reason' => 'Alerta de calidad en lote.',
    ]);

    $this->actingAs($operator)
        ->postJson('/api/v1/scanner/resolve', [
            'codigo' => $blockedItem->barcode,
            'source' => 'manual',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('entity_type', 'medication')
        ->assertJsonPath('status', 'blocked');

    // Unknown code -> HTTP 404
    $this->actingAs($operator)
        ->postJson('/api/v1/scanner/resolve', [
            'codigo' => '(01)09999999999999(17)290101(10)DESCONOCIDO',
            'source' => 'camera',
        ])
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('entity_type', 'medication')
        ->assertJsonPath('status', 'not_found')
        ->assertJsonPath('gs1.is_gs1', true);
});
