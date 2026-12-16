<?php

declare(strict_types=1);

use App\Enums\ModuleType;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nursing_inventory_items')) {
            Schema::table('nursing_inventory_items', function (Blueprint $table): void {
                if (! Schema::hasColumn('nursing_inventory_items', 'barcode')) {
                    $table->string('barcode', 64)->nullable()->index()->after('item_name');
                }

                if (! Schema::hasColumn('nursing_inventory_items', 'gtin')) {
                    $table->string('gtin', 14)->nullable()->index()->after('barcode');
                }

                if (! Schema::hasColumn('nursing_inventory_items', 'lot_number')) {
                    $table->string('lot_number', 64)->nullable()->after('gtin');
                }

                if (! Schema::hasColumn('nursing_inventory_items', 'expires_at')) {
                    $table->date('expires_at')->nullable()->after('lot_number');
                }

                if (! Schema::hasColumn('nursing_inventory_items', 'is_blocked')) {
                    $table->boolean('is_blocked')->default(false)->after('expires_at');
                }

                if (! Schema::hasColumn('nursing_inventory_items', 'blocked_reason')) {
                    $table->string('blocked_reason', 255)->nullable()->after('is_blocked');
                }
            });

            $this->backfillSeededInventoryBarcodes();
        }

        $now = now();
        $module = DB::table('modules')->where('name', 'health-scanner')->first();

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'health-scanner',
                'display_name' => 'Escáner Clínico',
                'type' => ModuleType::Query->value,
                'description' => 'Escáner clínico híbrido de códigos de barras, QR y DataMatrix GS1 para pacientes, medicamentos/insumos y órdenes de laboratorio.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $moduleId = $module->id;
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Escáner Clínico',
                'type' => ModuleType::Query->value,
                'description' => 'Escáner clínico híbrido de códigos de barras, QR y DataMatrix GS1 para pacientes, medicamentos/insumos y órdenes de laboratorio.',
                'updated_at' => $now,
            ]);
        }

        $permission = DB::table('permissions')->where('slug', 'health-scanner.read')->first();

        if ($permission === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => 'View',
                'slug' => 'health-scanner.read',
                'module' => 'health-scanner',
                'description' => 'View and use the Escáner Clínico hybrid barcode/QR/GS1 scanner',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $permissionId = $permission->id;
        }

        $targetSlugs = [Role::SUPERUSER_SLUG, 'administrador', 'doctor', 'enfermeria', 'asistencial'];
        $roles = DB::table('roles')->whereIn('slug', $targetSlugs)->get(['id']);

        foreach ($roles as $role) {
            if (! DB::table('roles_modules')->where('role_id', $role->id)->where('module_id', $moduleId)->exists()) {
                DB::table('roles_modules')->insert([
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (! DB::table('roles_modules_permissions')->where('role_id', $role->id)->where('module_id', $moduleId)->where('permission_id', $permissionId)->exists()) {
                DB::table('roles_modules_permissions')->insert([
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'permission_id' => $permissionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        $module = DB::table('modules')->where('name', 'health-scanner')->first();
        $permission = DB::table('permissions')->where('slug', 'health-scanner.read')->first();

        if ($module !== null) {
            DB::table('roles_modules_permissions')->where('module_id', $module->id)->delete();
            DB::table('roles_modules')->where('module_id', $module->id)->delete();
            DB::table('modules')->where('id', $module->id)->delete();
        }

        if ($permission !== null) {
            DB::table('permissions')->where('id', $permission->id)->delete();
        }

        if (Schema::hasTable('nursing_inventory_items')) {
            Schema::table('nursing_inventory_items', function (Blueprint $table): void {
                $columns = ['blocked_reason', 'is_blocked', 'expires_at', 'lot_number', 'gtin', 'barcode'];
                $existing = array_values(array_filter(
                    $columns,
                    static fn (string $column): bool => Schema::hasColumn('nursing_inventory_items', $column)
                ));

                if ($existing !== []) {
                    $table->dropColumn($existing);
                }
            });
        }
    }

    private function backfillSeededInventoryBarcodes(): void
    {
        $now = now();

        $catalog = [
            'Paracetamol 1 g IV' => [
                'barcode' => '7501234567893',
                'gtin' => '07501234567893',
                'lot_number' => 'LOT-PAR-2027A',
                'expires_at' => $now->copy()->addMonths(18)->toDateString(),
                'is_blocked' => false,
                'blocked_reason' => null,
            ],
            'Insulina Rápida 100 UI/mL' => [
                'barcode' => '7501234567909',
                'gtin' => '07501234567909',
                'lot_number' => 'LOT-INS-2026B',
                'expires_at' => $now->copy()->addDays(15)->toDateString(),
                'is_blocked' => false,
                'blocked_reason' => null,
            ],
            'Suero Fisiológico 0.9% 500 mL' => [
                'barcode' => '7501234567916',
                'gtin' => '07501234567916',
                'lot_number' => 'LOT-SF-2024Z',
                'expires_at' => '2025-06-30',
                'is_blocked' => false,
                'blocked_reason' => null,
            ],
            'Metformina 850 mg' => [
                'barcode' => '7501234567923',
                'gtin' => '07501234567923',
                'lot_number' => 'LOT-MET-2026X',
                'expires_at' => $now->copy()->addMonths(12)->toDateString(),
                'is_blocked' => true,
                'blocked_reason' => 'Lote en cuarentena preventiva por alerta sanitaria de farmacia.',
            ],
            'Aspirina 100 mg' => [
                'barcode' => '7501234567930',
                'gtin' => '07501234567930',
                'lot_number' => 'LOT-ASP-2027C',
                'expires_at' => $now->copy()->addMonths(14)->toDateString(),
                'is_blocked' => false,
                'blocked_reason' => null,
            ],
            'Catéter IV 20G + Apósito estéril' => [
                'barcode' => '7501234567947',
                'gtin' => '07501234567947',
                'lot_number' => 'LOT-CAT-2028A',
                'expires_at' => $now->copy()->addMonths(24)->toDateString(),
                'is_blocked' => false,
                'blocked_reason' => null,
            ],
        ];

        foreach ($catalog as $itemName => $attributes) {
            DB::table('nursing_inventory_items')
                ->where('item_name', $itemName)
                ->whereNull('gtin')
                ->update(array_merge($attributes, ['updated_at' => $now]));
        }
    }
};
