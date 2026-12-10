<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hospital_rooms', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('floor', 40)->index();
            $table->string('wing', 80)->nullable();
            $table->string('room_type', 30)->default('individual')->index();
            $table->unsignedSmallInteger('bed_capacity')->default(1);
            $table->string('gender_policy', 20)->default('any');
            $table->string('occupancy_status', 20)->default('available')->index();
            $table->string('isolation_type', 25)->default('none');
            $table->boolean('has_oxygen')->default(true);
            $table->boolean('has_suction')->default(false);
            $table->boolean('has_monitor')->default(false);
            $table->boolean('has_private_bathroom')->default(true);
            $table->boolean('has_companion_bed')->default(true);
            $table->boolean('has_nurse_call')->default(true);
            $table->boolean('has_air_conditioning')->default(true);
            $table->decimal('daily_rate', 10, 2)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['floor', 'occupancy_status'], 'hospital_rooms_floor_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hospital_rooms');
    }
};
