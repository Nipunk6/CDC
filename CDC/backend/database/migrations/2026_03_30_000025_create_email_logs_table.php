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
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('job_posting_id')->nullable(); // foreign key added with job_postings
            $table->string('recipient_email');
            $table->json('cc')->nullable();
            $table->json('bcc')->nullable();
            $table->string('subject');
            $table->string('template')->nullable();
            $table->string('kind', 40)->nullable();
            // The code that sent it ("Class::method", or a name the caller gave); the Mail Log filters on it.
            $table->string('source', 120)->nullable()->index();
            // Links a queued message to its rows so the queue worker can mark them sent or failed.
            $table->string('message_ref', 36)->nullable()->index();
            $table->enum('status', ['queued', 'sent', 'failed'])->default('queued')->index();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            // Set when the daily recipient cap deferred the mail to a later IST day (UTC); null = sent straight away.
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index('sent_at');
            $table->index('created_at');
            $table->index(['job_posting_id', 'created_at'], 'email_logs_posting_created_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('email_logs');
    }
};
