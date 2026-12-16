<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrade 2.7: the Upload Log. One row per uploaded file: who uploaded it, when, what type it was and what it was for,
 * with the private copy of the original (`original_path`) and where the working copy went (`stored_*`, null for
 * spreadsheet imports, which are only read).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->string('purpose', 200)->nullable();
            $table->string('original_name', 200);
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size');
            $table->string('original_disk', 20);
            $table->string('original_path');
            $table->string('stored_disk', 20)->nullable();
            $table->string('stored_path')->nullable();
            $table->nullableMorphs('uploadable');
            $table->timestamps();

            $table->index(['type', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_uploads');
    }
};
