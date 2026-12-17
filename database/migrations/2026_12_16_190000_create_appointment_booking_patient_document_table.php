<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('appointment_booking_patient_document')) {
            Schema::create('appointment_booking_patient_document', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('appointment_booking_id')
                    ->constrained('appointment_bookings')
                    ->cascadeOnDelete();
                $table->foreignId('patient_document_id')
                    ->constrained('patient_documents')
                    ->cascadeOnDelete();
                $table->timestamps();

                $table->unique(
                    ['appointment_booking_id', 'patient_document_id'],
                    'booking_patient_document_unique',
                );
                $table->index('patient_document_id', 'booking_patient_document_doc_idx');
            });
        }

        if (Schema::hasTable('patient_documents')) {
            $now = now();
            $rows = DB::table('patient_documents')
                ->whereNotNull('appointment_booking_id')
                ->get(['id', 'appointment_booking_id', 'created_at', 'updated_at']);

            foreach ($rows as $row) {
                DB::table('appointment_booking_patient_document')->insertOrIgnore([
                    'appointment_booking_id' => $row->appointment_booking_id,
                    'patient_document_id' => $row->id,
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at ?? $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_booking_patient_document');
    }
};
