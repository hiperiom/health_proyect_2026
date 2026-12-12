<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('health_centers') || ! Schema::hasTable('ambulatories')) {
            return;
        }

        DB::transaction(function (): void {
            $now = now();

            $primaryCenter = DB::table('health_centers')
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->first(['id', 'name'])
                ?? DB::table('health_centers')
                    ->whereNull('deleted_at')
                    ->orderBy('id')
                    ->first(['id', 'name'])
                ?? DB::table('health_centers')
                    ->orderBy('id')
                    ->first(['id', 'name']);

            if ($primaryCenter === null) {
                return;
            }

            DB::table('health_centers')
                ->where('id', $primaryCenter->id)
                ->update([
                    'is_active' => true,
                    'deleted_at' => null,
                    'updated_at' => $now,
                ]);

            $primaryBranch = DB::table('ambulatories')
                ->where('health_center_id', $primaryCenter->id)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->first(['id'])
                ?? DB::table('ambulatories')
                    ->where('is_active', true)
                    ->whereNull('deleted_at')
                    ->orderBy('id')
                    ->first(['id'])
                ?? DB::table('ambulatories')
                    ->whereNull('deleted_at')
                    ->orderBy('id')
                    ->first(['id'])
                ?? DB::table('ambulatories')
                    ->orderBy('id')
                    ->first(['id']);

            if ($primaryBranch === null) {
                $primaryBranchId = (int) DB::table('ambulatories')->insertGetId([
                    'health_center_id' => $primaryCenter->id,
                    'name' => 'Sede Principal · '.$primaryCenter->name,
                    'description' => 'Sede ambulatoria principal vinculada a '.$primaryCenter->name.'.',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $primaryBranchId = (int) $primaryBranch->id;

                DB::table('ambulatories')
                    ->where('id', $primaryBranchId)
                    ->update([
                        'health_center_id' => $primaryCenter->id,
                        'is_active' => true,
                        'deleted_at' => null,
                        'updated_at' => $now,
                    ]);
            }

            // Reassign foreign keys on related tables before deleting excess centers and branches.
            if (Schema::hasTable('appointment_bookings')) {
                if (Schema::hasColumn('appointment_bookings', 'health_center_id')) {
                    DB::table('appointment_bookings')
                        ->whereNotNull('health_center_id')
                        ->where('health_center_id', '!=', $primaryCenter->id)
                        ->update(['health_center_id' => $primaryCenter->id]);
                }

                if (Schema::hasColumn('appointment_bookings', 'ambulatory_id')) {
                    DB::table('appointment_bookings')
                        ->whereNotNull('ambulatory_id')
                        ->where('ambulatory_id', '!=', $primaryBranchId)
                        ->update(['ambulatory_id' => $primaryBranchId]);
                }
            }

            if (Schema::hasTable('users')) {
                if (Schema::hasColumn('users', 'active_health_center_id')) {
                    DB::table('users')
                        ->whereNotNull('active_health_center_id')
                        ->where('active_health_center_id', '!=', $primaryCenter->id)
                        ->update(['active_health_center_id' => $primaryCenter->id]);
                }

                if (Schema::hasColumn('users', 'active_ambulatory_id')) {
                    DB::table('users')
                        ->whereNotNull('active_ambulatory_id')
                        ->where('active_ambulatory_id', '!=', $primaryBranchId)
                        ->update(['active_ambulatory_id' => $primaryBranchId]);
                }
            }

            if (Schema::hasTable('clinical_episodes') && Schema::hasColumn('clinical_episodes', 'ambulatory_id')) {
                DB::table('clinical_episodes')
                    ->whereNotNull('ambulatory_id')
                    ->where('ambulatory_id', '!=', $primaryBranchId)
                    ->update(['ambulatory_id' => $primaryBranchId]);
            }

            if (Schema::hasTable('clinical_activities') && Schema::hasColumn('clinical_activities', 'ambulatory_id')) {
                DB::table('clinical_activities')
                    ->whereNotNull('ambulatory_id')
                    ->where('ambulatory_id', '!=', $primaryBranchId)
                    ->update(['ambulatory_id' => $primaryBranchId]);
            }

            // Move every active medical specialty to the single remaining branch and health center.
            if (Schema::hasTable('medical_specialties')) {
                $specialtyIds = DB::table('medical_specialties')
                    ->whereNull('deleted_at')
                    ->pluck('id');

                if (Schema::hasTable('ambulatory_medical_specialty')) {
                    DB::table('ambulatory_medical_specialty')
                        ->where('ambulatory_id', '!=', $primaryBranchId)
                        ->delete();

                    foreach ($specialtyIds as $specialtyId) {
                        DB::table('ambulatory_medical_specialty')->insertOrIgnore([
                            'ambulatory_id' => $primaryBranchId,
                            'medical_specialty_id' => (int) $specialtyId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }

                if (Schema::hasTable('health_center_medical_specialty')) {
                    DB::table('health_center_medical_specialty')
                        ->where('health_center_id', '!=', $primaryCenter->id)
                        ->delete();

                    foreach ($specialtyIds as $specialtyId) {
                        DB::table('health_center_medical_specialty')->insertOrIgnore([
                            'health_center_id' => $primaryCenter->id,
                            'medical_specialty_id' => (int) $specialtyId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            // Ensure every user with the doctor role has an active doctors record.
            $doctorRoleUserIds = [];
            if (Schema::hasTable('roles') && Schema::hasTable('users_roles') && Schema::hasTable('doctors')) {
                $doctorRoleId = DB::table('roles')->where('slug', 'doctor')->value('id');

                if ($doctorRoleId !== null) {
                    $doctorRoleUserIds = DB::table('users_roles')
                        ->join('users', 'users.id', '=', 'users_roles.user_id')
                        ->where('users_roles.role_id', $doctorRoleId)
                        ->pluck('users.id')
                        ->map(fn ($id): int => (int) $id)
                        ->all();

                    foreach ($doctorRoleUserIds as $doctorRoleUserId) {
                        if (DB::table('doctors')->where('user_id', $doctorRoleUserId)->doesntExist()) {
                            DB::table('doctors')->insert([
                                'user_id' => $doctorRoleUserId,
                                'is_active' => true,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        }
                    }
                }
            }

            // Move every active doctor to the single remaining branch, health center, and ensure at least one specialty.
            if (Schema::hasTable('doctors')) {
                $doctorRows = DB::table('doctors')
                    ->whereNull('deleted_at')
                    ->get(['id', 'user_id']);

                $doctorIds = $doctorRows->pluck('id')->map(fn ($id): int => (int) $id)->all();

                if (Schema::hasTable('ambulatory_doctor')) {
                    DB::table('ambulatory_doctor')
                        ->where('ambulatory_id', '!=', $primaryBranchId)
                        ->delete();

                    foreach ($doctorIds as $doctorId) {
                        DB::table('ambulatory_doctor')->insertOrIgnore([
                            'ambulatory_id' => $primaryBranchId,
                            'doctor_id' => $doctorId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }

                if (Schema::hasTable('health_center_doctor')) {
                    DB::table('health_center_doctor')
                        ->where('health_center_id', '!=', $primaryCenter->id)
                        ->delete();

                    foreach ($doctorIds as $doctorId) {
                        DB::table('health_center_doctor')->insertOrIgnore([
                            'health_center_id' => $primaryCenter->id,
                            'doctor_id' => $doctorId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }

                if (Schema::hasTable('doctor_medical_specialty') && Schema::hasTable('medical_specialties')) {
                    $defaultSpecialtyId = DB::table('medical_specialties')
                        ->whereNull('deleted_at')
                        ->whereRaw('LOWER(name) = ?', ['medicina interna'])
                        ->orderBy('id')
                        ->value('id')
                        ?? DB::table('medical_specialties')
                            ->whereNull('deleted_at')
                            ->orderBy('id')
                            ->value('id');

                    if ($defaultSpecialtyId !== null) {
                        foreach ($doctorIds as $doctorId) {
                            if (DB::table('doctor_medical_specialty')->where('doctor_id', $doctorId)->doesntExist()) {
                                DB::table('doctor_medical_specialty')->insertOrIgnore([
                                    'doctor_id' => $doctorId,
                                    'medical_specialty_id' => (int) $defaultSpecialtyId,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ]);
                            }
                        }
                    }
                }

                // Ensure all doctor users have their active health center and branch populated.
                $doctorUserIds = array_values(array_unique(array_merge(
                    $doctorRows->pluck('user_id')->filter()->map(fn ($id): int => (int) $id)->all(),
                    $doctorRoleUserIds,
                )));

                if (
                    $doctorUserIds !== []
                    && Schema::hasTable('users')
                    && Schema::hasColumn('users', 'active_health_center_id')
                    && Schema::hasColumn('users', 'active_ambulatory_id')
                ) {
                    DB::table('users')
                        ->whereIn('id', $doctorUserIds)
                        ->update([
                            'active_health_center_id' => $primaryCenter->id,
                            'active_ambulatory_id' => $primaryBranchId,
                            'updated_at' => $now,
                        ]);
                }
            }

            // Physically remove all redundant branches and health centers.
            DB::table('ambulatories')
                ->where('id', '!=', $primaryBranchId)
                ->delete();

            DB::table('health_centers')
                ->where('id', '!=', $primaryCenter->id)
                ->delete();
        });
    }

    public function down(): void
    {
        // Non-destructive consolidation migration: redundant facilities are not restored.
    }
};
