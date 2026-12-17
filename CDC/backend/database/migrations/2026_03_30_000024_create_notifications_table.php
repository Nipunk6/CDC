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
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('message');
            $table->enum('type', ['info', 'success', 'warning', 'error'])->default('info');
            // What it is about (new_job, announcement, deadline, status, result, offer, …), which job profile
            // (foreign key added with job_postings), where it leads and the details shown when expanded.
            $table->string('category', 30)->nullable();
            $table->unsignedBigInteger('job_posting_id')->nullable();
            $table->string('link')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at']);
            $table->index('created_at');
            $table->index(['user_id', 'job_posting_id', 'category']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
