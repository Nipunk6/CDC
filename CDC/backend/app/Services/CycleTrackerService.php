<?php

namespace App\Services;

use App\Models\JobPosting;
use App\Models\PlacementCycle;
use App\Models\PostingRound;
use Illuminate\Support\Carbon;

/**
 * The placement Tracker (owner request 2026-12-11): which recruitment stage every company's job profile in a placement
 * has reached. Read-only and derived entirely from the job profiles, their stages, applications and offers, so it can
 * never go out of date and needs no manual updating.
 */
class CycleTrackerService
{
    /** Stage keys in recruitment order, with their labels. */
    public const STAGES = [
        'scheduled' => 'Scheduled to open',
        'applications_open' => 'Applications open',
        'applications_closed' => 'Applications closed',
        'in_selection' => 'Selection in progress',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    /**
     * @return array{summary: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    public function build(PlacementCycle $cycle): array
    {
        $postings = JobPosting::query()
            ->where('placement_cycle_id', $cycle->id)
            ->with([
                'postable.company:id,name,logo_path',
                'placementCycle:id,status',
                'rounds' => fn ($q) => $q->orderBy('sort_order')
                    ->withCount(['results as shortlisted_count' => fn ($r) => $r->whereNotNull('published_at')->where('result', 'selected')])
                    ->withMax('results as last_published_at', 'published_at'),
            ])
            ->withCount([
                'applications as applied_count' => fn ($q) => $q->where('status', 'applied'),
                'offers as offers_count',
            ])
            ->get();

        $rows = $postings->map(fn (JobPosting $posting) => $this->row($posting))
            ->sortBy([
                fn ($a, $b) => strcasecmp((string) ($a['company']['name'] ?? ''), (string) ($b['company']['name'] ?? '')),
                fn ($a, $b) => strcasecmp($a['title'], $b['title']),
            ])
            ->values();

        $byStage = [];
        foreach (array_keys(self::STAGES) as $key) {
            $byStage[$key] = $rows->where('stage', $key)->count();
        }

        return [
            'summary' => [
                'companies' => $rows->pluck('company.id')->filter()->unique()->count(),
                'job_profiles' => $rows->count(),
                'applications' => $rows->sum('applied_count'),
                'offers' => $rows->sum('offers_count'),
                'by_stage' => $byStage,
            ],
            'stages' => collect(self::STAGES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all(),
            'rows' => $rows->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function row(JobPosting $posting): array
    {
        $company = $posting->company();
        $rounds = $posting->rounds;
        $stage = $this->stage($posting, $rounds);

        // The stage the selection is at: the first one not completed (all completed = the last one).
        $currentIndex = $rounds->search(fn (PostingRound $r) => $r->status !== 'completed');
        $currentIndex = $currentIndex === false ? $rounds->count() - 1 : $currentIndex;
        $current = $rounds->get($currentIndex);
        // Shortlisted so far = published "selected" in the latest completed stage.
        $lastCompleted = $rounds->filter(fn (PostingRound $r) => $r->status === 'completed')->last();

        $activity = collect([$posting->updated_at, $posting->floated_at])
            ->merge($rounds->pluck('updated_at'))
            ->merge($rounds->pluck('last_published_at')->filter()->map(fn ($v) => Carbon::parse($v)))
            ->filter()
            ->max();

        return [
            'id' => $posting->id,
            'company' => $company ? ['id' => $company->id, 'name' => $company->name, 'logo_url' => $company->logo_url] : null,
            'title' => $posting->title(),
            'form_type' => $posting->formType(),
            'offer_label' => \App\Models\Offer::LABELS[$posting->offerType()] ?? $posting->offerType(),
            'stage' => $stage,
            'stage_label' => $this->stageLabel($stage, $current, $currentIndex, $rounds->count()),
            'rounds' => $rounds->map(fn (PostingRound $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'status' => $r->status,
                'is_final' => (bool) $r->is_final,
                'scheduled_at' => $r->scheduled_at,
                'shortlisted' => (int) $r->shortlisted_count,
            ])->values()->all(),
            'current_round' => $stage === 'in_selection' && $current ? ['name' => $current->name, 'position' => $currentIndex + 1, 'total' => $rounds->count()] : null,
            'applied_count' => (int) $posting->applied_count,
            'shortlisted_count' => $lastCompleted ? (int) $lastCompleted->shortlisted_count : null,
            'offers_count' => (int) $posting->offers_count,
            'scheduled_open_at' => $posting->scheduled_open_at,
            'floated_at' => $posting->floated_at,
            'application_deadline' => $posting->application_deadline,
            'visit_date' => $posting->visit_date?->toDateString(),
            'last_activity_at' => $activity?->toIso8601String(),
        ];
    }

    /** @param  \Illuminate\Support\Collection<int, PostingRound>  $rounds */
    private function stage(JobPosting $posting, $rounds): string
    {
        if ($posting->status === 'cancelled') {
            return 'cancelled';
        }
        if ($posting->status === 'completed') {
            return 'completed';
        }
        if ($posting->isScheduled()) {
            return 'scheduled';
        }
        if ($posting->acceptsApplications()) {
            return 'applications_open';
        }
        // Applications are closed (by hand, by the deadline or because the placement closed). Selection has begun once a
        // stage is published or has results published.
        $started = $rounds->contains(fn (PostingRound $r) => $r->status === 'completed' || $r->last_published_at !== null);

        return $started ? 'in_selection' : 'applications_closed';
    }

    private function stageLabel(string $stage, ?PostingRound $current, int $index, int $total): string
    {
        if ($stage === 'in_selection' && $current) {
            return sprintf('%s (stage %d of %d)', $current->name, $index + 1, $total);
        }

        return self::STAGES[$stage];
    }
}
