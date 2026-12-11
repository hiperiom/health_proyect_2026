<?php

use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Enums\UserStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        if (! DB::table('health_centers')->exists() || ! DB::table('medical_specialties')->exists()) {
            return;
        }

        // 1. Ensure each active Health Center has at least one active branch (Sucursal).
        $activeCenters = DB::table('health_centers')
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'name']);

        foreach ($activeCenters as $center) {
            $hasActiveBranch = DB::table('ambulatories')
                ->where('health_center_id', $center->id)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->exists();

            if (! $hasActiveBranch) {
                DB::table('ambulatories')->insert([
                    'health_center_id' => $center->id,
                    'name' => 'Sede Principal · '.$center->name,
                    'description' => 'Sede ambulatoria y diagnóstica principal vinculada a '.$center->name.'.',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 2. Load specialties by name and ensure real active doctors exist for demo branches.
        $specialties = DB::table('medical_specialties')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->keyBy(fn (object $s): string => mb_strtolower(trim((string) $s->name)));

        $findSpecId = function (string $name) use ($specialties): ?int {
            $found = $specialties->get(mb_strtolower($name));

            return $found ? (int) $found->id : null;
        };

        $cardioId = $findSpecId('Cardiología');
        $medInternaId = $findSpecId('Medicina Interna');
        $pediatriaId = $findSpecId('Pediatría');
        $ginecoId = $findSpecId('Ginecología y Obstetricia');
        $traumaId = $findSpecId('Traumatología y Ortopedia');
        $neuroId = $findSpecId('Neurología');

        $doctorRoleId = DB::table('roles')->where('slug', 'doctor')->value('id');

        $demoDoctors = [
            [
                'email' => 'dra.elena.silva@medicalapp.com',
                'name' => 'Dra. Elena Carolina Silva Paredes',
                'license' => 'MPPS-912045',
                'bio' => 'Especialista en Pediatría y Control de Niño Sano con 10 años de experiencia clínica.',
                'specialty_ids' => array_values(array_filter([$pediatriaId, $medInternaId])),
            ],
            [
                'email' => 'dr.javier.castro@medicalapp.com',
                'name' => 'Dr. Javier Antonio Castro Morales',
                'license' => 'MPPS-884312',
                'bio' => 'Traumatólogo y Ortopedista especializado en medicina deportiva y cirugía articular.',
                'specialty_ids' => array_values(array_filter([$traumaId, $medInternaId])),
            ],
            [
                'email' => 'dra.laura.ortiz@medicalapp.com',
                'name' => 'Dra. Laura Patricia Ortiz Delgado',
                'license' => 'MPPS-903771',
                'bio' => 'Neuróloga clínica y especialista en Ginecología preventiva y atención integral.',
                'specialty_ids' => array_values(array_filter([$neuroId, $ginecoId])),
            ],
        ];

        $doctorIds = DB::table('doctors')
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if (count($doctorIds) < 3) {
            foreach ($demoDoctors as $docSeed) {
                $userId = DB::table('users')->where('email', $docSeed['email'])->value('id');

                if (! $userId) {
                    $userId = DB::table('users')->insertGetId([
                        'name' => $docSeed['name'],
                        'email' => $docSeed['email'],
                        'email_verified_at' => $now,
                        'password' => Hash::make('12345678'),
                        'status' => UserStatus::Active->value,
                        'active_role_id' => $doctorRoleId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    if ($doctorRoleId) {
                        DB::table('users_roles')->insertOrIgnore([
                            'role_id' => $doctorRoleId,
                            'user_id' => $userId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }

                $doctorId = DB::table('doctors')->where('user_id', $userId)->value('id');

                if (! $doctorId) {
                    $doctorId = DB::table('doctors')->insertGetId([
                        'user_id' => $userId,
                        'license_number' => $docSeed['license'],
                        'hire_date' => now()->subYears(2)->toDateString(),
                        'bio' => $docSeed['bio'],
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                foreach ($docSeed['specialty_ids'] as $specId) {
                    DB::table('doctor_medical_specialty')->insertOrIgnore([
                        'doctor_id' => $doctorId,
                        'medical_specialty_id' => $specId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                $doctorIds[] = (int) $doctorId;
            }
        }

        $doctorIds = array_values(array_unique($doctorIds));

        // 3. Link active branches to distinct specialties and matching active doctors.
        $activeBranches = DB::table('ambulatories')
            ->where('is_active', true)
            ->whereNotNull('health_center_id')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'name', 'health_center_id']);

        $allSpecialtyIds = DB::table('medical_specialties')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $branchSpecialtyPatterns = [
            array_values(array_filter([$cardioId, $medInternaId, $neuroId])),
            array_values(array_filter([$pediatriaId, $ginecoId, $cardioId])),
            array_values(array_filter([$traumaId, $medInternaId, $pediatriaId])),
            array_values(array_filter([$cardioId, $medInternaId, $ginecoId])),
        ];

        foreach ($activeBranches as $index => $branch) {
            $targetSpecs = $branchSpecialtyPatterns[$index % count($branchSpecialtyPatterns)];
            if ($targetSpecs === []) {
                $targetSpecs = array_slice($allSpecialtyIds, 0, 3);
            }

            foreach ($targetSpecs as $specId) {
                DB::table('ambulatory_medical_specialty')->insertOrIgnore([
                    'ambulatory_id' => $branch->id,
                    'medical_specialty_id' => $specId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Attach doctors who hold at least one specialty of this branch.
            $matchingDoctors = DB::table('doctor_medical_specialty')
                ->whereIn('medical_specialty_id', $targetSpecs)
                ->pluck('doctor_id')
                ->unique()
                ->all();

            foreach ($matchingDoctors as $docId) {
                DB::table('ambulatory_doctor')->insertOrIgnore([
                    'ambulatory_id' => $branch->id,
                    'doctor_id' => $docId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 4. Seed upcoming public schedules & slots (next 14 days) for active doctors without upcoming slots.
        $consultingRooms = DB::table('consulting_rooms')
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'name']);

        $holidayDates = DB::table('non_working_days')
            ->whereNull('doctor_id')
            ->whereNull('medical_specialty_id')
            ->pluck('date')
            ->map(fn ($d): string => Carbon::parse((string) $d)->toDateString())
            ->all();

        $startDate = now()->addDay()->startOfDay();
        $endDate = now()->addDays(18)->startOfDay();

        foreach ($doctorIds as $docIdx => $doctorId) {
            $hasFutureSlots = DB::table('appointment_slots')
                ->where('doctor_id', $doctorId)
                ->where('slot_date', '>=', now()->toDateString())
                ->where('slot_type', SlotType::Attention->value)
                ->where('visibility', SlotVisibility::Public->value)
                ->exists();

            if ($hasFutureSlots) {
                continue;
            }

            $docSpecIds = DB::table('doctor_medical_specialty')
                ->where('doctor_id', $doctorId)
                ->pluck('medical_specialty_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            if ($docSpecIds === []) {
                continue;
            }

            $room = $consultingRooms->isNotEmpty()
                ? $consultingRooms[$docIdx % $consultingRooms->count()]
                : null;

            foreach ($docSpecIds as $specIdx => $specId) {
                $scheduleId = DB::table('appointment_schedules')->insertGetId([
                    'name' => 'Agenda Médica #'.$doctorId.'-'.$specId,
                    'medical_specialty_id' => $specId,
                    'doctor_id' => $doctorId,
                    'consulting_room_id' => $room?->id,
                    'consulting_room' => $room?->name ?? 'Consultorio 101',
                    'period_type' => SchedulePeriod::Biweekly->value,
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                    'shift_preset' => ScheduleShiftPreset::FullDay->value,
                    'start_time' => '08:00',
                    'end_time' => '16:00',
                    'break_start_time' => '12:00',
                    'break_end_time' => '13:00',
                    'patients_per_hour' => 2,
                    'visibility' => SlotVisibility::Public->value,
                    'work_days' => json_encode([1, 2, 3, 4, 5]),
                    'is_active' => true,
                    'notes' => 'Planificación generada automáticamente para agendamiento de citas.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $timeBlocks = $specIdx === 0
                    ? [
                        ['08:00', '08:30'],
                        ['08:30', '09:00'],
                        ['09:00', '09:30'],
                        ['09:30', '10:00'],
                        ['10:00', '10:30'],
                        ['10:30', '11:00'],
                        ['11:00', '11:30'],
                    ]
                    : [
                        ['13:30', '14:00'],
                        ['14:00', '14:30'],
                        ['14:30', '15:00'],
                        ['15:00', '15:30'],
                        ['15:30', '16:00'],
                    ];

                $slotRows = [];
                $cursor = $startDate->copy();

                while ($cursor->lte($endDate)) {
                    $isoDay = (int) $cursor->dayOfWeekIso;
                    $dateStr = $cursor->toDateString();

                    if ($isoDay >= 1 && $isoDay <= 5 && ! in_array($dateStr, $holidayDates, true)) {
                        foreach ($timeBlocks as [$st, $et]) {
                            $slotRows[] = [
                                'appointment_schedule_id' => $scheduleId,
                                'medical_specialty_id' => $specId,
                                'doctor_id' => $doctorId,
                                'consulting_room_id' => $room?->id,
                                'consulting_room' => $room?->name ?? 'Consultorio 101',
                                'slot_date' => $dateStr,
                                'start_time' => $st,
                                'end_time' => $et,
                                'slot_type' => SlotType::Attention->value,
                                'visibility' => SlotVisibility::Public->value,
                                'capacity' => 1,
                                'status' => SlotStatus::Available->value,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }

                    $cursor = $cursor->addDay();
                }

                if ($slotRows !== []) {
                    DB::table('appointment_slots')->insert($slotRows);
                }
            }
        }
    }

    public function down(): void
    {
        // Non-destructive data seed migration
    }
};
