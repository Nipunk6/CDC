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
        Schema::create('job_postings', function (Blueprint $table) {
            $table->id();
            $table->morphs('postable');
            $table->foreignId('placement_cycle_id')->constrained()->cascadeOnDelete();
            $table->dateTime('application_deadline');
            $table->date('visit_date')->nullable()->index();
            // While set (and in the future) the job profile is hidden from students; the scheduler opens it.
            $table->timestamp('scheduled_open_at')->nullable();
            $table->enum('status', ['open', 'in_process', 'completed', 'cancelled'])->default('open')->index();
            $table->boolean('share_contact_details')->default(false);
            // Offer category chosen at float time: JNF fulltime | intern_fulltime, INF intern | intern_performance_ppo.
            $table->string('offer_type', 32)->nullable();
            $table->foreignId('floated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('floated_at')->nullable()->index();
            $table->json('eligibility_snapshot')->nullable();
            // The admin's notice/email choice when it opens (a scheduled job profile applies it on opening).
            $table->json('announcement')->nullable();
            // The company's HR contact as it was when the job profile was opened (Company History).
            $table->json('hr_snapshot')->nullable();
            $table->timestamps();

            $table->unique(['postable_type', 'postable_id']);
            $table->index('application_deadline');
            $table->index('scheduled_open_at', 'job_postings_scheduled_open_index');
        });

        // email_logs and notifications are older tables; their job_posting_id columns get the key here.
        foreach (['email_logs', 'notifications'] as $older) {
            Schema::table($older, function (Blueprint $table) {
                $table->foreign('job_posting_id')->references('id')->on('job_postings')->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['email_logs', 'notifications'] as $older) {
            Schema::table($older, fn (Blueprint $table) => $table->dropForeign(['job_posting_id']));
        }
        Schema::dropIfExists('job_postings');
    }
};
