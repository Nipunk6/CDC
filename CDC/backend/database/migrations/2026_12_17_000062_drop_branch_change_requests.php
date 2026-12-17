<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The student branch-change request feature was removed (17-12-2026): drop its table, its admin menu item, the
 * `branch_changes` staff permission granted to roles and users, and the record of its create migration. Fresh installs never had the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('branch_change_requests');
        DB::table('menu_items')->where('role', 'admin')->where('key', 'branch_changes')->delete();
        DB::table('menu_items')->where('role', 'student')->where('key', 'profile')->update(['api' => '[]']);
        DB::table('staff_role_permissions')->where('permission', 'branch_changes')->delete();
        DB::table('user_permission_overrides')->where('permission', 'branch_changes')->delete();
        // Its create migration file was deleted too; forget that it ran.
        DB::table('migrations')->where('migration', '2026_09_27_000006_create_branch_change_requests_table')->delete();
    }

    /** The feature is gone; restore the pre-migration database backup to get the old data back. */
    public function down(): void
    {
    }
};
