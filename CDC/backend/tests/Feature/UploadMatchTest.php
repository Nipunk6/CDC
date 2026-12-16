<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationRoundResult;
use App\Models\Company;
use App\Models\CycleEnrollment;
use App\Models\Jnf;
use App\Models\JobPosting;
use App\Models\PlacementCycle;
use App\Models\PostingRound;
use App\Models\ShortlistProposal;
use App\Models\StudentProfile;
use App\Models\User;
use Database\Factories\StudentProfileFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Upgrade 4.11: the matching check on uploaded roll lists (admin stage results and attendance, company decision
 * sheets and roll lists). Before anything is saved it lists students added since the previous stage, unknown or
 * invalid numbers, duplicates and Name / Branch columns that do not match the record.
 */
class UploadMatchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $companyUser;

    private JobPosting $posting;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');

        $this->admin = User::factory()->create(['role' => 'admin']);
        $company = Company::create(['name' => 'Acme', 'hr_name' => 'HR', 'hr_email' => 'hr@acme.test']);
        $this->companyUser = User::factory()->create(['role' => 'company', 'company_id' => $company->id, 'email' => 'hr@acme.test']);
        $cycle = PlacementCycle::create([
            'name' => 'FT', 'type' => 'fulltime', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'status' => 'open',
            'allowed_programmes' => [['programme' => StudentProfileFactory::BTECH, 'batches' => [2027]]],
        ]);
        $jnf = Jnf::create([
            'company_id' => $company->id, 'job_title' => 'SDE', 'job_description' => 'x', 'status' => 'accepted', 'vacancies' => 3,
            'form_data' => [
                'jobTitle' => 'SDE',
                'eligibility' => [['programme' => StudentProfileFactory::BTECH, 'branches' => [['branch' => 'Computer Science & Engineering', 'selected' => true, 'cgpa' => '6.0', 'backlogsAllowed' => true]]]],
                'selectionRounds' => [['type' => 'aptitude_test', 'enabled' => true], ['type' => 'hr_interview', 'enabled' => true]],
            ],
        ]);
        $this->as($this->admin)->postJson('/api/admin/postings', [
            'form_type' => 'jnf', 'form_id' => $jnf->id, 'placement_cycle_id' => $cycle->id,
            'application_deadline' => now()->addDay()->toIso8601String(),
        ])->assertCreated();
        $this->posting = JobPosting::sole();

        foreach (['22JE0001' => 'Aman Gupta', '22JE0002' => 'Bela Roy', '22JE0003' => 'Chirag Das', '22JE0004' => 'Divya Iyer'] as $roll => $name) {
            $s = StudentProfile::factory()->create(['roll_no' => $roll, 'full_name' => $name]);
            CycleEnrollment::create(['placement_cycle_id' => $cycle->id, 'student_profile_id' => $s->id, 'status' => 'active']);
            $resume = $s->resumes()->create(['slot' => 1, 'label' => 'CV', 'file_path' => 'resumes/x.pdf', 'file_size' => 1, 'status' => 'approved']);
            Application::create(['job_posting_id' => $this->posting->id, 'student_profile_id' => $s->id, 'resume_id' => $resume->id, 'status' => 'applied', 'applied_at' => now()]);
        }
        StudentProfile::factory()->create(['roll_no' => '22JE0099']); // a student, but not an applicant
        $this->patchJson("/api/admin/postings/{$this->posting->id}/close")->assertOk();

        // Stage 1 published: 22JE0001, 22JE0002 and 22JE0003 go on to stage 2; 22JE0004 does not.
        foreach (Application::with('studentProfile')->get() as $application) {
            ApplicationRoundResult::create([
                'application_id' => $application->id, 'posting_round_id' => $this->round(0)->id,
                'result' => $application->studentProfile->roll_no === '22JE0004' ? 'rejected' : 'selected', 'published_at' => now(),
            ]);
        }
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);

        return $this;
    }

    private function round(int $index): PostingRound
    {
        return $this->posting->rounds()->orderBy('sort_order')->get()[$index];
    }

    private function sheet(array $lines): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('list.csv', implode("\n", $lines));
    }

    /** The same sheet for every case: one clean row and one of each problem. */
    private const LINES = [
        'Roll No,Result,Student Name,Branch', // the admin results sheet: roll number, then result
        '22JE0001,selected,Aman Gupta,Computer Science & Engineering', // matches
        '22je0002,selected,Bela  roy,computer science and engineering', // matches: case, spaces and "&" do not matter
        '22JE0003,selected,Chirag Dass,Computer Science & Engineering', // name mismatch
        '22JE0004,selected,Divya Iyer,Computer Science & Engineering', // not in the previous stage
        '22JE0099,selected,Someone,Computer Science & Engineering', // not an applicant
        '22JE0001,selected,Aman Gupta,Computer Science & Engineering', // duplicate
    ];

    private function assertReport(array $match, bool $forCompany = false): void
    {
        $this->assertFalse($match['clean']);
        $this->assertSame(5, $match['rows']);
        $this->assertSame(3, $match['matched']);
        $this->assertSame([['roll_no' => '22JE0004', 'row' => 5, 'name' => $forCompany ? null : 'Divya Iyer']], $match['added_since_previous']);
        $this->assertSame(['22JE0099'], array_column($match['unknown'], 'roll_no'));
        $this->assertSame(6, $match['unknown'][0]['row']);
        $this->assertSame([['roll_no' => '22JE0001', 'row' => 7, 'first_row' => 2]], $match['duplicates']);
        $this->assertSame([['roll_no' => '22JE0003', 'row' => 4, 'field' => 'name', 'in_file' => 'Chirag Dass', 'on_record' => 'Chirag Das']], $match['mismatches']);
    }

    public function test_admin_results_upload_previews_the_matching_report_and_saves_nothing(): void
    {
        $url = "/api/admin/postings/{$this->posting->id}/rounds/{$this->round(1)->id}/results";
        $response = $this->as($this->admin)->post($url, ['file' => $this->sheet(self::LINES), 'dry_run' => '1'], ['Accept' => 'application/json'])->assertOk();
        $response->assertJsonPath('dry_run', true);
        $this->assertReport($response->json('match'));
        $this->assertSame(0, ApplicationRoundResult::where('posting_round_id', $this->round(1)->id)->count(), 'a preview saves nothing');
        $this->assertSame(0, \App\Models\FileUpload::count(), 'a check keeps no copy of the file');

        // The real upload carries the same report and saves.
        $saved = $this->post($url, ['file' => $this->sheet(self::LINES)], ['Accept' => 'application/json'])->assertOk();
        $this->assertReport($saved->json('match'));
        $this->assertGreaterThan(0, ApplicationRoundResult::where('posting_round_id', $this->round(1)->id)->count());
        $this->assertSame(1, \App\Models\FileUpload::count(), 'the real upload keeps its original');
    }

    public function test_a_clean_pasted_list_reports_clean(): void
    {
        $response = $this->as($this->admin)->postJson("/api/admin/postings/{$this->posting->id}/rounds/{$this->round(1)->id}/results", [
            'roll_nos' => ['22JE0001', '22JE0002'], 'result' => 'selected', 'dry_run' => true,
        ])->assertOk();
        $this->assertTrue($response->json('match.clean'));
        $this->assertSame(2, $response->json('match.matched'));
        $this->assertSame(0, ApplicationRoundResult::where('posting_round_id', $this->round(1)->id)->count());
    }

    public function test_first_stage_compares_with_every_applicant(): void
    {
        $response = $this->as($this->admin)->postJson("/api/admin/postings/{$this->posting->id}/rounds/{$this->round(0)->id}/results", [
            'roll_nos' => ['22JE0004'], 'result' => 'selected', 'dry_run' => true,
        ])->assertOk();
        $this->assertTrue($response->json('match.clean'), 'every applicant is in the first stage');
    }

    public function test_company_decision_sheet_preview_carries_the_report_without_other_students_records(): void
    {
        $lines = self::LINES;
        $lines[0] = 'Roll No,Decision,Student Name,Branch';
        $lines = array_map(fn ($l) => str_replace(',selected', ',Shortlisted', $l), $lines);
        $response = $this->as($this->companyUser)->post("/api/company/postings/{$this->posting->id}/rounds/{$this->round(1)->id}/decision-sheet",
            ['file' => $this->sheet($lines), 'dry_run' => '1'], ['Accept' => 'application/json'])->assertOk();
        $this->assertReport($response->json('match'), forCompany: true);
        $this->assertSame('Not an applicant of this job profile.', $response->json('match.unknown.0.reason'));
        $this->assertSame(0, ShortlistProposal::count());
    }

    public function test_company_roll_list_upload_carries_the_report(): void
    {
        $response = $this->as($this->companyUser)->post("/api/company/postings/{$this->posting->id}/rounds/{$this->round(1)->id}/proposals/upload",
            ['file' => $this->sheet(['Roll No', '22JE0001', '22JE0004', '22JE0099']), 'kind' => 'shortlist', 'dry_run' => '1'], ['Accept' => 'application/json'])->assertOk();
        $match = $response->json('match');
        $this->assertSame(['22JE0004'], array_column($match['added_since_previous'], 'roll_no'));
        $this->assertSame(['22JE0099'], array_column($match['unknown'], 'roll_no'));
        $this->assertSame(1, $match['matched']);
    }

    public function test_admin_attendance_upload_carries_the_report(): void
    {
        $response = $this->as($this->admin)->post("/api/admin/postings/{$this->posting->id}/rounds/{$this->round(1)->id}/attendance/upload",
            ['file' => $this->sheet(['Roll No,Attendance', '22JE0001,Present', '22JE0004,Present']), 'dry_run' => '1'], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(['22JE0004'], array_column($response->json('match.added_since_previous'), 'roll_no'));
    }
}
