<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Users directory fields; `name` is rebuilt from first/middle/last when an admin edits them.
            $table->string('first_name', 100)->nullable();
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('designation', 150)->nullable();
            $table->string('mobile', 25)->nullable();
            $table->string('alias', 100)->nullable();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
            $table->enum('role', ['admin', 'company', 'student', 'mentor'])->default('company')->index();
            $table->boolean('is_super_admin')->default(false);
            // Staff access: role (foreign key added with staff_roles), per-person switch, own-profile step, department limit.
            $table->unsignedBigInteger('staff_role_id')->nullable();
            $table->boolean('staff_role_enabled')->default(true);
            $table->timestamp('profile_completed_at')->nullable();
            $table->json('staff_departments')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('company_id')->nullable(); // foreign key added with companies
            // Invitation tracking. Accepted = activated_at set; Revoked = invite_revoked_at set and not activated; else Sent.
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('last_invited_at')->nullable();
            $table->unsignedInteger('invite_count')->default(0);
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('invite_revoked_at')->nullable();
            $table->index(['role', 'activated_at'], 'users_role_activated_idx');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
