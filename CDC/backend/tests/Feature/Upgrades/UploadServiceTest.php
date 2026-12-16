<?php

namespace Tests\Feature\Upgrades;

use App\Models\AuditLog;
use App\Models\FileUpload;
use App\Models\User;
use App\Services\FileUploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Upgrades 2.6 / 2.7: one upload service with fixed folders, checks and safe names; every original kept and logged. */
class UploadServiceTest extends TestCase
{
    use RefreshDatabase;

    private function pdf(string $name = 'Brief (final).pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    /** A real temp file, so the MIME type comes from its content (fake files report one from the extension). */
    private function realFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_nothing_outside_the_upload_service_writes_an_upload_to_storage(): void
    {
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() !== 'php' || str_ends_with($file->getPathname(), 'Services/FileUploadService.php')) {
                continue;
            }
            if (preg_match('/->(storeAs|storePublicly|storePubliclyAs)\s*\(|->store\s*\(\s*[\'"]/', file_get_contents($file->getPathname()))) {
                $offenders[] = str_replace(base_path().'/', '', $file->getPathname());
            }
        }

        $this->assertSame([], $offenders, 'Save uploads through App\Services\FileUploadService::store()/keep().');
    }

    public function test_store_uses_the_fixed_folder_a_safe_name_and_keeps_a_private_original_with_a_log_row(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user);

        $upload = app(FileUploadService::class)->store($this->pdf('../../etc/passwd.pdf'), 'notice_attachment', $user, '7');

        $this->assertMatchesRegularExpression('#^notices/7/[0-9a-f-]{36}\.pdf$#', $upload->stored_path);
        $this->assertMatchesRegularExpression('#^upload-originals/\d{4}/\d{2}/[0-9a-f-]{36}\.pdf$#', $upload->original_path);
        Storage::disk('local')->assertExists([$upload->stored_path, $upload->original_path]);
        $this->assertSame(['notice_attachment', 'Notice attachment', 'passwd.pdf', $user->id, 'local', 'local'],
            [$upload->type, $upload->purpose, $upload->original_name, $upload->user_id, $upload->stored_disk, $upload->original_disk]);
        $this->assertSame([$user->getMorphClass(), $user->id], [$upload->uploadable_type, $upload->uploadable_id]);
    }

    public function test_originals_are_kept_on_the_private_disk_even_for_public_files_and_imports_keep_only_the_original(): void
    {
        $logo = app(FileUploadService::class)->store(UploadedFile::fake()->image('logo.png'), 'company_logo');
        $this->assertSame(['public', 'local'], [$logo->stored_disk, $logo->original_disk]);
        Storage::disk('public')->assertExists($logo->stored_path);
        Storage::disk('public')->assertMissing($logo->original_path);
        Storage::disk('local')->assertExists($logo->original_path);
        $this->assertFalse(config('filesystems.disks.local.serve') && str_starts_with((string) config('filesystems.disks.local.root'), public_path()));

        $sheet = app(FileUploadService::class)->keep(UploadedFile::fake()->createWithContent('rolls.csv', "roll_no\n22JE0001\n"), null, 'Placement enrolment');
        $this->assertNull($sheet->stored_path);
        $this->assertSame('Placement enrolment', $sheet->purpose);
        Storage::disk('local')->assertExists($sheet->original_path);
        $this->assertSame([], Storage::disk('public')->allFiles('upload-originals'));
    }

    public function test_wrong_type_wrong_content_or_too_large_is_refused_and_nothing_is_written(): void
    {
        $service = app(FileUploadService::class);
        foreach ([
            UploadedFile::fake()->createWithContent('cv.exe', 'MZ...'),
            $this->realFile('cv.pdf', '<html><script>alert(1)</script></html>'), // a page renamed .pdf (real finfo sniffing)
            UploadedFile::fake()->create('cv.pdf', 3000, 'application/pdf'), // over the 2 MB resume limit
        ] as $file) {
            try {
                $service->store($file, 'resume');
                $this->fail('accepted '.$file->getClientOriginalName());
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('file', $e->errors());
            }
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, FileUpload::count());
    }

    public function test_a_real_upload_and_an_import_are_logged_with_the_uploader(): void
    {
        $super = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        Sanctum::actingAs($super);
        $cycle = \App\Models\PlacementCycle::create(['name' => 'FT 2027', 'type' => 'fulltime', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'status' => 'open', 'allowed_programmes' => []]);

        $this->postJson("/api/admin/placement-cycles/{$cycle->id}/enroll", ['file' => UploadedFile::fake()->createWithContent('enrol.csv', "roll_no\n22JE0001\n")]);

        $row = FileUpload::sole();
        $this->assertSame(['spreadsheet_import', 'Placement enrolment', 'enrol.csv', $super->id], [$row->type, $row->purpose, $row->original_name, $row->user_id]);
    }

    public function test_upload_log_is_super_admin_only_filters_and_downloads_the_original_with_an_audit_row(): void
    {
        $uploader = User::factory()->create(['role' => 'admin', 'name' => 'Rhea Staff']);
        $this->actingAs($uploader);
        $notice = app(FileUploadService::class)->store($this->pdf('Notice.pdf'), 'notice_attachment');
        $sheet = app(FileUploadService::class)->keep(UploadedFile::fake()->createWithContent('marks.csv', "roll_no\n"), null, 'Academic details update');

        Sanctum::actingAs(User::factory()->create(['role' => 'admin'])); // staff, not super
        $this->getJson('/api/admin/uploads')->assertStatus(403);
        $this->get("/api/admin/uploads/{$notice->id}/download")->assertStatus(403);

        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_super_admin' => true]));
        $list = $this->getJson('/api/admin/uploads')->assertOk();
        $this->assertSame([$sheet->id, $notice->id], $list->json('uploads.*.id'));
        $this->assertSame('Rhea Staff', $list->json('uploads.1.uploaded_by.name'));
        $this->assertSame([$notice->id], $this->getJson('/api/admin/uploads?type=notice_attachment')->json('uploads.*.id'));
        $this->assertSame([$sheet->id], $this->getJson('/api/admin/uploads?q=academic')->json('uploads.*.id'));
        $this->assertSame([$sheet->id, $notice->id], $this->getJson('/api/admin/uploads?q=rhea')->json('uploads.*.id'));
        $this->getJson('/api/admin/uploads?type=virus')->assertStatus(422);

        // The working copy may be replaced or deleted later; the original is still there to download.
        Storage::disk('local')->delete($notice->stored_path);
        $download = $this->get("/api/admin/uploads/{$notice->id}/download")->assertOk();
        $this->assertStringContainsString('Notice.pdf', (string) $download->headers->get('content-disposition'));
        $this->assertSame('upload_log.download', AuditLog::sole()->action);
    }
}
