<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrade 4.12: archive ZIPs made by super admins (one placement and/or a date range). `downloaded_at` is set only
 * when a download finished; a placement's data can be deleted only after its own archive was downloaded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('placement_cycle_id')->nullable()->constrained()->nullOnDelete();
            $table->string('cycle_name')->nullable();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->string('path');
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->json('contents')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->string('backup_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_exports');
    }
};
