<?php

namespace App\Services;

use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Single entry point for every email the portal sends (upgrade 2.4: nothing else calls Mail::). Honours the admin-controlled
 * `mail_mode` setting: `queued` pushes onto the database queue (production
 * must run `php artisan queue:work`), `sync` sends inline like Phase 1.
 * Broadcasts use `sendBulk()` (one BCC message per batch); personal mails use `send()`.
 * Both respect the daily recipient cap (MailQuotaService, P-1.2): over the cap, mail is queued for a later IST day.
 */
class MailDispatchService
{
    /** Mailable metadata key carrying the email_logs reference of a queued message (QA F-015). */
    public const LOG_REF = 'cdc_log_ref';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly MailQuotaService $quota
    ) {
    }

    /**
     * The one way the portal sends a personal email (upgrade 2.4): every email is logged in email_logs with its
     * recipients, subject, source and status (upgrade 2.5).
     *
     * $context keys (all optional):
     * - job_posting_id, kind: Communication Log columns (S6.8);
     * - cc, bcc: list of addresses;
     * - attachments: list of storage paths ['disk' => ..., 'path' => ..., 'name' => ...] or absolute file paths;
     * - source: what triggered the mail (defaults to the calling Class::method);
     * - immediate: send now even in queued mode and outside the daily cap (account mails such as a password reset,
     *   which must not wait for a worker or a later day).
     * Returns false when the mail could not be sent or queued (the log row says why); it never throws.
     *
     * @param  array{job_posting_id?: int|null, kind?: string|null, cc?: list<string>, bcc?: list<string>, attachments?: list<string|array{disk: string, path: string, name?: string}>, source?: string, immediate?: bool}  $context
     */
    public function send(User|string $to, Mailable $mailable, string $subject, string $template, array $context = []): bool
    {
        $email = $to instanceof User ? $to->email : $to;
        $cc = array_values(array_filter((array) ($context['cc'] ?? []), 'filled'));
        $bcc = array_values(array_filter((array) ($context['bcc'] ?? []), 'filled'));
        foreach ((array) ($context['attachments'] ?? []) as $file) {
            is_array($file) ? $mailable->attachFromStorageDisk($file['disk'], $file['path'], $file['name'] ?? null) : $mailable->attach($file);
        }
        $row = [
            'user_id' => $to instanceof User ? $to->id : null,
            'recipient_email' => $email,
            'cc' => $cc ?: null,
            'bcc' => $bcc ?: null,
            'subject' => $subject,
            'template' => $template,
            'source' => $context['source'] ?? self::caller(),
        ] + self::context($context);

        // Daily recipient cap (P-1.2): null = may go now; otherwise the UTC time it is due on a later IST day.
        $immediate = (bool) ($context['immediate'] ?? false);
        $when = $immediate ? null : $this->quota->reserve(1 + count($cc) + count($bcc));
        $pending = fn () => Mail::to($email)->cc($cc)->bcc($bcc);

        if ($immediate || ($this->mode() === 'sync' && $when === null)) {
            try {
                $pending()->send($mailable);
                EmailLog::create($row + ['status' => 'sent', 'sent_at' => now()]);
            } catch (Throwable $exception) {
                EmailLog::create($row + ['status' => 'failed', 'error_message' => Str::limit($exception->getMessage(), 1000)]);

                return false;
            }

            return true;
        }

        $ref = (string) Str::uuid();
        // Logged before the push, so a worker that sends at once still finds the row to mark sent.
        $log = EmailLog::create($row + ['message_ref' => $ref, 'status' => 'queued', 'scheduled_for' => $when]);

        try {
            $message = $mailable->metadata(self::LOG_REF, $ref);
            $when ? $pending()->later($when, $message) : $pending()->queue($message);
        } catch (Throwable $exception) {
            $log->update(['status' => 'failed', 'error_message' => Str::limit($exception->getMessage(), 1000)]);

            return false;
        }

        return true;
    }

    /**
     * One message per batch of students, all in BCC (D89): an announcement to 1,000 students is
     * 10 SMTP sends instead of 1,000. Only for mails whose content is identical for every recipient.
     * The To header is the portal's own address so students never see each other's emails.
     *
     * @param  iterable<User>  $users
     * @param  array{job_posting_id?: int|null, kind?: string|null}  $context  written on the email_logs rows (Communication Log, S6.8)
     */
    public function sendBulk(iterable $users, Mailable $mailable, string $subject, string $template, array $context = []): void
    {
        $source = $context['source'] ?? self::caller();
        $context = self::context($context) + ['job_posting_id' => null, 'kind' => null];
        $recipients = collect($users)->filter(fn ($user) => $user instanceof User && filled($user->email))->unique('email')->values();

        // Daily recipient cap (P-1.2): every BCC address plus the portal's own To counts, so a batch never exceeds
        // the cap and a full day pushes the rest to later IST days instead of dropping it.
        $cap = $this->quota->cap();
        $size = $cap > 0 ? max(1, min($this->batchSize(), $cap - 1)) : $this->batchSize();

        foreach ($recipients->chunk($size) as $batch) {
            $ref = (string) Str::uuid();
            $message = (clone $mailable)->metadata(self::LOG_REF, $ref);
            $pending = Mail::to((string) config('mail.from.address'))->bcc($batch->pluck('email')->all());
            $when = $this->quota->reserve($batch->count() + 1);
            $sync = $this->mode() === 'sync' && $when === null;

            // One log row per student, so the email log still answers "was X told?". Written before the push,
            // so a worker that sends at once still finds the rows to mark sent.
            $now = now();
            EmailLog::insert($batch->map(fn (User $user) => [
                'user_id' => $user->id,
                'recipient_email' => $user->email,
                'subject' => $subject,
                'template' => $template,
                'message_ref' => $ref,
                'status' => 'queued',
                'job_posting_id' => $context['job_posting_id'],
                'kind' => $context['kind'],
                'source' => $source,
                'scheduled_for' => $when,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());

            try {
                if ($sync) {
                    $pending->send($message);
                    EmailLog::where('message_ref', $ref)->where('status', 'queued')->update(['status' => 'sent', 'sent_at' => now()]);
                } elseif ($when) {
                    $pending->later($when, $message);
                } else {
                    $pending->queue($message);
                }
            } catch (Throwable $exception) {
                EmailLog::where('message_ref', $ref)->update(['status' => 'failed', 'error_message' => $exception->getMessage()]);
            }
        }
    }

    /**
     * MessageSent listener: a message carrying a log reference marks its rows sent (QA F-015).
     */
    public function markSent(MessageSent $event): void
    {
        $ref = $event->message->getHeaders()->get('X-Metadata-'.self::LOG_REF)?->getBodyAsString();

        if ($ref) {
            EmailLog::where('message_ref', $ref)->where('status', 'queued')->update(['status' => 'sent', 'sent_at' => now()]);
        }
    }

    /**
     * JobFailed listener: a queued mail whose job failed for good marks its rows failed (QA F-015).
     */
    public function markFailed(JobFailed $event): void
    {
        $payload = $event->job->payload();
        if (($payload['data']['commandName'] ?? null) !== SendQueuedMailable::class) {
            return;
        }

        try {
            $key = self::LOG_REF;
            // Mailable::$metadata is protected; read it in the mailable's own scope.
            $ref = (fn () => $this->metadata[$key] ?? null)->call(unserialize($payload['data']['command'])->mailable);
        } catch (Throwable) {
            return;
        }

        if ($ref) {
            EmailLog::where('message_ref', $ref)->where('status', 'queued')
                ->update(['status' => 'failed', 'error_message' => Str::limit($event->exception->getMessage(), 1000)]);
        }
    }

    public function batchSize(): int
    {
        return max(1, (int) config('mail.bulk_batch_size', 100));
    }

    public function mode(): string
    {
        return $this->settings->get('mail_mode') === 'sync' ? 'sync' : 'queued';
    }

    /**
     * @return array{job_posting_id?: int|null, kind?: string|null}
     */
    private static function context(array $context): array
    {
        return array_intersect_key($context, array_flip(['job_posting_id', 'kind']));
    }

    /** "Class::method" of whoever called send()/sendBulk(), for the email log's source column. */
    private static function caller(): string
    {
        $frame = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3)[2] ?? [];

        return class_basename($frame['class'] ?? 'unknown').'::'.($frame['function'] ?? 'unknown');
    }
}
