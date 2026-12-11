<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Update the visible name of the health network directory module.
     */
    public function up(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        DB::table('modules')
            ->where('name', 'doctor-directory')
            ->update([
                'display_name' => 'Dashboard Directorio Red de Salud',
                'description' => 'Explora centros de salud, sucursales y médicos de la red, con acceso a la creación de citas.',
                'updated_at' => now(),
            ]);

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')
                ->where('slug', 'doctor-directory.read')
                ->update([
                    'description' => 'View the health network directory and appointment availability',
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * Restore the previous visible module name.
     */
    public function down(): void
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
};
