<?php

namespace Tests\Feature\Upgrades;

use App\Mail\PortalNoticeMail;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\MailDispatchService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Upgrade 2.4 / 2.5: one mail service, and every email is logged with its recipients, subject, source and status. */
class MailServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_nothing_outside_the_mail_service_sends_mail_directly(): void
    {
        $offenders = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php' || str_ends_with($file->getPathname(), 'Services/MailDispatchService.php')) {
                continue;
            }
            if (preg_match('/\bMail::(to|send|raw|queue|later|bcc|cc|mailer)\s*\(/', file_get_contents($file->getPathname()))) {
                $offenders[] = str_replace(base_path().'/', '', $file->getPathname());
            }
        }

        $this->assertSame([], $offenders, 'Send mail through App\Services\MailDispatchService::send()/sendBulk().');
    }

    public function test_send_logs_to_cc_bcc_subject_source_and_status_and_attaches_files(): void
    {
        Mail::fake();
        Storage::fake('local');
        Storage::disk('local')->put('notices/1/brief.pdf', '%PDF-1.4 test');
        app(SettingsService::class)->set('mail_mode', 'sync', User::factory()->create(['role' => 'admin']));
        $user = User::factory()->create(['email' => 'student@iitism.ac.in']);

        $sent = app(MailDispatchService::class)->send($user, new PortalNoticeMail('Hello', 'Hi', 'Hello'), 'Hello', 'emails.portal-notice', [
            'cc' => ['hod@iitism.ac.in', ''],
            'bcc' => ['records@iitism.ac.in'],
            'attachments' => [['disk' => 'local', 'path' => 'notices/1/brief.pdf', 'name' => 'Brief.pdf']],
            'source' => 'test.notice',
        ]);

        $this->assertTrue($sent);
        Mail::assertSent(PortalNoticeMail::class, fn (PortalNoticeMail $m) => $m->hasTo('student@iitism.ac.in')
            && $m->hasCc('hod@iitism.ac.in') && $m->hasBcc('records@iitism.ac.in') && $m->hasAttachmentFromStorageDisk('local', 'notices/1/brief.pdf', 'Brief.pdf'));
        $log = EmailLog::sole();
        $this->assertSame(['student@iitism.ac.in', ['hod@iitism.ac.in'], ['records@iitism.ac.in'], 'Hello', 'test.notice', 'sent', $user->id],
            [$log->recipient_email, $log->cc, $log->bcc, $log->subject, $log->source, $log->status, $log->user_id]);
    }

    public function test_source_defaults_to_the_calling_method_and_queued_mail_is_logged_queued(): void
    {
        Mail::fake();
        app(SettingsService::class)->set('mail_mode', 'queued', User::factory()->create(['role' => 'admin']));

        app(MailDispatchService::class)->send('someone@example.com', new PortalNoticeMail('S', 'Hi', 'S'), 'S', 'emails.portal-notice');

        Mail::assertQueued(PortalNoticeMail::class);
        $log = EmailLog::sole();
        $this->assertSame('queued', $log->status);
        $this->assertSame('MailServiceTest::test_source_defaults_to_the_calling_method_and_queued_mail_is_logged_queued', $log->source);
    }

    public function test_immediate_sends_now_even_in_queued_mode_and_a_failure_is_logged_not_thrown(): void
    {
        app(SettingsService::class)->set('mail_mode', 'queued', User::factory()->create(['role' => 'admin']));
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $sent = app(MailDispatchService::class)->send('x@example.com', new PortalNoticeMail('S', 'Hi', 'S'), 'S', 'emails.portal-notice', ['immediate' => true, 'source' => 'test']);

        $this->assertFalse($sent);
        $this->assertSame(['failed', 'SMTP down'], [EmailLog::sole()->status, EmailLog::sole()->error_message]);
    }

    public function test_password_reset_goes_through_the_service_and_is_logged(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'hr@acme.test', 'role' => 'company']);

        $this->postJson('/api/auth/forgot-password', ['email' => 'hr@acme.test'])->assertOk();

        Mail::assertSent(\App\Mail\PasswordResetLinkMail::class);
        $this->assertSame(['auth.password_reset', 'sent'], [EmailLog::sole()->source, EmailLog::sole()->status]);
    }

    public function test_mail_log_screen_is_super_admin_only_and_filters(): void
    {
        EmailLog::create(['recipient_email' => 'a@x.test', 'cc' => ['boss@x.test'], 'subject' => 'Offer letter', 'template' => 't', 'source' => 'offer.sent', 'status' => 'sent']);
        EmailLog::create(['recipient_email' => 'b@x.test', 'subject' => 'Round result', 'template' => 't', 'source' => 'round.result', 'status' => 'failed', 'error_message' => 'SMTP down']);
        $old = EmailLog::create(['recipient_email' => 'c@x.test', 'subject' => 'Old', 'template' => 't', 'source' => 'round.result', 'status' => 'sent']);
        $old->forceFill(['created_at' => now()->subDays(10)])->save();

        \Laravel\Sanctum\Sanctum::actingAs(User::factory()->create(['role' => 'admin'])); // staff with Full Access, not super
        $this->getJson('/api/admin/mail-logs')->assertStatus(403);

        \Laravel\Sanctum\Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_super_admin' => true]));
        $this->getJson('/api/admin/mail-logs')->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('sources', ['offer.sent', 'round.result']);
        $this->assertSame(['b@x.test'], $this->getJson('/api/admin/mail-logs?status=failed')->json('mail_logs.*.to'));
        $this->assertSame(['c@x.test', 'b@x.test'], $this->getJson('/api/admin/mail-logs?source=round.result')->json('mail_logs.*.to'));
        $this->assertSame(['a@x.test'], $this->getJson('/api/admin/mail-logs?q=boss@')->json('mail_logs.*.to'), 'CC is searched');
        $this->assertSame(['b@x.test', 'a@x.test'], $this->getJson('/api/admin/mail-logs?from='.now()->subDay()->toDateString())->json('mail_logs.*.to'));
        $this->getJson('/api/admin/mail-logs?status=lost')->assertStatus(422);
    }
}
