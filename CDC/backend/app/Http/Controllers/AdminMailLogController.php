<?php

namespace App\Http\Controllers;

use App\Models\EmailLog;
use App\Support\Like;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Support\Ist;

/**
 * Upgrade 2.5: the Mail Log, every email the portal sent or tried to send (MailDispatchService writes each row).
 * Super admins only (StaffPermissions SUPER rule `mail-logs*`, enforced by the `staff` middleware).
 */
class AdminMailLogController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:queued,sent,failed'],
            'source' => ['nullable', 'string', 'max:120'],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = EmailLog::query()->latest('id');
        if ($validated['status'] ?? null) {
            $query->where('status', $validated['status']);
        }
        if ($validated['source'] ?? null) {
            $query->where('source', $validated['source']);
        }
        if (filled($validated['q'] ?? null)) {
            // Recipient (To, CC or BCC) or subject.
            Like::whereContains($query, ['recipient_email', 'subject', 'cc', 'bcc'], trim($validated['q']));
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
            'mail_logs' => collect($page->items())->map(fn (EmailLog $row) => [
                'id' => $row->id,
                'created_at' => $row->created_at,
                'sent_at' => $row->sent_at,
                'scheduled_for' => $row->scheduled_for,
                'to' => $row->recipient_email,
                'cc' => $row->cc ?? [],
                'bcc' => $row->bcc ?? [],
                'subject' => $row->subject,
                'source' => $row->source ?? $row->template,
                'kind' => $row->kind,
                'status' => $row->status,
                'error' => $row->error_message,
            ])->all(),
            'sources' => EmailLog::query()->whereNotNull('source')->distinct()->orderBy('source')->pluck('source'),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }
}
