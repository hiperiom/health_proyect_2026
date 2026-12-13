<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('doctor_ambulatory_specialty')) {
            Schema::create('doctor_ambulatory_specialty', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
                $table->foreignId('ambulatory_id')->constrained('ambulatories')->cascadeOnDelete();
                $table->foreignId('medical_specialty_id')->constrained('medical_specialties')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(
                    ['doctor_id', 'ambulatory_id', 'medical_specialty_id'],
                    'das_doc_branch_spec_unique',
                );
                $table->index(['ambulatory_id', 'medical_specialty_id'], 'das_branch_spec_idx');
                $table->index(['doctor_id', 'medical_specialty_id'], 'das_doc_spec_idx');
            });
        }

        if (
            ! Schema::hasTable('doctors')
            || ! Schema::hasTable('ambulatories')
            || ! Schema::hasTable('medical_specialties')
            || ! Schema::hasTable('ambulatory_doctor')
            || ! Schema::hasTable('doctor_medical_specialty')
        ) {
            return;
        }

        $now = now();

        // Backfill doctor_ambulatory_specialty idempotently from existing doctor-branch and doctor-specialty pivots.
        $pairs = DB::table('ambulatory_doctor as ad')
            ->join('doctor_medical_specialty as dms', 'dms.doctor_id', '=', 'ad.doctor_id')
            ->join('doctors as d', 'd.id', '=', 'ad.doctor_id')
            ->join('ambulatories as a', 'a.id', '=', 'ad.ambulatory_id')
            ->join('medical_specialties as ms', 'ms.id', '=', 'dms.medical_specialty_id')
            ->whereNull('d.deleted_at')
            ->whereNull('a.deleted_at')
            ->whereNull('ms.deleted_at')
            ->select([
                'ad.doctor_id',
                'ad.ambulatory_id',
                'dms.medical_specialty_id',
            ])
            ->distinct()
            ->get();

        foreach ($pairs as $pair) {
            $exists = DB::table('doctor_ambulatory_specialty')
                ->where('doctor_id', $pair->doctor_id)
                ->where('ambulatory_id', $pair->ambulatory_id)
                ->where('medical_specialty_id', $pair->medical_specialty_id)
                ->exists();

            if (! $exists) {
                DB::table('doctor_ambulatory_specialty')->insert([
                    'doctor_id' => $pair->doctor_id,
                    'ambulatory_id' => $pair->ambulatory_id,
                    'medical_specialty_id' => $pair->medical_specialty_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Recalculate ambulatory_medical_specialty and health_center_medical_specialty from active doctors.
        if (Schema::hasTable('ambulatory_medical_specialty')) {
            $branchIds = DB::table('ambulatories')->pluck('id');

            foreach ($branchIds as $branchId) {
                $derivedSpecialtyIds = DB::table('doctor_ambulatory_specialty as das')
                    ->join('doctors as d', 'd.id', '=', 'das.doctor_id')
                    ->join('ambulatory_doctor as ad', function ($join): void {
                        $join->on('ad.doctor_id', '=', 'das.doctor_id')
                            ->on('ad.ambulatory_id', '=', 'das.ambulatory_id');
                    })
                    ->join('medical_specialties as ms', 'ms.id', '=', 'das.medical_specialty_id')
                    ->where('das.ambulatory_id', $branchId)
                    ->where('d.is_active', true)
                    ->whereNull('d.deleted_at')
                    ->where('ms.is_active', true)
                    ->whereNull('ms.deleted_at')
                    ->distinct()
                    ->pluck('das.medical_specialty_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                if ($derivedSpecialtyIds === []) {
                    DB::table('ambulatory_medical_specialty')->where('ambulatory_id', $branchId)->delete();
                } else {
                    DB::table('ambulatory_medical_specialty')
                        ->where('ambulatory_id', $branchId)
                        ->whereNotIn('medical_specialty_id', $derivedSpecialtyIds)
                        ->delete();

                    foreach ($derivedSpecialtyIds as $specId) {
                        $exists = DB::table('ambulatory_medical_specialty')
                            ->where('ambulatory_id', $branchId)
                            ->where('medical_specialty_id', $specId)
                            ->exists();

                        if (! $exists) {
                            DB::table('ambulatory_medical_specialty')->insert([
                                'ambulatory_id' => $branchId,
                                'medical_specialty_id' => $specId,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        }
                    }
                }
            }
        }

        if (Schema::hasTable('health_center_medical_specialty') && Schema::hasTable('ambulatory_medical_specialty')) {
            $centerIds = DB::table('health_centers')->pluck('id');

            foreach ($centerIds as $centerId) {
                $derivedCenterSpecIds = DB::table('ambulatory_medical_specialty as ams')
                    ->join('ambulatories as a', 'a.id', '=', 'ams.ambulatory_id')
                    ->where('a.health_center_id', $centerId)
                    ->where('a.is_active', true)
                    ->whereNull('a.deleted_at')
                    ->distinct()
                    ->pluck('ams.medical_specialty_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                if ($derivedCenterSpecIds === []) {
                    DB::table('health_center_medical_specialty')->where('health_center_id', $centerId)->delete();
                } else {
                    DB::table('health_center_medical_specialty')
                        ->where('health_center_id', $centerId)
                        ->whereNotIn('medical_specialty_id', $derivedCenterSpecIds)
                        ->delete();

                    foreach ($derivedCenterSpecIds as $specId) {
                        $exists = DB::table('health_center_medical_specialty')
                            ->where('health_center_id', $centerId)
                            ->where('medical_specialty_id', $specId)
                            ->exists();

                        if (! $exists) {
                            DB::table('health_center_medical_specialty')->insert([
                                'health_center_id' => $centerId,
                                'medical_specialty_id' => $specId,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        }
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_ambulatory_specialty');
    }
};
