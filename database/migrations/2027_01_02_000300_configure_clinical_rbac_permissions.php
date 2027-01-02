<?php

declare(strict_types=1);

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('roles')
            || ! Schema::hasTable('modules')
            || ! Schema::hasTable('permissions')
            || ! Schema::hasTable('roles_modules')
            || ! Schema::hasTable('roles_modules_permissions')
        ) {
            return;
        }

        $now = now();

        $clinicalTimelineModuleId = DB::table('modules')->where('name', 'clinical-timeline')->value('id');
        $medicalRecordsModuleId = DB::table('modules')->where('name', 'medical-records')->value('id');

        if ($clinicalTimelineModuleId === null || $medicalRecordsModuleId === null) {
            return;
        }

        $granularPermissions = [
            ['slug' => 'clinical-timeline.read-own', 'name' => 'View Own', 'module' => 'clinical-timeline', 'description' => 'View own (and authorized dependents) longitudinal clinical timeline', 'roles' => ['paciente']],
            ['slug' => 'clinical-notes.create-medical', 'name' => 'Create Medical Notes', 'module' => 'clinical-timeline', 'description' => 'Create and sign SOAP medical evolutions and diagnoses', 'roles' => [Role::SUPERUSER_SLUG, 'doctor']],
            ['slug' => 'clinical-notes.create-nursing', 'name' => 'Create Nursing Notes', 'module' => 'clinical-timeline', 'description' => 'Create and sign nursing notes, MAR records, and preconsultation checks', 'roles' => [Role::SUPERUSER_SLUG, 'enfermeria']],
            ['slug' => 'vital-signs.create', 'name' => 'Record Vital Signs', 'module' => 'clinical-timeline', 'description' => 'Record and sign patient triage and vital signs', 'roles' => [Role::SUPERUSER_SLUG, 'doctor', 'enfermeria']],
            ['slug' => 'prescriptions.create', 'name' => 'Issue Prescriptions', 'module' => 'clinical-timeline', 'description' => 'Create and sign medical prescriptions', 'roles' => [Role::SUPERUSER_SLUG, 'doctor']],
            ['slug' => 'diagnostic-reports.order', 'name' => 'Order Diagnostics', 'module' => 'clinical-timeline', 'description' => 'Order laboratory/imaging studies and record interpretations', 'roles' => [Role::SUPERUSER_SLUG, 'doctor']],
            ['slug' => 'diagnostic-reports.sample', 'name' => 'Collect Sample', 'module' => 'clinical-timeline', 'description' => 'Mark diagnostic orders as sample collected', 'roles' => [Role::SUPERUSER_SLUG, 'doctor', 'enfermeria']],
            ['slug' => 'diagnostic-reports.validate', 'name' => 'Validate Patient Study', 'module' => 'clinical-timeline', 'description' => 'Validate or reject external studies contributed by patients', 'roles' => [Role::SUPERUSER_SLUG, 'doctor']],
            ['slug' => 'diagnostic-reports.upload-patient', 'name' => 'Upload External Study', 'module' => 'clinical-timeline', 'description' => 'Upload patient-contributed diagnostic studies pending medical validation', 'roles' => ['paciente']],
            ['slug' => 'admissions-procedures.create', 'name' => 'Manage Admissions & Procedures', 'module' => 'clinical-timeline', 'description' => 'Create and sign hospital admissions, surgical notes, and epicrisis', 'roles' => [Role::SUPERUSER_SLUG, 'doctor']],
            ['slug' => 'medical-histories.manage', 'name' => 'Manage Histories & Alerts', 'module' => 'clinical-timeline', 'description' => 'Manage medical history entries, allergies, and chronic conditions', 'roles' => [Role::SUPERUSER_SLUG, 'doctor', 'enfermeria']],
            ['slug' => 'clinical-addenda.create', 'name' => 'Create Addendum', 'module' => 'clinical-timeline', 'description' => 'Append immutable addenda to signed clinical records', 'roles' => [Role::SUPERUSER_SLUG, 'doctor', 'enfermeria']],
        ];

        $roleIdsBySlug = DB::table('roles')->pluck('id', 'slug')->all();

        foreach ($granularPermissions as $spec) {
            $permId = DB::table('permissions')->where('slug', $spec['slug'])->value('id');
            if ($permId === null) {
                $permId = DB::table('permissions')->insertGetId([
                    'name' => $spec['name'],
                    'slug' => $spec['slug'],
                    'module' => $spec['module'],
                    'description' => $spec['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($spec['roles'] as $slug) {
                $roleId = $roleIdsBySlug[$slug] ?? null;
                if ($roleId === null) {
                    continue;
                }

                DB::table('roles_modules')->insertOrIgnore([
                    'role_id' => $roleId,
                    'module_id' => $clinicalTimelineModuleId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('roles_modules_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'module_id' => $clinicalTimelineModuleId,
                    'permission_id' => $permId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Ensure patient role also gets `clinical-timeline.read` so module gate works smoothly
        $patientRoleId = $roleIdsBySlug['paciente'] ?? null;
        $timelineReadPermId = DB::table('permissions')->where('slug', 'clinical-timeline.read')->value('id');
        if ($patientRoleId !== null && $timelineReadPermId !== null) {
            DB::table('roles_modules')->insertOrIgnore([
                'role_id' => $patientRoleId,
                'module_id' => $clinicalTimelineModuleId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('roles_modules_permissions')->insertOrIgnore([
                'role_id' => $patientRoleId,
                'module_id' => $clinicalTimelineModuleId,
                'permission_id' => $timelineReadPermId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Medico-legal rule: Revoke `medical-records.delete` from ALL roles
        $deletePermId = DB::table('permissions')->where('slug', 'medical-records.delete')->value('id');
        if ($deletePermId !== null) {
            DB::table('roles_modules_permissions')
                ->where('module_id', $medicalRecordsModuleId)
                ->where('permission_id', $deletePermId)
                ->delete();
        }

        // Restrict `asistencial` on `medical-records` to read-only (metadata/MRN lookup)
        $asistencialRoleId = $roleIdsBySlug['asistencial'] ?? null;
        if ($asistencialRoleId !== null) {
            $restrictedPermIds = DB::table('permissions')
                ->whereIn('slug', ['medical-records.create', 'medical-records.update', 'medical-records.delete'])
                ->pluck('id')
                ->all();

            if ($restrictedPermIds !== []) {
                DB::table('roles_modules_permissions')
                    ->where('role_id', $asistencialRoleId)
                    ->where('module_id', $medicalRecordsModuleId)
                    ->whereIn('permission_id', $restrictedPermIds)
                    ->delete();
            }
        }
    }

    public function down(): void
    {
        $slugs = [
            'clinical-timeline.read-own',
            'clinical-notes.create-medical',
            'clinical-notes.create-nursing',
            'vital-signs.create',
            'prescriptions.create',
            'diagnostic-reports.order',
            'diagnostic-reports.sample',
            'diagnostic-reports.validate',
            'diagnostic-reports.upload-patient',
            'admissions-procedures.create',
            'medical-histories.manage',
            'clinical-addenda.create',
        ];

        $permIds = DB::table('permissions')->whereIn('slug', $slugs)->pluck('id')->all();
        if ($permIds !== []) {
            DB::table('roles_modules_permissions')->whereIn('permission_id', $permIds)->delete();
            DB::table('permissions')->whereIn('id', $permIds)->delete();
        }
    }
};
