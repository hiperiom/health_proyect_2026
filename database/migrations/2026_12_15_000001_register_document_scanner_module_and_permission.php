<?php

use App\Enums\ModuleType;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $module = DB::table('modules')->where('name', 'document-scanner')->first();

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'document-scanner',
                'display_name' => 'Escáner OCR',
                'type' => ModuleType::Query->value,
                'description' => 'Escaneo de documentos clínicos (imágenes y PDF) con extracción de texto en español mediante Tesseract OCR.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $moduleId = $module->id;
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Escáner OCR',
                'type' => ModuleType::Query->value,
                'description' => 'Escaneo de documentos clínicos (imágenes y PDF) con extracción de texto en español mediante Tesseract OCR.',
                'updated_at' => $now,
            ]);
        }

        $permission = DB::table('permissions')->where('slug', 'document-scanner.read')->first();

        if ($permission === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => 'View',
                'slug' => 'document-scanner.read',
                'module' => 'document-scanner',
                'description' => 'View and use the Escáner OCR experimental document scanner',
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
        $module = DB::table('modules')->where('name', 'document-scanner')->first();
        $permission = DB::table('permissions')->where('slug', 'document-scanner.read')->first();

        if ($module !== null) {
            DB::table('roles_modules_permissions')->where('module_id', $module->id)->delete();
            DB::table('roles_modules')->where('module_id', $module->id)->delete();
            DB::table('modules')->where('id', $module->id)->delete();
        }

        if ($permission !== null) {
            DB::table('permissions')->where('id', $permission->id)->delete();
        }
    }
};
