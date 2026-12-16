<?php

namespace App\Http\Controllers;

use App\Models\JobPosting;
use App\Models\Offer;
use App\Models\ProgrammeBranch;
use App\Services\BlockingPolicy;
use App\Support\ProgrammeCatalogue;
use Illuminate\Http\JsonResponse;

class EligibilityCatalogueController extends Controller
{
    public function programmeBranches(): JsonResponse
    {
        $groups = ProgrammeBranch::query()
            ->where('is_custom', true)
            ->where('is_active', true)
            ->orderBy('programme_name')
            ->orderBy('branch_name')
            ->get(['programme_name', 'branch_name'])
            ->groupBy('programme_name')
            ->map(fn ($rows, $programme) => [
                'programme' => $programme,
                'branches' => $rows->pluck('branch_name')->values(),
            ])
            ->values();

        $branchStates = ProgrammeBranch::query()
            ->where('is_custom', false)
            ->orderBy('programme_name')
            ->orderBy('branch_name')
            ->get(['programme_name', 'branch_name', 'is_active'])
            ->groupBy('programme_name')
            ->map(fn ($rows, $programme) => [
                'programme' => $programme,
                'branches' => $rows->map(fn ($row) => [
                    'branch_name' => $row->branch_name,
                    'is_active' => $row->is_active,
                ])->values(),
            ])
            ->values();

        return response()->json([
            // The whole programme => branches catalogue (built-ins + active custom rows); screens show only this.
            'catalogue' => ProgrammeCatalogue::all(),
            'programme_branches' => $groups,
            'branch_states' => $branchStates,
        ]);
    }

    /**
     * GET /api/meta: rules and labels the screens display but must not decide (upgrade 1.2). Offer categories per
     * placement cycle type, what a selection under each category means, and the block-scope labels.
     */
    public function meta(BlockingPolicy $policy): JsonResponse
    {
        $categories = array_map(
            fn (array $types) => array_map(fn (string $type) => ['value' => $type, 'label' => Offer::LABELS[$type] ?? $type], $types),
            JobPosting::OFFER_CATEGORIES
        );
        $consequences = [];
        foreach (array_keys(Offer::LABELS) as $type) {
            $consequences[$type] = $policy->consequence($type);
        }

        return response()->json([
            'offer_categories' => $categories,
            'offer_consequences' => $consequences,
            'block_scope_labels' => BlockingPolicy::SCOPE_LABELS,
        ]);
    }
}
