<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_relatives', function (Blueprint $table): void {
            $table->string('management_mode', 30)->default('linked_only')->after('relationship_type');
            $table->string('delegation_status', 20)->default('none')->after('management_mode');
            $table->string('delegation_reason', 40)->nullable()->after('delegation_status');
            $table->string('delegation_notes', 500)->nullable()->after('delegation_reason');
            $table->timestamp('sworn_declaration_accepted_at')->nullable()->after('delegation_notes');
            $table->string('sworn_declaration_ip', 45)->nullable()->after('sworn_declaration_accepted_at');
            $table->string('support_document_path', 255)->nullable()->after('sworn_declaration_ip');
            $table->string('support_document_original_name', 255)->nullable()->after('support_document_path');
            $table->string('support_document_disk', 30)->nullable()->after('support_document_original_name');
            $table->unsignedBigInteger('support_document_size_bytes')->nullable()->after('support_document_disk');
            $table->timestamp('support_document_verified_at')->nullable()->after('support_document_size_bytes');
            $table->foreignId('support_document_verified_by')
                ->nullable()
                ->after('support_document_verified_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('revoked_at')->nullable()->after('support_document_verified_by');

            $table->index(['user_id', 'delegation_status'], 'patient_relatives_user_delegation_idx');
        });
    }

    public function down(): void
    {
        Schema::table('patient_relatives', function (Blueprint $table): void {
            $table->dropIndex('patient_relatives_user_delegation_idx');
            $table->dropConstrainedForeignId('support_document_verified_by');
            $table->dropColumn([
                'management_mode',
                'delegation_status',
                'delegation_reason',
                'delegation_notes',
                'sworn_declaration_accepted_at',
                'sworn_declaration_ip',
                'support_document_path',
                'support_document_original_name',
                'support_document_disk',
                'support_document_size_bytes',
                'support_document_verified_at',
                'revoked_at',
            ]);
        });
    }
};
