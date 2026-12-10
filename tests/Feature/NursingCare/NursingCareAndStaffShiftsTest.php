<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\NursingAlert;
use App\Models\NursingCareRecord;
use App\Models\NursingInventoryItem;
use App\Models\Role;
use App\Models\StaffShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function grantModulesAndPermissions(string $roleSlug, string $roleName, array $modulePermissions): Role
{
    $role = Role::query()->firstOrCreate(['slug' => $roleSlug], ['name' => $roleName]);

    foreach ($modulePermissions as $moduleName => $permSlugs) {
        $module = Module::query()->where('name', $moduleName)->firstOrFail();
        $role->modules()->syncWithoutDetaching([$module->id]);

        $permissionIds = DB::table('permissions')
            ->whereIn('slug', $permSlugs)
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

it('registers nursing-care and staff-shifts modules and enforces active-role authorization', function (): void {
    $this->get('/nursing-care')->assertRedirect('/login');
    $this->get('/staff-shifts')->assertRedirect('/login');

    $nursingModule = Module::query()->where('name', 'nursing-care')->firstOrFail();
    $shiftsModule = Module::query()->where('name', 'staff-shifts')->firstOrFail();

    expect($nursingModule->display_name)->toBe('Control de Enfermería')
        ->and($nursingModule->type)->toBe(ModuleType::Crud)
        ->and($shiftsModule->display_name)->toBe('Guardias Asistenciales')
        ->and($shiftsModule->type)->toBe(ModuleType::Crud);

    $blockedRole = Role::query()->firstOrCreate(['slug' => 'sin-acceso-enfermeria'], ['name' => 'Sin Acceso']);
    $blockedUser = User::factory()->create(['active_role_id' => $blockedRole->id]);
    $blockedUser->roles()->sync([$blockedRole->id]);

    $this->actingAs($blockedUser)->get('/nursing-care')->assertForbidden();
    $this->actingAs($blockedUser)->get('/staff-shifts')->assertForbidden();
});

it('manages nursing care rounds, automatic critical vitals alerts, medication stock, evolution, and restock', function (): void {
    $nurseRole = grantModulesAndPermissions('enfermeria-qa', 'Enfermería QA', [
        'nursing-care' => ['nursing-care.read', 'nursing-care.create', 'nursing-care.update', 'nursing-care.delete'],
        'staff-shifts' => ['staff-shifts.read', 'staff-shifts.create', 'staff-shifts.update', 'staff-shifts.delete'],
    ]);

    $nurse = User::factory()->create(['active_role_id' => $nurseRole->id]);
    $nurse->roles()->sync([$nurseRole->id]);

    $shift = StaffShift::factory()->create([
        'staff_name' => 'Enf. Sara García',
        'staff_category' => 'nurse',
        'status' => 'active',
    ]);

    $cartItem = NursingInventoryItem::query()->create([
        'cart_name' => 'Carro A',
        'item_name' => 'Paracetamol 1 g Test',
        'unit' => 'viales',
        'quantity' => 6,
        'min_threshold' => 5,
        'restock_status' => 'ok',
    ]);

    // 1. Create a new care round assigned to the shift
    $this->actingAs($nurse)
        ->post('/nursing-care', [
            'staff_shift_id' => $shift->id,
            'round_time' => '10:00',
            'patient_name' => 'Roberto Ruiz',
            'bed_code' => 'Cama 203',
            'acuity_level' => 'stable',
            'care_tasks' => ['Constantes vitales', 'Revisar IV'],
        ])
        ->assertRedirect("/nursing-care?shift_id={$shift->id}");

    $record = NursingCareRecord::query()->where('bed_code', 'Cama 203')->latest('id')->firstOrFail();
    $firstTaskId = $record->care_tasks[0]['id'];

    // 2. Toggle checklist task
    $this->actingAs($nurse)
        ->patch("/nursing-care/{$record->id}/toggle-task", ['task_id' => $firstTaskId])
        ->assertRedirect();

    expect($record->refresh()->care_tasks[0]['completed'])->toBeTrue();

    // 3. Record abnormal vitals -> sets critical flag and auto-generates open NursingAlert
    $this->actingAs($nurse)
        ->patch("/nursing-care/{$record->id}/vitals", [
            'bp' => '148/92',
            'hr' => 112,
            'temp' => 38.1,
            'spo2' => 95,
            'glucose' => 210,
            'ketones' => 'Neg',
            'insulin' => 'Pendiente',
        ])
        ->assertRedirect();

    $record->refresh();
    expect($record->is_critical)->toBeTrue()
        ->and($record->vitals['glucose'])->toBe(210);

    $generatedAlert = NursingAlert::query()
        ->where('nursing_care_record_id', $record->id)
        ->where('status', 'open')
        ->firstOrFail();

    // 4. Resolve alert
    $this->actingAs($nurse)
        ->patch("/nursing-care/alerts/{$generatedAlert->id}/resolve", [
            'resolution_note' => 'Dr. Alex Chen notificado.',
        ])
        ->assertRedirect();

    expect($generatedAlert->refresh()->status)->toBe('resolved');

    // 5. Administer medication and decrement cart inventory
    $this->actingAs($nurse)
        ->post("/nursing-care/{$record->id}/medications", [
            'drug' => 'Paracetamol 1 g',
            'dose' => '1 vial',
            'route' => 'IV',
            'inventory_item_id' => $cartItem->id,
        ])
        ->assertRedirect();

    expect($record->refresh()->medication_log)->toHaveCount(1)
        ->and($cartItem->refresh()->quantity)->toBe(5)
        ->and($cartItem->restock_status)->toBe('waiting');

    // 6. Add evolution note
    $this->actingAs($nurse)
        ->post("/nursing-care/{$record->id}/evolution", [
            'note' => 'Paciente mejora tras antipirético, vía periférica permeable.',
        ])
        ->assertRedirect();

    expect($record->refresh()->evolution_notes)->toHaveCount(1);

    // 7. Request warehouse restock
    $this->actingAs($nurse)
        ->post('/nursing-care/inventory/restock', [
            'inventory_item_id' => $cartItem->id,
        ])
        ->assertRedirect();

    expect($cartItem->refresh()->restock_status)->toBe('requested');

    // 8. NursingCare Inertia workspace loads with shift & team
    $this->actingAs($nurse)
        ->get("/nursing-care?shift_id={$shift->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('nursing_care/Index')
            ->where('activeShift.id', $shift->id)
            ->has('careRecords', 1)
        );
});

it('concatenates staff-shifts SBAR handover by transferring open nursing rounds and alerts to incoming shift', function (): void {
    $role = grantModulesAndPermissions('coordinacion-qa', 'Coordinación QA', [
        'nursing-care' => ['nursing-care.read', 'nursing-care.create', 'nursing-care.update', 'nursing-care.delete'],
        'staff-shifts' => ['staff-shifts.read', 'staff-shifts.create', 'staff-shifts.update', 'staff-shifts.delete'],
    ]);

    $coordinator = User::factory()->create(['active_role_id' => $role->id]);
    $coordinator->roles()->sync([$role->id]);

    // Create outgoing morning shift & incoming afternoon shift
    $outgoingShift = StaffShift::factory()->create([
        'shift_type' => 'morning',
        'staff_name' => 'Enf. Sara García',
        'staff_category' => 'nurse',
        'status' => 'active',
    ]);

    $incomingShift = StaffShift::factory()->create([
        'shift_type' => 'afternoon',
        'staff_name' => 'Enf. Valeria Mendoza',
        'staff_category' => 'nurse',
        'status' => 'scheduled',
    ]);

    $openRound = NursingCareRecord::factory()->create([
        'staff_shift_id' => $outgoingShift->id,
        'patient_name' => 'Carmen López',
        'bed_code' => 'Cama 205',
        'status' => 'in_progress',
        'is_critical' => true,
    ]);

    $openAlert = NursingAlert::query()->create([
        'staff_shift_id' => $outgoingShift->id,
        'nursing_care_record_id' => $openRound->id,
        'bed_or_scope' => 'Cama 205',
        'title' => 'Glucemia Alta (180 mg/dL)',
        'severity' => 'alert',
        'action_label' => 'Informar Médico',
        'action_type' => 'notify_doctor',
        'status' => 'open',
    ]);

    // Staff-shifts page loads cleanly
    $this->actingAs($coordinator)
        ->get('/staff-shifts')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('staff_shifts/Index')
            ->where('can.accessNursingCare', true)
        );

    // Execute SBAR handover with round/alert transfer
    $this->actingAs($coordinator)
        ->post("/staff-shifts/{$outgoingShift->id}/handover", [
            'handed_over_to_shift_id' => $incomingShift->id,
            'handover_notes' => 'SBAR: Cama 205 con glucemia 180 mg/dL, repetir control a las 16:00.',
            'transfer_open_rounds' => true,
        ])
        ->assertRedirect();

    expect($outgoingShift->refresh()->status)->toBe('completed')
        ->and($outgoingShift->handed_over_to_shift_id)->toBe($incomingShift->id)
        ->and($incomingShift->refresh()->status)->toBe('active')
        ->and($openRound->refresh()->staff_shift_id)->toBe($incomingShift->id)
        ->and($openAlert->refresh()->staff_shift_id)->toBe($incomingShift->id);
});
