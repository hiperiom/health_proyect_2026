<?php

use App\Enums\FacilitySpaceType;
use App\Enums\SpaceOperationalStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $isPgsql = DB::getDriverName() === 'pgsql';

        // 1. Add uuid to health_centers
        if (Schema::hasTable('health_centers') && ! Schema::hasColumn('health_centers', 'uuid')) {
            Schema::table('health_centers', function (Blueprint $table): void {
                $table->uuid('uuid')->nullable()->unique()->after('id');
            });
        }

        if (Schema::hasTable('health_centers') && Schema::hasColumn('health_centers', 'uuid')) {
            DB::table('health_centers')->whereNull('uuid')->orderBy('id')->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('health_centers')
                        ->where('id', $row->id)
                        ->update(['uuid' => (string) Str::uuid()]);
                }
            });

            if ($isPgsql) {
                DB::statement('ALTER TABLE health_centers ALTER COLUMN uuid SET NOT NULL');
            }
        }

        // 2. Add uuid and code to ambulatories (Sucursales)
        if (Schema::hasTable('ambulatories')) {
            Schema::table('ambulatories', function (Blueprint $table): void {
                if (! Schema::hasColumn('ambulatories', 'uuid')) {
                    $table->uuid('uuid')->nullable()->unique()->after('id');
                }

                if (! Schema::hasColumn('ambulatories', 'code')) {
                    $table->string('code', 30)->nullable()->after('name');
                }
            });

            if (Schema::hasColumn('ambulatories', 'uuid')) {
                DB::table('ambulatories')->whereNull('uuid')->orderBy('id')->chunkById(100, function ($rows): void {
                    foreach ($rows as $row) {
                        DB::table('ambulatories')
                            ->where('id', $row->id)
                            ->update(['uuid' => (string) Str::uuid()]);
                    }
                });

                if ($isPgsql) {
                    DB::statement('ALTER TABLE ambulatories ALTER COLUMN uuid SET NOT NULL');
                }
            }
        }

        // 3. Create branch_floors table
        if (! Schema::hasTable('branch_floors')) {
            Schema::create('branch_floors', function (Blueprint $table): void {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('ambulatory_id')
                    ->constrained('ambulatories')
                    ->cascadeOnDelete();
                $table->string('code', 20);
                $table->string('name', 120);
                $table->smallInteger('floor_order')->default(0);
                $table->boolean('is_ground_floor')->default(false);
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['ambulatory_id', 'is_active', 'floor_order'], 'branch_floors_branch_active_order_idx');
            });

            if ($isPgsql) {
                DB::statement('CREATE UNIQUE INDEX branch_floors_ambulatory_code_unique ON branch_floors (ambulatory_id, code) WHERE deleted_at IS NULL');
                DB::statement('CREATE UNIQUE INDEX branch_floors_ambulatory_order_unique ON branch_floors (ambulatory_id, floor_order) WHERE deleted_at IS NULL');
            }
        }

        // 4. Create facility_spaces table
        if (! Schema::hasTable('facility_spaces')) {
            Schema::create('facility_spaces', function (Blueprint $table): void {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('branch_floor_id')
                    ->constrained('branch_floors')
                    ->cascadeOnDelete();
                $table->string('space_type', 30)->index();
                $table->string('code', 30);
                $table->string('name', 120);
                $table->string('wing', 80)->nullable();
                $table->string('operational_status', 30)->default(SpaceOperationalStatus::Available->value)->index();
                $table->unsignedSmallInteger('capacity')->default(1);
                $table->boolean('is_bookable')->default(false)->index();
                $table->jsonb('attributes')->nullable();
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->foreignId('legacy_hospital_room_id')
                    ->nullable()
                    ->constrained('hospital_rooms')
                    ->nullOnDelete();
                $table->foreignId('legacy_consulting_room_id')
                    ->nullable()
                    ->constrained('consulting_rooms')
                    ->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['branch_floor_id', 'space_type', 'is_active'], 'facility_spaces_floor_type_active_idx');
                $table->index(['is_bookable', 'is_active'], 'facility_spaces_bookable_active_idx');
            });

            if ($isPgsql) {
                DB::statement('CREATE UNIQUE INDEX facility_spaces_floor_code_unique ON facility_spaces (branch_floor_id, code) WHERE deleted_at IS NULL');
            }
        }

        // 5. Add bridge foreign keys to legacy room and operational tables
        if (Schema::hasTable('consulting_rooms') && ! Schema::hasColumn('consulting_rooms', 'branch_floor_id')) {
            Schema::table('consulting_rooms', function (Blueprint $table): void {
                $table->foreignId('branch_floor_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('branch_floors')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('hospital_rooms') && ! Schema::hasColumn('hospital_rooms', 'branch_floor_id')) {
            Schema::table('hospital_rooms', function (Blueprint $table): void {
                $table->foreignId('branch_floor_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('branch_floors')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('appointment_schedules') && ! Schema::hasColumn('appointment_schedules', 'facility_space_id')) {
            Schema::table('appointment_schedules', function (Blueprint $table): void {
                $table->foreignId('facility_space_id')
                    ->nullable()
                    ->after('consulting_room_id')
                    ->constrained('facility_spaces')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('appointment_slots') && ! Schema::hasColumn('appointment_slots', 'facility_space_id')) {
            Schema::table('appointment_slots', function (Blueprint $table): void {
                $table->foreignId('facility_space_id')
                    ->nullable()
                    ->after('consulting_room_id')
                    ->constrained('facility_spaces')
                    ->nullOnDelete();

                $table->index(['slot_date', 'facility_space_id'], 'slots_date_facility_space_idx');
            });
        }

        if (Schema::hasTable('staff_shifts') && ! Schema::hasColumn('staff_shifts', 'facility_space_id')) {
            Schema::table('staff_shifts', function (Blueprint $table): void {
                $table->foreignId('facility_space_id')
                    ->nullable()
                    ->after('service_area')
                    ->constrained('facility_spaces')
                    ->nullOnDelete();
            });
        }

        // 6. Backfill data inside a single transaction
        DB::transaction(function (): void {
            $now = now();

            // 6a. Ensure every existing branch has Planta Baja (PB / order 0)
            $branches = DB::table('ambulatories')->orderBy('id')->get(['id', 'health_center_id', 'is_active', 'deleted_at']);

            foreach ($branches as $branch) {
                $hasGroundFloor = DB::table('branch_floors')
                    ->where('ambulatory_id', $branch->id)
                    ->where('is_ground_floor', true)
                    ->whereNull('deleted_at')
                    ->exists();

                $hasOrderZero = DB::table('branch_floors')
                    ->where('ambulatory_id', $branch->id)
                    ->where('floor_order', 0)
                    ->whereNull('deleted_at')
                    ->exists();

                if (! $hasGroundFloor && ! $hasOrderZero) {
                    DB::table('branch_floors')->insert([
                        'uuid' => (string) Str::uuid(),
                        'ambulatory_id' => $branch->id,
                        'code' => 'PB',
                        'name' => 'Planta Baja',
                        'floor_order' => 0,
                        'is_ground_floor' => true,
                        'description' => 'Nivel principal generado automáticamente.',
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            // 6b. Resolve primary branch for migrating legacy hospital_rooms & consulting_rooms
            $primaryBranch = DB::table('ambulatories')
                ->whereNull('deleted_at')
                ->whereNotNull('health_center_id')
                ->orderByDesc('is_active')
                ->orderBy('id')
                ->first(['id'])
                ?? DB::table('ambulatories')
                    ->whereNull('deleted_at')
                    ->orderByDesc('is_active')
                    ->orderBy('id')
                    ->first(['id']);

            if ($primaryBranch !== null) {
                $primaryBranchId = (int) $primaryBranch->id;

                $resolveFloorId = function (?string $rawFloor) use ($primaryBranchId, $now): int {
                    $label = trim((string) $rawFloor);
                    [$code, $name, $order, $isGround] = $this->parseFloorDescriptor($label);

                    $existing = DB::table('branch_floors')
                        ->where('ambulatory_id', $primaryBranchId)
                        ->whereNull('deleted_at')
                        ->where(function ($query) use ($code, $order): void {
                            $query->where('code', $code)
                                ->orWhere('floor_order', $order);
                        })
                        ->first(['id']);

                    if ($existing !== null) {
                        return (int) $existing->id;
                    }

                    return (int) DB::table('branch_floors')->insertGetId([
                        'uuid' => (string) Str::uuid(),
                        'ambulatory_id' => $primaryBranchId,
                        'code' => $code,
                        'name' => $name,
                        'floor_order' => $order,
                        'is_ground_floor' => $isGround,
                        'description' => null,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                };

                // Migrate hospital_rooms -> facility_spaces (room)
                if (Schema::hasTable('hospital_rooms')) {
                    $hospitalRooms = DB::table('hospital_rooms')->whereNull('deleted_at')->orderBy('id')->get();
                    foreach ($hospitalRooms as $room) {
                        $floorId = $resolveFloorId($room->floor ?? null);

                        DB::table('hospital_rooms')
                            ->where('id', $room->id)
                            ->whereNull('branch_floor_id')
                            ->update(['branch_floor_id' => $floorId]);

                        $alreadyMigrated = DB::table('facility_spaces')
                            ->where('legacy_hospital_room_id', $room->id)
                            ->exists();

                        if (! $alreadyMigrated) {
                            $codeExists = DB::table('facility_spaces')
                                ->where('branch_floor_id', $floorId)
                                ->where('code', strtoupper((string) $room->code))
                                ->whereNull('deleted_at')
                                ->exists();

                            $code = $codeExists
                                ? substr(strtoupper((string) $room->code).'-H'.$room->id, 0, 30)
                                : strtoupper((string) $room->code);

                            $attributes = json_encode([
                                'room_type' => $room->room_type ?? 'individual',
                                'bed_capacity' => (int) ($room->bed_capacity ?? 1),
                                'gender_policy' => $room->gender_policy ?? 'any',
                                'isolation_type' => $room->isolation_type ?? 'none',
                                'has_oxygen' => (bool) ($room->has_oxygen ?? false),
                                'has_suction' => (bool) ($room->has_suction ?? false),
                                'has_monitor' => (bool) ($room->has_monitor ?? false),
                                'has_private_bathroom' => (bool) ($room->has_private_bathroom ?? false),
                                'has_companion_bed' => (bool) ($room->has_companion_bed ?? false),
                                'has_nurse_call' => (bool) ($room->has_nurse_call ?? false),
                                'has_air_conditioning' => (bool) ($room->has_air_conditioning ?? false),
                                'daily_rate' => $room->daily_rate !== null ? (float) $room->daily_rate : null,
                            ]);

                            DB::table('facility_spaces')->insert([
                                'uuid' => (string) Str::uuid(),
                                'branch_floor_id' => $floorId,
                                'space_type' => FacilitySpaceType::Room->value,
                                'code' => $code,
                                'name' => (string) $room->name,
                                'wing' => $room->wing,
                                'operational_status' => $room->occupancy_status ?? SpaceOperationalStatus::Available->value,
                                'capacity' => max(1, (int) ($room->bed_capacity ?? 1)),
                                'is_bookable' => false,
                                'attributes' => $attributes,
                                'notes' => $room->notes,
                                'is_active' => (bool) $room->is_active,
                                'legacy_hospital_room_id' => $room->id,
                                'legacy_consulting_room_id' => null,
                                'created_at' => $room->created_at ?? $now,
                                'updated_at' => $room->updated_at ?? $now,
                            ]);
                        }
                    }
                }

                // Migrate consulting_rooms -> facility_spaces (office, bookable)
                if (Schema::hasTable('consulting_rooms')) {
                    $consultingRooms = DB::table('consulting_rooms')->whereNull('deleted_at')->orderBy('id')->get();
                    foreach ($consultingRooms as $room) {
                        $floorId = $resolveFloorId($room->floor ?? null);

                        DB::table('consulting_rooms')
                            ->where('id', $room->id)
                            ->whereNull('branch_floor_id')
                            ->update(['branch_floor_id' => $floorId]);

                        $alreadyMigrated = DB::table('facility_spaces')
                            ->where('legacy_consulting_room_id', $room->id)
                            ->exists();

                        if (! $alreadyMigrated) {
                            $codeExists = DB::table('facility_spaces')
                                ->where('branch_floor_id', $floorId)
                                ->where('code', strtoupper((string) $room->code))
                                ->whereNull('deleted_at')
                                ->exists();

                            $code = $codeExists
                                ? substr(strtoupper((string) $room->code).'-C'.$room->id, 0, 30)
                                : strtoupper((string) $room->code);

                            $attributes = json_encode([
                                'specialty_focus' => null,
                                'workstation_count' => 1,
                                'has_exam_table' => true,
                                'has_sink' => true,
                                'has_computer' => true,
                                'has_printer' => false,
                                'has_telemedicine_kit' => false,
                            ]);

                            $spaceId = DB::table('facility_spaces')->insertGetId([
                                'uuid' => (string) Str::uuid(),
                                'branch_floor_id' => $floorId,
                                'space_type' => FacilitySpaceType::Office->value,
                                'code' => $code,
                                'name' => (string) $room->name,
                                'wing' => $room->wing,
                                'operational_status' => SpaceOperationalStatus::Available->value,
                                'capacity' => 1,
                                'is_bookable' => true,
                                'attributes' => $attributes,
                                'notes' => $room->description,
                                'is_active' => (bool) $room->is_active,
                                'legacy_hospital_room_id' => null,
                                'legacy_consulting_room_id' => $room->id,
                                'created_at' => $room->created_at ?? $now,
                                'updated_at' => $room->updated_at ?? $now,
                            ]);

                            if (Schema::hasTable('appointment_schedules')) {
                                DB::table('appointment_schedules')
                                    ->where('consulting_room_id', $room->id)
                                    ->whereNull('facility_space_id')
                                    ->update(['facility_space_id' => $spaceId]);
                            }

                            if (Schema::hasTable('appointment_slots')) {
                                DB::table('appointment_slots')
                                    ->where('consulting_room_id', $room->id)
                                    ->whereNull('facility_space_id')
                                    ->update(['facility_space_id' => $spaceId]);
                            }
                        }
                    }
                }
            }

            // 6c. Propagate health-centers module & equivalent permissions to roles that held legacy modules
            $healthCentersModule = DB::table('modules')->where('name', 'health-centers')->first(['id']);
            if ($healthCentersModule !== null) {
                $healthCentersModuleId = (int) $healthCentersModule->id;
                $legacyModuleIds = DB::table('modules')
                    ->whereIn('name', ['ambulatories', 'hospital-rooms', 'consulting-rooms'])
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                if ($legacyModuleIds !== []) {
                    $roleIdsWithLegacy = DB::table('roles_modules')
                        ->whereIn('module_id', $legacyModuleIds)
                        ->distinct()
                        ->pluck('role_id')
                        ->map(static fn ($id): int => (int) $id)
                        ->all();

                    foreach ($roleIdsWithLegacy as $roleId) {
                        if (! DB::table('roles_modules')
                            ->where('role_id', $roleId)
                            ->where('module_id', $healthCentersModuleId)
                            ->exists()) {
                            DB::table('roles_modules')->insert([
                                'role_id' => $roleId,
                                'module_id' => $healthCentersModuleId,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        }
                    }

                    $hcPermissions = DB::table('permissions')
                        ->where('module', 'health-centers')
                        ->pluck('id', 'slug')
                        ->all();

                    foreach (['read', 'create', 'update', 'delete'] as $action) {
                        $hcPermId = $hcPermissions["health-centers.{$action}"] ?? null;
                        if ($hcPermId === null) {
                            continue;
                        }

                        $legacySlugs = [
                            "ambulatories.{$action}",
                            "hospital-rooms.{$action}",
                            "consulting-rooms.{$action}",
                        ];

                        $legacyPermIds = DB::table('permissions')
                            ->whereIn('slug', $legacySlugs)
                            ->pluck('id')
                            ->all();

                        if ($legacyPermIds === []) {
                            continue;
                        }

                        $grantedRoleIds = DB::table('roles_modules_permissions')
                            ->whereIn('permission_id', $legacyPermIds)
                            ->distinct()
                            ->pluck('role_id')
                            ->map(static fn ($id): int => (int) $id)
                            ->all();

                        foreach ($grantedRoleIds as $roleId) {
                            if (! DB::table('roles_modules_permissions')
                                ->where('role_id', $roleId)
                                ->where('module_id', $healthCentersModuleId)
                                ->where('permission_id', $hcPermId)
                                ->exists()) {
                                DB::table('roles_modules_permissions')->insert([
                                    'role_id' => $roleId,
                                    'module_id' => $healthCentersModuleId,
                                    'permission_id' => $hcPermId,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ]);
                            }
                        }
                    }
                }
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('staff_shifts') && Schema::hasColumn('staff_shifts', 'facility_space_id')) {
            Schema::table('staff_shifts', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('facility_space_id');
            });
        }

        if (Schema::hasTable('appointment_slots') && Schema::hasColumn('appointment_slots', 'facility_space_id')) {
            Schema::table('appointment_slots', function (Blueprint $table): void {
                $table->dropIndex('slots_date_facility_space_idx');
                $table->dropConstrainedForeignId('facility_space_id');
            });
        }

        if (Schema::hasTable('appointment_schedules') && Schema::hasColumn('appointment_schedules', 'facility_space_id')) {
            Schema::table('appointment_schedules', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('facility_space_id');
            });
        }

        if (Schema::hasTable('hospital_rooms') && Schema::hasColumn('hospital_rooms', 'branch_floor_id')) {
            Schema::table('hospital_rooms', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('branch_floor_id');
            });
        }

        if (Schema::hasTable('consulting_rooms') && Schema::hasColumn('consulting_rooms', 'branch_floor_id')) {
            Schema::table('consulting_rooms', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('branch_floor_id');
            });
        }

        Schema::dropIfExists('facility_spaces');
        Schema::dropIfExists('branch_floors');

        if (Schema::hasTable('ambulatories')) {
            Schema::table('ambulatories', function (Blueprint $table): void {
                if (Schema::hasColumn('ambulatories', 'code')) {
                    $table->dropColumn('code');
                }
                if (Schema::hasColumn('ambulatories', 'uuid')) {
                    $table->dropUnique(['uuid']);
                    $table->dropColumn('uuid');
                }
            });
        }

        if (Schema::hasTable('health_centers') && Schema::hasColumn('health_centers', 'uuid')) {
            Schema::table('health_centers', function (Blueprint $table): void {
                $table->dropUnique(['uuid']);
                $table->dropColumn('uuid');
            });
        }
    }

    /**
     * @return array{0: string, 1: string, 2: int, 3: bool}
     */
    private function parseFloorDescriptor(string $rawFloor): array
    {
        $normalized = strtolower(trim($rawFloor));

        if ($normalized === '' || $normalized === 'planta baja' || $normalized === 'pb') {
            return ['PB', 'Planta Baja', 0, true];
        }

        if (preg_match('/^s[oó]tano\s*(\d+)$/iu', $normalized, $matches) === 1) {
            $num = (int) $matches[1];

            return ["S{$num}", "Sótano {$num}", -$num, false];
        }

        if (preg_match('/^piso\s*(\d+)$/iu', $normalized, $matches) === 1 || preg_match('/^p(\d+)$/iu', $normalized, $matches) === 1) {
            $num = (int) $matches[1];

            return ["P{$num}", "Piso {$num}", $num, false];
        }

        $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $rawFloor) ?: 'PB', 0, 12));
        $order = abs(crc32($normalized)) % 50 + 10;

        return [$code, $rawFloor, $order, false];
    }
};
