<?php

namespace App\Http\Controllers;

use App\Models\FileUpload;
use App\Services\AuditService;
use App\Support\Like;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Support\Ist;

/**
 * Upgrade 2.7: the Upload Log. Every uploaded file (FileUploadService writes each row): who, when, what type, what
 * for, and the kept original to download. Super admins only (StaffPermissions SUPER rule `uploads*`); every download
 * is audited because the files hold student data.
 */
class AdminUploadLogController extends Controller
{
    public const PER_PAGE = 50;

    public function __construct(private readonly AuditService $audit)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $types = config('cdc.uploads.types');
        $validated = $request->validate([
            'type' => ['nullable', 'string', 'in:'.implode(',', array_keys($types))],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = FileUpload::query()->with('user:id,name,email,role')->latest('id');
        if ($validated['type'] ?? null) {
            $query->where('type', $validated['type']);
        }
        if (filled($validated['q'] ?? null)) {
            // File name, purpose, or the uploader's name or email.
            $term = trim($validated['q']);
            $query->where(fn (Builder $q) => Like::whereContains($q, ['original_name', 'purpose'], $term)
                ->orWhereHas('user', fn (Builder $u) => Like::whereContains($u, ['name', 'email'], $term)));
        }
        // Dates picked by admins are Indian dates.
        if ($validated['from'] ?? null) {
            $query->where('created_at', '>=', Carbon::parse($validated['from'], Ist::TZ)->startOfDay()->utc());
        }
        if ($validated['to'] ?? null) {
            $query->where('created_at', '<=', Carbon::parse($validated['to'], Ist::TZ)->endOfDay()->utc());
        }

        $page = $query->paginate(self::PER_PAGE);

        return response()->json([
            'uploads' => collect($page->items())->map(fn (FileUpload $row) => [
                'id' => $row->id,
                'created_at' => $row->created_at,
                'type' => $row->type,
                'type_label' => $types[$row->type]['label'] ?? $row->type,
                'purpose' => $row->purpose,
                'original_name' => $row->original_name,
                'mime' => $row->mime,
                'size' => $row->size,
                'uploaded_by' => $row->user ? $row->user->only(['id', 'name', 'email', 'role']) : null,
            ])->all(),
            'types' => collect($types)->map(fn (array $t, string $key) => ['value' => $key, 'label' => $t['label']])->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /** The kept original, under the name it was uploaded with. */
    public function download(Request $request, FileUpload $fileUpload): StreamedResponse
    {
        $disk = Storage::disk($fileUpload->original_disk);
        abort_unless($disk->exists($fileUpload->original_path), 404, 'The original file is no longer stored.');
        $this->audit->log($request, 'upload_log.download', $fileUpload, null, $fileUpload->only(['type', 'original_name', 'purpose']));

        return $disk->download($fileUpload->original_path, $fileUpload->original_name);
    }
}
