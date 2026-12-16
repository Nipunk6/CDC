<?php

namespace App\Http\Controllers;

use App\Models\ArchiveExport;
use App\Models\PlacementCycle;
use App\Services\ArchiveService;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Upgrade 4.12: Settings > Archive (super admins only, StaffPermissions SUPER rule `archives*`). */
class AdminArchiveController extends Controller
{
    public function __construct(private readonly ArchiveService $archives, private readonly AuditService $audit)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'archives' => ArchiveExport::with('user:id,name')->latest('id')->limit(100)->get()->map(fn (ArchiveExport $a) => [
                'id' => $a->id,
                'created_at' => $a->created_at,
                'created_by' => $a->user?->name,
                'placement_cycle_id' => $a->placement_cycle_id,
                'cycle_name' => $a->cycle_name,
                'from_date' => $a->from_date?->toDateString(),
                'to_date' => $a->to_date?->toDateString(),
                'size' => $a->size,
                'files' => count($a->contents ?? []),
                'downloaded_at' => $a->downloaded_at,
                'purged_at' => $a->purged_at,
                'can_purge' => $a->isWholeCycle() && $a->downloaded_at !== null && $a->purged_at === null
                    && $a->placementCycle?->status === 'closed',
            ]),
            'cycles' => PlacementCycle::orderByDesc('starts_on')->get(['id', 'name', 'status']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'placement_cycle_id' => ['nullable', 'integer', 'exists:placement_cycles,id', 'required_without_all:from,to'],
            'from' => ['nullable', 'date', 'required_with:to'],
            'to' => ['nullable', 'date', 'after_or_equal:from', 'required_with:from'],
        ], ['placement_cycle_id.required_without_all' => 'Choose a placement, a date range, or both.']);

        $cycle = isset($validated['placement_cycle_id']) ? PlacementCycle::find($validated['placement_cycle_id']) : null;
        $archive = $this->archives->build($cycle, $validated['from'] ?? null, $validated['to'] ?? null, $request->user());
        $this->audit->log($request, 'archive.create', $archive, null, $archive->only(['placement_cycle_id', 'cycle_name', 'from_date', 'to_date', 'size', 'sha256']));

        return response()->json(['message' => 'Archive ready. Download it to keep a copy.', 'archive_id' => $archive->id], 201);
    }

    /** Streams the ZIP; `downloaded_at` is set only when the whole file was sent. */
    public function download(Request $request, ArchiveExport $archiveExport): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($archiveExport->path), 404, 'The archive file is no longer stored.');
        $this->audit->log($request, 'archive.download', $archiveExport, null, ['sha256' => $archiveExport->sha256]);
        $name = 'cdc-archive-'.($archiveExport->cycle_name ? Str::slug($archiveExport->cycle_name) : 'all')
            .($archiveExport->from_date ? '-'.$archiveExport->from_date->toDateString().'-to-'.$archiveExport->to_date?->toDateString() : '').'.zip';

        return response()->streamDownload(function () use ($archiveExport): void {
            $sent = readfile(Storage::disk('local')->path($archiveExport->path));
            if ($sent === (int) $archiveExport->size && ! connection_aborted()) {
                $archiveExport->update(['downloaded_at' => now()]);
            }
        }, $name, ['Content-Type' => 'application/zip', 'Content-Length' => (string) $archiveExport->size]);
    }

    public function purge(Request $request, ArchiveExport $archiveExport): JsonResponse
    {
        $validated = $request->validate(['confirm_name' => ['required', 'string', 'max:255']]);
        $before = ['placement_cycle_id' => $archiveExport->placement_cycle_id, 'cycle_name' => $archiveExport->cycle_name];

        try {
            $result = $this->archives->purge($archiveExport, $validated['confirm_name']);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage().' Nothing was deleted.'], 422);
        }
        $this->audit->log($request, 'archive.purge', $archiveExport, $before, $result);

        return response()->json([
            'message' => sprintf('Deleted the data of %s: %d job profile(s), %d application(s), %d file(s). A database backup was taken first.',
                $before['cycle_name'], $result['postings'], $result['applications'], $result['files']),
        ] + $result);
    }
}
