<?php

namespace Tests\Feature\Upgrades;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Upgrade 5.13: the Phase 5 indexes exist and cover the intended columns. */
class IndexesTest extends TestCase
{
    use RefreshDatabase;

    private const EXPECTED = [
        'applications' => ['job_posting_id', 'status'],
        'job_postings' => ['visit_date'],
        'audit_logs' => ['action'],
        'email_logs' => ['status'],
        'notice_audiences' => ['audience_type'],
        'survey_audiences' => ['audience_type'],
        'companies' => ['name'],
    ];

    private function has(string $table, array $columns): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn ($index) => $index['columns'] === $columns);
    }

    public function test_the_indexes_exist(): void
    {
        foreach (self::EXPECTED as $table => $columns) {
            $this->assertTrue($this->has($table, $columns), "{$table}(".implode(', ', $columns).') has an index');
        }
        $this->assertTrue($this->has('job_postings', ['floated_at']));
    }

}
