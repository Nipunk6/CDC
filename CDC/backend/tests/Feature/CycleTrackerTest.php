<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Jnf;
use App\Models\JobPosting;
use App\Models\PlacementCycle;
use App\Models\PostingRound;
use App\Models\User;
use Database\Factories\StudentProfileFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Placement Tracker tab (owner request 2026-12-11): every company's job profile in the placement with the recruitment
 * stage it has reached, derived from the job profile, its stages and offers.
 */
class CycleTrackerTest extends TestCase
{
    use RefreshDatabase;

    private PlacementCycle $cycle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cycle = PlacementCycle::create(['name' => 'FT 2026-27', 'type' => 'fulltime', 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addYear()->toDateString(), 'status' => 'open', 'allowed_programmes' => [['programme' => StudentProfileFactory::BTECH, 'batches' => [2027]]]]);
    }

    /** @param  list<string>  $roundStatuses */
    private function posting(string $company, string $title, array $attributes, array $roundStatuses = ['pending', 'pending'], ?PlacementCycle $cycle = null): JobPosting
    {
        $c = Company::create(['name' => $company, 'hr_name' => 'HR', 'hr_email' => strtolower(str_replace(' ', '', $company)).'@example.test']);
        $jnf = Jnf::create(['company_id' => $c->id, 'job_title' => $title, 'job_description' => 'x', 'status' => 'accepted', 'form_data' => ['jobTitle' => $title]]);
        $posting = JobPosting::create($attributes + [
            'postable_type' => Jnf::class, 'postable_id' => $jnf->id, 'placement_cycle_id' => ($cycle ?? $this->cycle)->id,
            'application_deadline' => now()->addDays(3), 'status' => 'open', 'floated_at' => now(),
        ]);
        foreach ($roundStatuses as $i => $status) {
            PostingRound::create(['job_posting_id' => $posting->id, 'name' => 'Stage '.($i + 1), 'round_type' => 'interview', 'sort_order' => $i + 1, 'status' => $status, 'is_final' => $i === count($roundStatuses) - 1]);
        }

        return $posting;
    }

    public function test_tracker_shows_each_job_profile_at_its_stage(): void
    {
        $this->posting('Acme', 'SDE', []);
        $this->posting('Bolt', 'Analyst', ['scheduled_open_at' => now()->addDay()]);
        $this->posting('Core', 'Engineer', ['status' => 'in_process', 'application_deadline' => now()->subDay()]);
        $this->posting('Delta', 'Consultant', ['status' => 'in_process', 'application_deadline' => now()->subDay()], ['completed', 'ongoing', 'pending']);
        $this->posting('Echo', 'Designer', ['status' => 'completed', 'application_deadline' => now()->subDays(5)], ['completed', 'completed']);
        $this->posting('Fox', 'Manager', ['status' => 'cancelled']);
        $other = PlacementCycle::create(['name' => 'Intern', 'type' => 'internship', 'starts_on' => now()->toDateString(), 'ends_on' => now()->addYear()->toDateString(), 'status' => 'open', 'allowed_programmes' => []]);
        $this->posting('Other Co', 'Intern', [], ['pending'], $other);

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $response = $this->getJson("/api/admin/placement-cycles/{$this->cycle->id}/tracker")->assertOk();

        $stages = collect($response->json('rows'))->mapWithKeys(fn ($r) => [$r['company']['name'] => $r['stage']])->all();
        $this->assertSame([
            'Acme' => 'applications_open',
            'Bolt' => 'scheduled',
            'Core' => 'applications_closed',
            'Delta' => 'in_selection',
            'Echo' => 'completed',
            'Fox' => 'cancelled',
        ], $stages); // other placements' companies are left out; rows sorted by company

        $delta = collect($response->json('rows'))->firstWhere('company.name', 'Delta');
        $this->assertSame(['name' => 'Stage 2', 'position' => 2, 'total' => 3], $delta['current_round']);
        $this->assertSame('Stage 2 (stage 2 of 3)', $delta['stage_label']);

        $response->assertJsonPath('summary.companies', 6)
            ->assertJsonPath('summary.job_profiles', 6)
            ->assertJsonPath('summary.by_stage.applications_open', 1)
            ->assertJsonPath('summary.by_stage.in_selection', 1);
    }

    public function test_tracker_export_is_an_audited_excel_download(): void
    {
        $this->posting('Acme', 'SDE', []);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $response = $this->get("/api/admin/placement-cycles/{$this->cycle->id}/tracker/export");

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));
        $this->assertSame(['report' => 'tracker'], AuditLog::where('action', 'report.download')->sole()->after);
    }

    public function test_tracker_is_admin_only(): void
    {
        $student = \App\Models\StudentProfile::factory()->create();
        Sanctum::actingAs($student->user);

        $this->getJson("/api/admin/placement-cycles/{$this->cycle->id}/tracker")->assertForbidden();
    }
}
