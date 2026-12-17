<?php

namespace App\Http\Controllers;

use App\Models\JobPosting;
use App\Models\StudentProfile;
use App\Services\EligibilityService;
use App\Services\SpocService;
use App\Support\PostingPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Support\Cdc;

class StudentPostingController extends Controller
{
    public const PER_PAGE = 20;

    public function __construct(private readonly EligibilityService $eligibility)
    {
    }

    /**
     * Every non-cancelled posting in the student's cycles that is open to their branch, with their own
     * eligibility (spec Q3.2; branch rule: owner decision 2026-10-01).
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['nullable', Cdc::in(Cdc::CYCLE_TYPES)],
            'eligibility' => ['nullable', 'in:eligible,ineligible'],
            'applied' => ['nullable', 'in:yes,no'],
            'status' => ['nullable', Cdc::in(Cdc::OPEN_CLOSED)],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $student = $this->student($request);

        $applications = $student->applications()->with('offer')->get()->keyBy('job_posting_id');

        $postings = $this->visibleQuery($student)
            ->with(['postable.company:id,name,logo_path,sector', 'placementCycle:id,name,type,status'])
            ->orderByDesc('floated_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (JobPosting $posting) => $this->shownTo($student, $posting, $applications->has($posting->id)));

        // Eligibility is computed per posting in PHP, so filtering and paging happen on the collection.
        $all = $postings->map(function (JobPosting $posting) use ($student, $applications) {
            return PostingPresenter::card($posting, $student->programme) + [
                'eligibility' => $this->eligibility->check($student, $posting),
                'application' => PostingPresenter::application($applications->get($posting->id), $student, $posting),
            ];
        });
        $items = $all->filter(function (array $item) use ($validated) {
            if (! empty($validated['type']) && $item['type'] !== $validated['type']) {
                return false;
            }
            if (! empty($validated['eligibility']) && $item['eligibility']['eligible'] !== ($validated['eligibility'] === 'eligible')) {
                return false;
            }
            $applied = $item['application'] !== null && $item['application']['status'] === 'applied';
            if (! empty($validated['applied']) && $applied !== ($validated['applied'] === 'yes')) {
                return false;
            }
            if (! empty($validated['status']) && $item['accepts_applications'] !== ($validated['status'] === 'open')) {
                return false;
            }
            $search = strtolower(trim((string) ($validated['search'] ?? '')));
            if ($search !== '' && ! str_contains(strtolower($item['title'].' '.$item['company']['name']), $search)) {
                return false;
            }

            return true;
        })->values();

        $page = (int) ($validated['page'] ?? 1);
        $paginator = new LengthAwarePaginator($items->forPage($page, self::PER_PAGE)->values(), $items->count(), self::PER_PAGE, $page);

        return response()->json([
            'postings' => $paginator->items(),
            'progress' => $this->progress($student, $postings, $all),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, JobPosting $jobPosting): JsonResponse
    {
        $student = $this->student($request);

        $application = $student->applications()->with('offer')->where('job_posting_id', $jobPosting->id)->first();

        if (! $this->visibleQuery($student)->whereKey($jobPosting->id)->exists() || ! $this->shownTo($student, $jobPosting, $application !== null)) {
            return response()->json(['message' => 'Job profile not found.'], 404);
        }

        $jobPosting->load(['postable.company:id,name,logo_path,sector,website', 'placementCycle:id,name,type,status', 'rounds', 'questions']);

        return response()->json([
            'posting' => PostingPresenter::card($jobPosting, $student->programme) + [
                'form_type' => $jobPosting->formType(),
                'form_data' => PostingPresenter::formData($jobPosting),
                'company_website' => $jobPosting->company()?->website,
                'rounds' => $jobPosting->rounds->map->only(['id', 'name', 'round_type', 'sort_order', 'scheduled_at', 'status', 'is_final'])->values(),
                'questions' => $jobPosting->questions->map->only(['id', 'question', 'help_text', 'qtype', 'options', 'required'])->values(),
                'documents' => $jobPosting->documents()->get(['id', 'title', 'file_size'])->map->only(['id', 'title', 'file_size'])->values(),
                'eligibility' => $this->eligibility->check($student, $jobPosting),
                'application' => PostingPresenter::application($application, $student, $jobPosting),
                'trail' => PostingPresenter::trail($jobPosting, $application),
                // SCPT SPOCs a student may contact (P10.2): name, roll number, phone, email. Never HR details.
                'spocs' => SpocService::studentFacing($jobPosting),
            ],
        ]);
    }

    /**
     * The student's own counts per placement they are enrolled in, for the line above the job board. Counts each job
     * profile once and uses only PUBLISHED round results, the same ones the student sees on the job page.
     *
     * @return list<array<string, mixed>>
     */
    private function progress(StudentProfile $student, $postings, $items): array
    {
        $applied = $student->applications()->where('status', 'applied')
            ->whereIn('job_posting_id', $postings->pluck('id'))
            ->with(['offer:id,application_id', 'jobPosting:id,placement_cycle_id', 'jobPosting.rounds:id,job_posting_id,round_type,sort_order',
                'roundResults' => fn ($q) => $q->whereNotNull('published_at')->select(['id', 'application_id', 'posting_round_id', 'result'])])
            ->get();
        $eligible = $items->filter(fn (array $item) => $item['eligibility']['eligible'] || ($item['application']['status'] ?? null) === 'applied');

        return $student->cycleEnrollments()->whereIn('status', ['active', 'suspended'])->with('placementCycle:id,name,type')->get()
            ->filter(fn ($enrolment) => $enrolment->placementCycle)
            ->map(function ($enrolment) use ($postings, $eligible, $applied) {
                $cycleId = $enrolment->placement_cycle_id;
                $inCycle = $postings->where('placement_cycle_id', $cycleId)->pluck('id')->all();
                $apps = $applied->filter(fn ($a) => $a->jobPosting?->placement_cycle_id === $cycleId);
                $count = fn (callable $test) => $apps->filter($test)->count();

                return [
                    'placement_cycle' => $enrolment->placementCycle->only(['id', 'name', 'type']),
                    'job_profiles' => count($inCycle),
                    'eligible' => $eligible->whereIn('id', $inCycle)->count(),
                    'applied' => $apps->count(),
                    'resume_shortlisted' => $count(fn ($a) => $this->cleared($a, self::RESUME_ROUNDS)),
                    'test_cleared' => $count(fn ($a) => $this->cleared($a, self::TEST_ROUNDS)),
                    'interview_reached' => $count(fn ($a) => $this->reached($a, self::INTERVIEW_ROUNDS)),
                    'offers' => $count(fn ($a) => $a->offer !== null),
                ];
            })->values()->all();
    }

    private const RESUME_ROUNDS = ['resume'];

    private const TEST_ROUNDS = ['online_test', 'aptitude_test', 'written_test', 'technical_test'];

    private const INTERVIEW_ROUNDS = ['technical_interview', 'hr_interview'];

    /** A published "selected" in a round of one of these types. */
    private function cleared($application, array $types): bool
    {
        $roundIds = $application->jobPosting->rounds->whereIn('round_type', $types)->pluck('id');

        return $application->roundResults->where('result', 'selected')->whereIn('posting_round_id', $roundIds)->isNotEmpty();
    }

    /** In a round of one of these types: a published result there, or selected in the round just before it. */
    private function reached($application, array $types): bool
    {
        $rounds = $application->jobPosting->rounds->sortBy('sort_order')->values();
        $results = $application->roundResults->keyBy('posting_round_id');
        foreach ($rounds as $i => $round) {
            if (! in_array($round->round_type, $types, true)) {
                continue;
            }
            $before = $i > 0 ? $results->get($rounds[$i - 1]->id) : null;
            if ($results->has($round->id) || $before?->result === 'selected') {
                return true;
            }
        }

        return false;
    }

    /**
     * Attached Documents (S6.4): a student who can see the job profile can download its PDFs.
     */
    public function document(Request $request, JobPosting $jobPosting, \App\Models\PostingDocument $postingDocument): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $student = $this->student($request);
        abort_if($postingDocument->job_posting_id !== $jobPosting->id, 404, 'Document not found.');
        $hasApplication = $student->applications()->where('job_posting_id', $jobPosting->id)->exists();
        abort_if(! $this->visibleQuery($student)->whereKey($jobPosting->id)->exists() || ! $this->shownTo($student, $jobPosting, $hasApplication), 404, 'Job profile not found.');

        return $postingDocument->stream();
    }

    /**
     * Postings floated into cycles the student is enrolled in (cancelled ones hidden). A suspended enrolment (S4.8)
     * keeps that placement's job profiles listed, but EligibilityService marks them ineligible with the reason, so
     * the student sees why Apply is unavailable.
     */
    private function visibleQuery(StudentProfile $student): Builder
    {
        $cycleIds = $student->cycleEnrollments()->whereIn('status', ['active', 'suspended'])->pluck('placement_cycle_id');

        return JobPosting::query()
            ->whereIn('placement_cycle_id', $cycleIds)
            ->where('status', '!=', 'cancelled')
            ->released();
    }

    /** A drive that leaves the student's branch out stays hidden — unless they already applied (branch rules can change later). */
    private function shownTo(StudentProfile $student, JobPosting $posting, bool $hasApplication): bool
    {
        return $hasApplication || $this->eligibility->offersBranch($student, $posting);
    }

    private function student(Request $request): StudentProfile
    {
        $student = $request->user()->studentProfileOrFail(['user', 'cycleEnrollments']);

        return $student;
    }
}
