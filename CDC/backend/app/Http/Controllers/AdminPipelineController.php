<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\ApplicationRoundResult;
use App\Models\JobPosting;
use App\Models\PostingRound;
use App\Services\AttendanceService;
use App\Services\AuditService;
use App\Services\PipelineService;
use App\Services\SpreadsheetImportService;
use App\Services\StakeholderNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;
use App\Services\FileUploadService;

/**
 * The per-posting selection pipeline (spec M6.2/M6.3): rounds × applicants, draft results, publishing.
 */
class AdminPipelineController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly PipelineService $pipeline,
        private readonly SpreadsheetImportService $spreadsheets,
        private readonly StakeholderNotifier $stakeholders,
        private readonly AttendanceService $attendance
    ) {
    }

    /**
     * Every live application with its per-round attendance/result/flags (the req-20 grid).
     */
    public function show(JobPosting $jobPosting): JsonResponse
    {
        $rounds = $jobPosting->rounds()->get();

        $applications = $jobPosting->applications()
            ->where('status', 'applied')
            ->with([
                'studentProfile:id,roll_no,full_name,programme,branch,graduating_batch,current_cgpa',
                'resume:id,label,status',
                'roundResults',
            ])
            ->orderBy('applied_at')
            ->get();

        // Every offer the applicants hold, for the overall Status column and the "Placed in <role> at <company>" tooltip.
        $offers = \App\Models\Offer::query()
            ->with(['company:id,name', 'jobPosting.postable'])
            ->whereIn('student_profile_id', $applications->pluck('student_profile_id'))
            ->get()
            ->groupBy('student_profile_id');

        return response()->json([
            'rounds' => $rounds->map(fn (PostingRound $round) => $round->only(['id', 'name', 'round_type', 'sort_order', 'scheduled_at', 'status', 'is_final']) + [
                'draft_count' => $round->results()->whereNull('published_at')->where('result', '!=', 'pending')->count(),
                'published_count' => $round->results()->whereNotNull('published_at')->count(),
                'pool_count' => ($poolIds = $this->pipeline->pool($round)->pluck('id'))->count(),
                // Rows of live applicants outside the pool (addenda, D70(b)), shown as "+N outside pool" (fix L8).
                'outside_pool_count' => $round->results()->whereNotIn('application_id', $poolIds)
                    ->whereHas('application', fn ($q) => $q->where('status', 'applied'))->count(),
            ]),
            'applications' => $applications->map(fn (Application $a) => [
                'id' => $a->id,
                'overall_status' => $this->overallStatus($a, $offers->get($a->student_profile_id, collect())->contains('application_id', $a->id), $rounds),
                'student' => $a->studentProfile,
                'resume' => $a->resume,
                'resume_url' => $a->resume?->previewUrl(),
                'used_unverified_resume' => $a->used_unverified_resume,
                'placed_elsewhere_flag' => $a->placed_elsewhere_flag,
                'offer_here' => $offers->get($a->student_profile_id, collect())->contains('application_id', $a->id),
                'offers' => $offers->get($a->student_profile_id, collect())
                    ->reject(fn ($o) => $o->application_id === $a->id)
                    ->map(fn ($o) => ['role' => $o->jobPosting?->title(), 'company' => $o->company?->name, 'offer_type' => $o->offer_type])
                    ->values(),
                'results' => $a->roundResults->mapWithKeys(fn (ApplicationRoundResult $r) => [
                    $r->posting_round_id => [
                        'attendance' => $r->attendance,
                        'result' => $r->result,
                        'is_addendum' => $r->is_addendum,
                        'published' => $r->isPublished(),
                        'published_at' => $r->published_at,
                        'remark' => $r->remark,
                    ],
                ]),
            ]),
            'accepts_applications' => $jobPosting->acceptsApplications(),
        ]);
    }

    /**
     * The progress grid's overall Status (upgrade 1.2, was computed on the page): an offer here = offered; any published
     * rejection = not selected; else the latest published decision, where waitlisted = on hold; otherwise in process.
     */
    private function overallStatus(Application $application, bool $offerHere, $rounds): string
    {
        if ($offerHere) {
            return 'offered';
        }
        $results = $application->roundResults->keyBy('posting_round_id');
        $latest = null;
        foreach ($rounds as $round) {
            $result = $results->get($round->id);
            if ($result && $result->isPublished() && $result->result !== 'pending') {
                if ($result->result === 'rejected') {
                    return 'not_selected';
                }
                $latest = $result->result;
            }
        }

        return $latest === 'waitlisted' ? 'on_hold' : 'in_process';
    }

    /**
     * Draft results for a round from JSON entries, a pasted roll list, or an uploaded sheet
     * (roll_no, result). Unknown / withdrawn roll numbers are reported, never dropped.
     */
    public function results(Request $request, JobPosting $jobPosting, PostingRound $postingRound): JsonResponse
    {
        $this->assertRoundOf($jobPosting, $postingRound);
        if ($blocked = $this->blocked($jobPosting)) {
            return $blocked;
        }

        $request->validate([
            'entries' => ['sometimes', 'array'],
            // A roll number or an email address identifies the student (Superset parity S1.3).
            'entries.*.roll_no' => ['required', 'string', 'max:255'],
            'entries.*.result' => ['required', 'in:pending,selected,rejected,waitlisted'],
            'roll_nos' => ['sometimes', 'array'],
            'roll_nos.*' => ['nullable', 'string', 'max:255'],
            'result' => ['required_with:roll_nos', 'in:selected,rejected,waitlisted'],
            'file' => array_merge(['sometimes'], FileUploadService::rules('spreadsheet_import')),
            // Strict check on the current stage: entries outside the stage's pool are refused instead of warned (B2-12).
            'strict' => ['nullable', 'boolean'],
            // Upgrade 4.11: report only (the matching check), save nothing.
            'dry_run' => ['nullable', 'boolean'],
        ]);
        $dryRun = $request->boolean('dry_run');

        try {
            if ($request->hasFile('file') && ! $dryRun) { // a check saves nothing, so it keeps no copy either
                app(\App\Services\FileUploadService::class)->keep($request->file('file'), $jobPosting, 'Stage results: '.$postingRound->name); // upgrade 2.7
            }
            $entries = $this->collectEntries($request);
        } catch (Throwable $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        if ($entries === []) {
            return response()->json(['message' => 'No roll numbers were found in the input.'], 422);
        }

        $match = app(\App\Services\UploadMatchService::class)->report($jobPosting, $postingRound,
            $request->hasFile('file') ? $this->spreadsheets->rows($request->file('file')) : [], array_column($entries, 'roll_no'));

        [$entries, $emailErrors] = $this->pipeline->resolveEmails($jobPosting, $entries);
        [$found, $unknown] = $this->pipeline->resolveApplicants($jobPosting, array_column($entries, 'roll_no'));
        $unknown = array_merge($emailErrors, $unknown);
        $strict = $request->boolean('strict');

        $pool = $this->pipeline->pool($postingRound)->pluck('id')->all();
        $previous = $jobPosting->rounds()->where('sort_order', '<', $postingRound->sort_order)->get()->last();
        $waitlisted = $previous ? $previous->results()->where('result', 'waitlisted')->whereNotNull('published_at')->pluck('application_id')->all() : [];
        $warnings = [];
        $drafts = [];
        $seen = [];
        foreach ($entries as $entry) {
            $application = $found[$entry['roll_no']] ?? null;
            if (! $application) {
                continue;
            }
            // The same student entered twice (by roll number and by email, or the same line twice): the first entry
            // counts, the others are reported, so each student is written once (L9).
            $as = $entry['email'] ?? $entry['roll_no'];
            if (isset($seen[$application->id])) {
                $unknown[] = ['roll_no' => $entry['roll_no'], 'reason' => ($seen[$application->id] === $as
                    ? 'Listed more than once.'
                    : "Listed more than once (as {$seen[$application->id]} and {$as}).").' Only the first entry was used.'];

                continue;
            }
            $seen[$application->id] = $as;
            if (! in_array($application->id, $pool, true)) {
                $reason = in_array($application->id, $waitlisted, true)
                    ? 'Is On Hold at the previous stage. Change their decision there to Shortlisted and publish it first.'
                    : 'Was not shortlisted in the previous stage.';
                if ($strict) {
                    $unknown[] = ['roll_no' => $entry['roll_no'], 'reason' => $reason.' Not saved (strict check on current stage).'];

                    continue;
                }
                $warnings[] = ['roll_no' => $entry['roll_no'], 'reason' => $reason];
            }
            $drafts[] = ['application' => $application] + $entry;
        }

        if ($dryRun) {
            return response()->json([
                'message' => sprintf('Check: %d of %d student(s) match the previous stage. Nothing is saved yet.', $match['matched'], $match['rows']),
                'dry_run' => true,
                'match' => $match,
                'errors' => $unknown,
                'warnings' => $warnings,
            ]);
        }

        $report = $this->pipeline->writeDrafts($postingRound, $drafts, $request->user());
        $this->reportChangedDecisions($request, $jobPosting, $postingRound, $report['changed']);
        foreach ($report['restored'] as $undo) {
            $this->audit->log($request, 'round.result_change_undone', $postingRound, ['application_id' => $undo['application']->id, 'roll_no' => $undo['roll_no'], 'result' => $undo['from'], 'published' => false], [
                'application_id' => $undo['application']->id,
                'roll_no' => $undo['roll_no'],
                'result' => $undo['to'],
                'published' => true,
            ]);
        }

        if ($report['written'] > 0) {
            $this->audit->log($request, 'round.results_draft', $postingRound, null, [
                'posting_id' => $jobPosting->id,
                'written' => $report['written'],
                'entries' => array_slice(array_map(fn ($e) => $e['roll_no'].':'.$e['result'], $entries), 0, 100),
                'strict' => $strict,
            ]);
        }

        $changedCount = count($report['changed']);

        return response()->json([
            'message' => sprintf('%d draft result(s) saved%s. %d not applied. Nothing is visible to students until you publish.', $report['written'], $changedCount ? sprintf(', including %d change(s) to published decisions', $changedCount) : '', count($unknown) + count($report['skipped'])),
            'written' => $report['written'],
            'changed' => $changedCount,
            'errors' => array_merge($unknown, $report['skipped']),
            'warnings' => $warnings,
            'match' => $match,
        ]);
    }

    /**
     * Admin-marked attendance (spec Q4.6).
     */
    public function attendance(Request $request, JobPosting $jobPosting, PostingRound $postingRound): JsonResponse
    {
        $this->assertRoundOf($jobPosting, $postingRound);
        if ($blocked = $this->blocked($jobPosting)) {
            return $blocked;
        }

        $validated = $request->validate([
            'roll_nos_present' => ['array'],
            'roll_nos_present.*' => ['string', 'max:30'],
            'roll_nos_absent' => ['array'],
            'roll_nos_absent.*' => ['string', 'max:30'],
        ]);

        // A roll number in both lists counts as present (as before).
        $marks = [];
        foreach ($validated['roll_nos_absent'] ?? [] as $roll) {
            $marks[strtoupper(trim($roll))] = 'no';
        }
        foreach ($validated['roll_nos_present'] ?? [] as $roll) {
            $marks[strtoupper(trim($roll))] = 'yes';
        }
        unset($marks['']);

        // P3-D53 (owner, 19-10-2026): attendance can be corrected after the stage is published (replaces QA F-033's lock).
        $report = $this->attendance->apply($jobPosting, $postingRound, $marks);

        return response()->json(AdminAttendanceController::respond($request, $this->audit, $postingRound, $report, 'pasted'));
    }

    public function publish(Request $request, JobPosting $jobPosting, PostingRound $postingRound): JsonResponse
    {
        $this->assertRoundOf($jobPosting, $postingRound);
        if ($blocked = $this->blocked($jobPosting)) {
            return $blocked;
        }

        $validated = $request->validate([
            'reject_remaining' => ['nullable', 'boolean'],
        ]);

        if ($postingRound->is_final) {
            return response()->json([
                'message' => 'The final stage is published from the Shortlist for Offer page, where offers are created.',
            ], 422);
        }

        // Rounds are published in order (D75).
        $earlier = $jobPosting->rounds()->where('sort_order', '<', $postingRound->sort_order)->where('status', '!=', 'completed')->first();
        if ($earlier) {
            return response()->json(['message' => "Publish \"{$earlier->name}\" before this stage."], 422);
        }

        $rejectRemaining = (bool) ($validated['reject_remaining'] ?? false);
        $preview = $this->pipeline->publishPreview($postingRound);

        if ($preview['drafts'] === 0 && (! $rejectRemaining || $preview['to_reject'] === 0)) {
            return response()->json(['message' => 'There is nothing new to publish for this stage.'], 422);
        }

        $counts = $this->pipeline->publish($postingRound, $request->user(), $rejectRemaining);
        $rowIds = $counts['row_ids'];
        unset($counts['row_ids']);

        $sendEmail = \App\Support\EmailChoice::wanted($request);
        $this->audit->log($request, 'round.publish', $postingRound, null, $counts + [
            'posting_id' => $jobPosting->id,
            'reject_remaining' => $rejectRemaining,
            'emailed' => $sendEmail,
        ]);

        $this->pipeline->dispatchResultMails($postingRound, $rowIds, true, 'stage_result', $sendEmail);

        return response()->json([
            'message' => sprintf(
                'Published: %d shortlisted, %d on hold, %d not selected. %s',
                $counts['selected'],
                $counts['waitlisted'],
                $counts['rejected'],
                $sendEmail ? 'Students have been notified.' : 'Students were notified in the portal only (no email).'
            ),
            'counts' => $counts,
        ]);
    }

    /**
     * Adding candidates after a round's results were published (spec Q4.5): draft `selected` rows flagged
     * `is_addendum`, published with the normal Publish button. Previously rejected students are refused here.
     */
    public function addendum(Request $request, JobPosting $jobPosting, PostingRound $postingRound): JsonResponse
    {
        $this->assertRoundOf($jobPosting, $postingRound);
        if ($blocked = $this->blocked($jobPosting)) {
            return $blocked;
        }

        $validated = $request->validate([
            'roll_nos' => ['required', 'array', 'min:1'],
            'roll_nos.*' => ['required', 'string', 'max:30'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        [$found, $unknown] = $this->pipeline->resolveApplicants($jobPosting, $validated['roll_nos']);
        // An addendum adds new candidates; someone with a published decision here is changed on the stage itself
        // (audited, the company told when a rejection is undone), never through an addendum.
        $decided = $postingRound->results()->whereNotNull('published_at')->whereIn('application_id', array_map(fn (Application $a) => $a->id, $found))->pluck('application_id')->all();
        foreach ($found as $roll => $application) {
            if (in_array($application->id, $decided, true)) {
                $unknown[] = ['roll_no' => $roll, 'reason' => 'Already has a published decision in this stage. Change it on the stage instead.'];
                unset($found[$roll]);
            }
        }
        $report = $this->pipeline->writeDrafts($postingRound, array_map(fn (Application $a) => [
            'application' => $a,
            'result' => 'selected',
            'is_addendum' => true,
            'remark' => $validated['remark'] ?? 'Addendum',
        ], array_values($found)), $request->user());

        if ($report['written'] > 0) {
            $this->audit->log($request, 'round.addendum', $postingRound, null, [
                'posting_id' => $jobPosting->id,
                'roll_nos' => array_keys($found),
                'remark' => $validated['remark'] ?? null,
            ]);
        }

        return response()->json([
            'message' => "{$report['written']} addendum candidate(s) added as drafts. Publish the stage to notify them.",
            'errors' => array_merge($unknown, $report['skipped']),
        ]);
    }

    /**
     * Changes to PUBLISHED decisions (owner decision 2026-10-18, replacing Re-add and the On Hold tab's Move / Remove):
     * each is audited, and bringing back someone who was not selected tells the company, as Re-add did (spec Q4.5).
     *
     * @param  list<array{application: Application, roll_no: string, from: string, to: string}>  $changed
     */
    private function reportChangedDecisions(Request $request, JobPosting $jobPosting, PostingRound $postingRound, array $changed): void
    {
        foreach ($changed as $change) {
            $this->audit->log($request, 'round.result_change', $postingRound, ['application_id' => $change['application']->id, 'roll_no' => $change['roll_no'], 'result' => $change['from'], 'published' => true], [
                'application_id' => $change['application']->id,
                'roll_no' => $change['roll_no'],
                'result' => $change['to'],
                'published' => false,
            ]);

            if ($change['from'] === 'rejected' && in_array($change['to'], ['selected', 'waitlisted'], true)) {
                $student = $change['application']->studentProfile;
                $this->stakeholders->notifyCompany(
                    $jobPosting,
                    'Candidate re-added to your process',
                    sprintf('The CDC has re-added %s (%s) to %s for %s after they were earlier marked not selected.', $student->full_name, $student->roll_no, $postingRound->name, $jobPosting->title()),
                    ['New decision: '.\App\Services\PipelineService::RESULT_LABELS[$change['to']].'. The student is told when the CDC publishes the stage.'],
                    'warning'
                );
            }
        }
    }

    /**
     * Remove a DRAFT row. Published rows are never deleted.
     */
    public function destroyDraft(Request $request, JobPosting $jobPosting, PostingRound $postingRound, Application $application): JsonResponse
    {
        $this->assertRoundOf($jobPosting, $postingRound);

        $row = $postingRound->results()->where('application_id', $application->id)->first();

        if (! $row || $row->isPublished()) {
            return response()->json(['message' => 'Only draft results can be removed.'], 422);
        }

        $before = $row->only(['result', 'is_addendum', 'remark', 'attendance']);
        $row->delete();
        $this->audit->log($request, 'round.draft_remove', $postingRound, $before + ['application_id' => $application->id], null);

        return response()->json(['message' => 'Draft result removed.']);
    }

    /**
     * Placed-elsewhere protocol (spec B3 / Q3.7): end this application's process with "Selected elsewhere via CDC",
     * and by default tell the company, inviting replacement candidates.
     */
    public function removeFromProcess(Request $request, JobPosting $jobPosting, Application $application): JsonResponse
    {
        abort_if($application->job_posting_id !== $jobPosting->id, 404, 'Application not found.');

        $validated = $request->validate([
            'notify_company' => ['nullable', 'boolean'],
        ]);

        if (! $application->placed_elsewhere_flag) {
            return response()->json(['message' => 'Only applications flagged as placed elsewhere can be removed this way.'], 422);
        }
        if ($application->status !== 'applied') {
            return response()->json(['message' => 'This application is not live.'], 422);
        }

        if ($application->roundResults()->whereNotNull('published_at')->where('result', 'rejected')->exists()) {
            return response()->json(['message' => 'This application is already out of the process.'], 422);
        }

        // A published waitlist entry is where they currently stand: end it there (D84).
        $waitlistRow = $application->roundResults()->whereNotNull('published_at')->where('result', 'waitlisted')->first();

        $published = $application->roundResults()->whereNotNull('published_at')->pluck('posting_round_id')->all();
        $round = $waitlistRow
            ? $waitlistRow->postingRound
            : $jobPosting->rounds()->get()->first(fn (PostingRound $r) => ! in_array($r->id, $published, true));

        if (! $round) {
            return response()->json(['message' => 'Every stage of this application is already decided.'], 422);
        }

        $existing = $application->roundResults()->where('posting_round_id', $round->id)->first();

        $before = $existing?->only(['result', 'published_at', 'remark']);
        ApplicationRoundResult::query()->updateOrCreate(
            ['application_id' => $application->id, 'posting_round_id' => $round->id],
            ['result' => 'rejected', 'published_at' => now(), 'decided_by' => $request->user()->id, 'remark' => 'Selected elsewhere via CDC']
        );

        $student = $application->studentProfile;
        $this->audit->log($request, 'application.remove_placed_elsewhere', $application, $before, [
            'round' => $round->name,
            'result' => 'rejected',
            'remark' => 'Selected elsewhere via CDC',
            'notify_company' => (bool) ($validated['notify_company'] ?? true),
        ]);

        if ($validated['notify_company'] ?? true) {
            $this->stakeholders->notifyCompany(
                $jobPosting,
                'Candidate withdrawn from your process',
                sprintf('%s (%s) has been selected elsewhere through the CDC and is no longer part of your process for %s.', $student->full_name, $student->roll_no, $jobPosting->title()),
                ['If you need replacement candidates, open the job profile in the Company Portal and send a "Replacement request" proposal for the current stage.'],
                'warning'
            );
        }

        return response()->json(['message' => 'Removed from the process'.(($validated['notify_company'] ?? true) ? ' and the company has been notified.' : '.')]);
    }

    // ---------------------------------------------------------------------------------------------

    /**
     * @return list<array{roll_no: string, result: string}>
     */
    private function collectEntries(Request $request): array
    {
        if ($request->hasFile('file')) {
            $entries = [];
            foreach ($this->spreadsheets->rows($request->file('file')) as $cells) {
                $roll = strtoupper(trim($cells[0] ?? ''));
                if ($roll === '' || in_array(preg_replace('/[^A-Z]/', '', $roll), ['ROLLNO', 'ROLLNUMBER', 'EMAIL', 'EMAILID', 'EMAILADDRESS'], true)) {
                    continue;
                }
                $result = strtolower(trim($cells[1] ?? '')) ?: (string) $request->input('result', 'selected');
                if (! in_array($result, ['selected', 'rejected', 'waitlisted', 'pending'], true)) {
                    throw new \RuntimeException("Row for {$roll}: result must be selected, rejected, waitlisted or pending.");
                }
                $entries[] = ['roll_no' => $roll, 'result' => $result];
            }

            return $entries;
        }

        if ($request->has('roll_nos')) {
            $result = (string) $request->input('result');
            $entries = [];
            foreach ($request->input('roll_nos', []) as $roll) {
                $roll = strtoupper(trim((string) $roll));
                if ($roll !== '') {
                    $entries[] = ['roll_no' => $roll, 'result' => $result];
                }
            }

            return $entries;
        }

        return array_map(fn ($e) => [
            'roll_no' => strtoupper(trim($e['roll_no'])),
            'result' => $e['result'],
        ], $request->input('entries', []));
    }

    private function blocked(JobPosting $posting): ?JsonResponse
    {
        if ($posting->status === 'cancelled') {
            return response()->json(['message' => 'This job profile is cancelled.'], 422);
        }

        if ($posting->acceptsApplications()) {
            return response()->json(['message' => 'Applications are still open. Close applications (or wait for the deadline) before entering results.'], 422);
        }

        return null;
    }

    private function assertRoundOf(JobPosting $posting, PostingRound $round): void
    {
        abort_if($round->job_posting_id !== $posting->id, 404, 'Stage not found.');
    }
}
