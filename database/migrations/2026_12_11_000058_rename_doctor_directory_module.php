<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        DB::table('modules')
            ->where('name', 'doctor-directory')
            ->update([
                'display_name' => 'Dashboard Equipo Médico',
                'description' => 'Directorio paginado de médicos por centro de salud, sucursal y especialidad, con días de atención y acceso a citas.',
                'updated_at' => now(),
            ]);

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')
                ->where('slug', 'doctor-directory.read')
                ->update([
                    'description' => 'View the Dashboard Equipo Médico directory and appointment availability',
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        DB::table('modules')
            ->where('name', 'doctor-directory')
            ->update([
                'display_name' => 'Directorio Médico',
                'description' => 'Directorio consultable de especialistas médicos, disponibilidad y perfiles profesionales.',
                'updated_at' => now(),
            ]);

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')
                ->where('slug', 'doctor-directory.read')
                ->update([
                    'description' => 'View the Directorio Médico directory and profiles',
                    'updated_at' => now(),
                ]);
        }
    }
};
