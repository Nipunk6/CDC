<?php

namespace Tests\Feature;

use App\Mail\EventAnnouncedMail;
use App\Mail\StudentProfileUpdatedMail;
use App\Models\AuditLog;
use App\Models\BranchChangeRequest;
use App\Models\CampusEvent;
use App\Models\PortalNotification;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The admin's "Email students" switch (owner request 2026-12-11): with send_email false the action still happens and
 * the in-app notification is still created, but no email goes out; the audit row records the choice. Without the
 * field the email is sent as before.
 */
class EmailStudentsSwitchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function event(): CampusEvent
    {
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/admin/events', [
            'title' => 'PPT', 'event_type' => 'ppt', 'starts_at' => now()->addDays(2)->toIso8601String(), 'audience_type' => 'all',
        ])->assertCreated();

        return CampusEvent::sole();
    }

    public function test_event_published_without_email_still_notifies_in_app(): void
    {
        $student = StudentProfile::factory()->create();
        $event = $this->event();

        $this->postJson("/api/admin/events/{$event->id}/publish", ['send_email' => false])->assertOk();

        Mail::assertNothingQueued();
        Mail::assertNothingSent();
        $this->assertNotNull($event->fresh()->published_at);
        $this->assertTrue(PortalNotification::where('user_id', $student->user_id)->exists());
        $this->assertFalse(AuditLog::where('action', 'event.publish')->sole()->after['emailed']);
    }

    public function test_event_published_with_default_still_emails(): void
    {
        StudentProfile::factory()->create();
        $event = $this->event();

        $this->postJson("/api/admin/events/{$event->id}/publish")->assertOk();

        Mail::assertQueued(EventAnnouncedMail::class, 1);
    }

    public function test_branch_change_decision_without_email(): void
    {
        $student = StudentProfile::factory()->create();
        Sanctum::actingAs($student->user);
        $this->postJson('/api/student/branch-change', ['requested_branch' => 'Mathematics & Computing', 'reason' => 'Senate approval.'])->assertCreated();

        Sanctum::actingAs($this->admin);
        $this->patchJson('/api/admin/branch-changes/'.BranchChangeRequest::sole()->id, ['status' => 'approved', 'send_email' => false])->assertOk();

        $this->assertSame('Mathematics & Computing', $student->fresh()->branch);
        Mail::assertNotQueued(StudentProfileUpdatedMail::class);
        Mail::assertNotSent(StudentProfileUpdatedMail::class);
        $this->assertTrue(PortalNotification::where('user_id', $student->user_id)->where('title', 'Branch change approved')->exists());
        $this->assertFalse(AuditLog::where('action', 'branch_change.approve')->sole()->after['emailed']);
    }

    public function test_admin_profile_edit_without_email(): void
    {
        $student = StudentProfile::factory()->create(['current_cgpa' => 7.5]);
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/admin/students/{$student->id}", ['current_cgpa' => 8.1, 'send_email' => false])->assertOk();

        $this->assertEquals(8.1, (float) $student->fresh()->current_cgpa);
        Mail::assertNotQueued(StudentProfileUpdatedMail::class);
        Mail::assertNotSent(StudentProfileUpdatedMail::class);
        $this->assertTrue(PortalNotification::where('user_id', $student->user_id)->where('title', 'Profile updated by CDC')->exists());
    }

    public function test_admin_profile_edit_emails_by_default(): void
    {
        $student = StudentProfile::factory()->create(['current_cgpa' => 7.5]);
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/admin/students/{$student->id}", ['current_cgpa' => 8.1])->assertOk();

        Mail::assertQueued(StudentProfileUpdatedMail::class);
    }
}
