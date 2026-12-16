<?php

namespace App\Http\Controllers;

use App\Models\PlacementCycle;
use App\Services\AuditService;
use App\Services\CycleTrackerService;
use App\Services\ExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Support\Ist;

/**
 * Placement Tracker tab (owner request 2026-12-11): the recruitment stage of every company's job profile in one
 * placement. Read-only; the Excel download is audit-logged like the other reports.
 */
class AdminCycleTrackerController extends Controller
{
    public function __construct(
        private readonly CycleTrackerService $tracker,
        private readonly ExportService $exports,
        private readonly AuditService $audit,
    ) {
    }

    public function show(PlacementCycle $placementCycle): JsonResponse
    {
        return response()->json($this->tracker->build($placementCycle));
    }

    public function export(Request $request, PlacementCycle $placementCycle): StreamedResponse
    {
        $built = $this->tracker->build($placementCycle);
        $this->audit->log($request, 'report.download', $placementCycle, null, ['report' => 'tracker']);

        $date = fn ($value) => $value ? Date::parse($value)->timezone(Ist::TZ)->format('d M Y, h:i A') : '';
        $rows = array_map(fn (array $r) => [
            $r['company']['name'] ?? '',
            $r['title'],
            strtoupper($r['form_type']),
            $r['offer_label'],
            $r['stage_label'],
            implode(' → ', array_map(fn ($s) => $s['name'].' ('.$s['status'].')', $r['rounds'])),
            $r['applied_count'],
            $r['shortlisted_count'] ?? '',
            $r['offers_count'],
            $r['visit_date'] ?? '',
            $date($r['application_deadline']),
            $date($r['last_activity_at']),
        ], $built['rows']);

        return $this->exports->tableWorkbook(
            'Tracker — '.$placementCycle->name,
            ['Company', 'Job profile', 'Form', 'Offer type', 'Current stage', 'Stages', 'Applicants', 'Shortlisted (latest stage)', 'Offers', 'Date of visit', 'Application deadline (IST)', 'Last activity (IST)'],
            $rows,
            Str::slug('tracker '.$placementCycle->name).'.xlsx',
            'Tracker'
        );
    }
}
