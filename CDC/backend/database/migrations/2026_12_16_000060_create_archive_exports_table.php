<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrade 4.12: archive ZIPs made by super admins (one placement and/or a date range). `downloaded_at` is set only
 * when a download finished; a placement's data can be deleted only after its own archive was downloaded.
 * Also adds Settings > Archive to the admin menu.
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

        // The menu item (config/menus.php has it for new installs; insertOrIgnore keeps both paths safe).
        DB::table('menu_items')->insertOrIgnore([
            'role' => 'admin', 'key' => 'archive', 'section' => 'Settings', 'label' => 'Archive', 'href' => '/admin/archive',
            'icon' => 'archive', 'permission' => 'super', 'exact' => false, 'locked' => true, 'api' => json_encode([]),
            'sort' => (int) DB::table('menu_items')->where('role', 'admin')->where('key', 'users')->value('sort') - 1,
            'enabled' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('menu_items')->where('role', 'admin')->where('key', 'archive')->delete();
        Schema::dropIfExists('archive_exports');
    }
};
