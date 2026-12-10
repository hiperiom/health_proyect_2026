<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('icd11_codes')) {
            Schema::create('icd11_codes', function (Blueprint $table) {
                $table->id();
                $table->string('code', 32)->unique();
                $table->string('title', 255)->index();
                $table->string('chapter_code', 10)->index();
                $table->string('chapter_title', 191);
                $table->string('parent_code', 32)->nullable()->index();
                $table->string('linearization_uri', 255)->nullable();
                $table->string('foundation_uri', 255)->nullable();
                $table->text('definition')->nullable();
                $table->json('inclusions')->nullable();
                $table->json('exclusions')->nullable();
                $table->boolean('is_leaf')->default(true);
                $table->boolean('is_frequent')->default(false)->index();
                $table->string('source', 30)->default('seed');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('icd11_codes');
    }
};
