<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrade 5.13: indexes for columns the main queries filter or sort on that had none (found by running every page
 * against MySQL and reading performance_schema for queries that used no index; see DECISIONS.md U-D28).
 * Columns that already had a usable index (foreign keys, earlier performance migrations) are not repeated.
 */
return new class extends Migration
{
    /** table => [index name => columns] */
    private const INDEXES = [
        'applications' => ['applications_job_posting_id_status_index' => ['job_posting_id', 'status']],
        'job_postings' => [
            'job_postings_visit_date_index' => ['visit_date'],
            'job_postings_floated_at_index' => ['floated_at'],
        ],
        'audit_logs' => ['audit_logs_action_index' => ['action']],
        'email_logs' => ['email_logs_status_index' => ['status']],
        'notice_audiences' => ['notice_audiences_audience_type_index' => ['audience_type']],
        'survey_audiences' => ['survey_audiences_audience_type_index' => ['audience_type']],
        'companies' => ['companies_name_index' => ['name']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach ($indexes as $name => $columns) {
                    $blueprint->index($columns, $name);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach (array_keys($indexes) as $name) {
                    $blueprint->dropIndex($name);
                }
            });
        }
    }
};
