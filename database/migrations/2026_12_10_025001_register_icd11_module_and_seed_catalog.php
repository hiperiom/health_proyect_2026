<?php

use App\Enums\ModuleType;
use App\Models\Icd11Code;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $module = DB::table('modules')->where('name', 'icd11')->first();

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'icd11',
                'display_name' => 'Catálogo CIE-11',
                'type' => ModuleType::Search->value,
                'description' => 'Buscador clínico híbrido de la Clasificación Internacional de Enfermedades CIE-11 (OMS Docker local, OMS Cloud OAuth2 y catálogo local PostgreSQL con importador oficial MMS).',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $moduleId = $module->id;
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Catálogo CIE-11',
                'type' => ModuleType::Search->value,
                'description' => 'Buscador clínico híbrido de la Clasificación Internacional de Enfermedades CIE-11 (OMS Docker local, OMS Cloud OAuth2 y catálogo local PostgreSQL con importador oficial MMS).',
                'updated_at' => $now,
            ]);
        }

        $permission = DB::table('permissions')->where('slug', 'icd11.read')->first();

        if ($permission === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => 'View',
                'slug' => 'icd11.read',
                'module' => 'icd11',
                'description' => 'Search and browse the CIE-11 clinical diagnosis catalog',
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

            if (! DB::table('roles_modules_permissions')
                ->where('role_id', $role->id)
                ->where('module_id', $moduleId)
                ->where('permission_id', $permissionId)
                ->exists()) {
                DB::table('roles_modules_permissions')->insert([
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'permission_id' => $permissionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Seed curated Spanish CIE-11 dataset if table is empty
        if (DB::table('icd11_codes')->count() === 0) {
            /** @var list<array<string, mixed>> $entries */
            $entries = require database_path('seeders/data/icd11_es.php');
            $rows = [];

            foreach ($entries as $entry) {
                $chapterCode = (string) $entry['chapter_code'];
                $rows[] = [
                    'code' => (string) $entry['code'],
                    'title' => (string) $entry['title'],
                    'chapter_code' => $chapterCode,
                    'chapter_title' => Icd11Code::CHAPTERS[$chapterCode] ?? 'Capítulo '.$chapterCode,
                    'parent_code' => $entry['parent_code'] ?? null,
                    'linearization_uri' => 'https://icd.who.int/browse/2025-01/mms/es#'.urlencode((string) $entry['code']),
                    'foundation_uri' => null,
                    'definition' => $entry['definition'] ?? null,
                    'inclusions' => isset($entry['inclusions']) ? json_encode($entry['inclusions']) : null,
                    'exclusions' => isset($entry['exclusions']) ? json_encode($entry['exclusions']) : null,
                    'is_leaf' => true,
                    'is_frequent' => (bool) ($entry['is_frequent'] ?? false),
                    'source' => 'seed',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 100) as $chunk) {
                DB::table('icd11_codes')->insert($chunk);
            }
        }
    }

    public function down(): void
    {
        $module = DB::table('modules')->where('name', 'icd11')->first();
        $permission = DB::table('permissions')->where('slug', 'icd11.read')->first();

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
