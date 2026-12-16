<?php

namespace Tests\Feature\Upgrades;

use App\Models\Application;
use App\Models\ArchiveExport;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CycleEnrollment;
use App\Models\FileUpload;
use App\Models\JobPosting;
use App\Models\Offer;
use App\Models\PlacementCycle;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\DatabaseBackupService;
use Database\Factories\StudentProfileFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * Upgrade 4.12: archive and export. A ZIP by placement and/or date range, kept privately; nothing is deleted
 * automatically; a placement's data can be deleted only after its own archive was downloaded, with its name typed,
 * and only after a fresh database backup succeeded. Accounts are never deleted (owner's review, 2026-12-16).
 */
class ArchiveTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    private PlacementCycle $old;

    private PlacementCycle $current;

    private Company $company;

    private StudentProfile $student;

    /** @var list<string> */
    public array $backups = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->fakeBackup();

        $this->super = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $this->company = Company::create(['name' => 'Acme', 'hr_name' => 'HR', 'hr_email' => 'hr@acme.test']);
        $base = ['type' => 'fulltime', 'allowed_programmes' => [['programme' => StudentProfileFactory::BTECH, 'batches' => [2027]]]];
        $this->old = PlacementCycle::create(['name' => 'FT 2025-26', 'starts_on' => '2025-07-01', 'ends_on' => '2026-06-30', 'status' => 'closed'] + $base);
        $this->current = PlacementCycle::create(['name' => 'FT 2026-27', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'status' => 'open'] + $base);

        // One student and one company take part in both placements.
        $this->student = StudentProfile::factory()->create(['roll_no' => '22JE0001', 'full_name' => 'Aman Gupta']);
        $resume = $this->student->resumes()->create(['slot' => 1, 'label' => 'CV', 'file_path' => 'resumes/x.pdf', 'file_size' => 1, 'status' => 'approved']);
        foreach ([$this->old, $this->current] as $cycle) {
            CycleEnrollment::create(['placement_cycle_id' => $cycle->id, 'student_profile_id' => $this->student->id, 'status' => 'active']);
            $posting = $this->posting($cycle);
            $application = Application::create(['job_posting_id' => $posting->id, 'student_profile_id' => $this->student->id, 'resume_id' => $resume->id, 'status' => 'applied', 'applied_at' => $cycle->starts_on]);
            Offer::create(['application_id' => $application->id, 'student_profile_id' => $this->student->id, 'company_id' => $this->company->id,
                'job_posting_id' => $posting->id, 'placement_cycle_id' => $cycle->id, 'offer_type' => 'fulltime', 'ctc_annual' => 1200000, 'announced_at' => $cycle->starts_on]);
            Storage::disk('local')->put("upload-originals/{$cycle->id}.xlsx", 'sheet');
            FileUpload::create(['user_id' => $this->super->id, 'type' => 'spreadsheet_import', 'purpose' => 'Stage results', 'original_name' => "results {$cycle->name}.xlsx",
                'original_disk' => 'local', 'original_path' => "upload-originals/{$cycle->id}.xlsx", 'mime' => 'application/vnd.ms-excel', 'size' => 5,
                'uploadable_type' => $posting->getMorphClass(), 'uploadable_id' => $posting->id]);
        }
        Sanctum::actingAs($this->super);
    }

    private function posting(PlacementCycle $cycle): JobPosting
    {
        $jnf = \App\Models\Jnf::create(['company_id' => $this->company->id, 'job_title' => 'SDE', 'job_description' => 'x', 'status' => 'accepted', 'vacancies' => 1,
            'form_data' => ['jobTitle' => 'SDE', 'eligibility' => [], 'selectionRounds' => [['type' => 'hr_interview', 'enabled' => true]]]]);

        return JobPosting::create(['postable_type' => $jnf->getMorphClass(), 'postable_id' => $jnf->id, 'placement_cycle_id' => $cycle->id,
            'status' => 'completed', 'application_deadline' => $cycle->starts_on]);
    }

    private function fakeBackup(?string $failure = null): void
    {
        $test = $this;
        $this->app->instance(DatabaseBackupService::class, new class($test, $failure) extends DatabaseBackupService {
            public function __construct(private ArchiveTest $test, private ?string $failure)
            {
            }

            public function dump(string $label): string
            {
                if ($this->failure) {
                    throw new RuntimeException($this->failure);
                }

                return $this->test->backups[] = "/backups/{$label}.sql";
            }
        });
    }

    private function archive(array $scope): ArchiveExport
    {
        $this->postJson('/api/admin/archives', $scope)->assertCreated();

        return ArchiveExport::latest('id')->firstOrFail();
    }

    private function download(ArchiveExport $archive): string
    {
        return $this->get("/api/admin/archives/{$archive->id}/download")->assertOk()->streamedContent();
    }

    /** @return list<string> */
    private function zipNames(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive();
        $zip->open($path);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        unlink($path);
        sort($names);

        return $names;
    }

    public function test_a_placement_archive_is_a_private_zip_of_sheets_and_its_uploads(): void
    {
        $archive = $this->archive(['placement_cycle_id' => $this->old->id]);

        $this->assertTrue(Storage::disk('local')->exists($archive->path), 'kept on the private disk');
        $this->assertSame([], Storage::disk('public')->allFiles(), 'never in the public folder');
        $this->assertNull($archive->downloaded_at);
        $this->assertTrue(AuditLog::where('action', 'archive.create')->exists());

        $names = $this->zipNames($this->download($archive));
        foreach (['applications.xlsx', 'offers.xlsx', 'stage-results.xlsx', 'spocs.xlsx', 'enrolled-students.xlsx', 'mail-log.xlsx', 'uploads.xlsx', 'report-job_offers.xlsx'] as $sheet) {
            $this->assertContains($sheet, $names);
        }
        $files = array_values(array_filter($names, fn ($n) => str_starts_with($n, 'files/')));
        $this->assertCount(1, $files, "only this placement's upload");
        $this->assertStringContainsString('2025-26', $files[0]);
        $this->assertNotNull($archive->fresh()->downloaded_at, 'a finished download is recorded');
        $this->assertTrue(AuditLog::where('action', 'archive.download')->exists());
    }

    public function test_a_date_range_archive_takes_only_that_period_and_never_unlocks_a_delete(): void
    {
        $archive = $this->archive(['from' => '2026-07-01', 'to' => '2026-12-31']);
        $this->download($archive);

        $this->assertNull($archive->placement_cycle_id);
        $this->postJson("/api/admin/archives/{$archive->id}/purge", ['confirm_name' => 'FT 2025-26'])->assertStatus(422);
        $this->assertFalse(collect($this->getJson('/api/admin/archives')->json('archives'))->firstWhere('id', $archive->id)['can_purge']);

        // A placement + range archive cannot delete either: only a whole placement can.
        $both = $this->archive(['placement_cycle_id' => $this->old->id, 'from' => '2025-07-01', 'to' => '2025-12-31']);
        $this->download($both);
        $this->postJson("/api/admin/archives/{$both->id}/purge", ['confirm_name' => 'FT 2025-26'])->assertStatus(422)
            ->assertJsonPath('message', 'Only an archive of one whole placement (no date range) can delete data. Nothing was deleted.');
        $this->assertNotNull($this->old->fresh());
        $this->postJson('/api/admin/archives', [])->assertStatus(422)->assertJsonValidationErrors('placement_cycle_id');
    }

    public function test_delete_is_refused_before_download_with_a_wrong_name_or_for_an_open_placement(): void
    {
        $archive = $this->archive(['placement_cycle_id' => $this->old->id]);
        $this->postJson("/api/admin/archives/{$archive->id}/purge", ['confirm_name' => 'FT 2025-26'])->assertStatus(422)
            ->assertJsonPath('message', 'Download this archive first. Data can be deleted only after a finished download. Nothing was deleted.');

        $this->download($archive);
        $this->postJson("/api/admin/archives/{$archive->id}/purge", ['confirm_name' => 'FT 2025'])->assertStatus(422);

        $open = $this->archive(['placement_cycle_id' => $this->current->id]);
        $this->download($open);
        $this->postJson("/api/admin/archives/{$open->id}/purge", ['confirm_name' => 'FT 2026-27'])->assertStatus(422);

        $this->assertSame([], $this->backups, 'no guard passed, so no backup and no delete');
        $this->assertSame(2, PlacementCycle::count());
    }

    public function test_a_failed_backup_deletes_nothing(): void
    {
        $archive = $this->archive(['placement_cycle_id' => $this->old->id]);
        $this->download($archive);
        $this->fakeBackup('mysqldump: Access denied');

        $this->postJson("/api/admin/archives/{$archive->id}/purge", ['confirm_name' => 'FT 2025-26'])->assertStatus(422)
            ->assertJsonPath('message', 'mysqldump: Access denied Nothing was deleted.');
        $this->assertNotNull($this->old->fresh());
        $this->assertSame(2, JobPosting::count());
        $this->assertNull($archive->fresh()->purged_at);
    }

    public function test_purge_takes_a_fresh_backup_each_time_and_keeps_every_account(): void
    {
        $archive = $this->archive(['placement_cycle_id' => $this->old->id]);
        $this->download($archive);
        $users = User::count();

        $response = $this->postJson("/api/admin/archives/{$archive->id}/purge", ['confirm_name' => 'FT 2025-26'])->assertOk();
        $response->assertJsonPath('postings', 1)->assertJsonPath('applications', 1)->assertJsonPath('files', 1);
        $this->assertCount(1, $this->backups, 'a backup right before the delete');

        // The old placement and everything under it are gone; its upload original too.
        $this->assertNull($this->old->fresh());
        $this->assertSame(0, JobPosting::where('placement_cycle_id', $this->old->id)->count());
        $this->assertSame(0, Offer::where('placement_cycle_id', $this->old->id)->count());
        $this->assertFalse(Storage::disk('local')->exists("upload-originals/{$this->old->id}.xlsx"));

        // Accounts stay, and so does everything in the other placement.
        $this->assertSame($users, User::count());
        $this->assertNotNull($this->student->fresh());
        $this->assertNotNull($this->student->user->fresh());
        $this->assertNotNull($this->company->fresh());
        $this->assertSame(1, CycleEnrollment::where('placement_cycle_id', $this->current->id)->where('student_profile_id', $this->student->id)->count());
        $this->assertSame(1, Offer::where('placement_cycle_id', $this->current->id)->where('student_profile_id', $this->student->id)->count());
        $this->assertTrue(Storage::disk('local')->exists("upload-originals/{$this->current->id}.xlsx"));

        $log = AuditLog::where('action', 'archive.purge')->sole();
        $this->assertSame('FT 2025-26', $log->before['cycle_name']);
        $this->assertSame('/backups/before-purge-FT 2025-26.sql', $log->after['backup']);

        // Once deleted, the archive cannot delete again; a second placement's purge takes its own new backup.
        $this->postJson("/api/admin/archives/{$archive->id}/purge", ['confirm_name' => 'FT 2025-26'])->assertStatus(422);
        $this->current->update(['status' => 'closed']);
        $next = $this->archive(['placement_cycle_id' => $this->current->id]);
        $this->download($next);
        $this->postJson("/api/admin/archives/{$next->id}/purge", ['confirm_name' => 'FT 2026-27'])->assertOk();
        $this->assertCount(2, $this->backups);
        $this->assertSame($users, User::count());
        $this->assertNotNull($this->student->fresh());
    }

    public function test_only_a_super_admin_reaches_the_archive(): void
    {
        $archive = $this->archive(['placement_cycle_id' => $this->old->id]);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->getJson('/api/admin/archives')->assertForbidden();
        $this->postJson('/api/admin/archives', ['placement_cycle_id' => $this->old->id])->assertForbidden();
        $this->get("/api/admin/archives/{$archive->id}/download", ['Accept' => 'application/json'])->assertForbidden();
        $this->postJson("/api/admin/archives/{$archive->id}/purge", ['confirm_name' => 'FT 2025-26'])->assertForbidden();
        Sanctum::actingAs($this->student->user);
        $this->getJson('/api/admin/archives')->assertForbidden();
    }
}
