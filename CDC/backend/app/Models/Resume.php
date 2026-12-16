<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Resume extends Model
{
    use HasFactory;

    public const MAX_SLOTS = 8;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'student_profile_id',
        'slot',
        'label',
        'file_path',
        'file_size',
        'status',
        'admin_remark',
        'reviewed_by',
        'reviewed_at',
        'archived_at',
    ];

    /**
     * The private storage path is never serialised.
     *
     * @var list<string>
     */
    protected $hidden = [
        'file_path',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'slot' => 'integer',
            'file_size' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * Locked = attached to an application still in progress (spec B5; owner decision 2026-10-18): applied, in a job
     * profile that is open or in process, and neither accepted (an offer) nor rejected (a published "not selected",
     * or shown as rejected because a block covers it). Once every such application is decided the slot can be
     * replaced; the version those applications used is archived, not overwritten.
     */
    public function isLocked(): bool
    {
        return $this->applications()
            ->where('status', 'applied')
            ->whereHas('jobPosting', fn ($q) => $q->whereIn('status', ['open', 'in_process']))
            ->whereDoesntHave('offer')
            ->whereDoesntHave('roundResults', fn ($q) => $q->whereNotNull('published_at')->where('result', 'rejected'))
            ->with(['jobPosting', 'studentProfile'])
            ->get()
            ->contains(fn (Application $application) => \App\Support\PostingPresenter::blockedReason($application) === null);
    }

    /**
     * No-login link for companies and exports (spec Q8.1).
     */
    public function signedUrl(int $days = 30): string
    {
        return URL::temporarySignedRoute('resumes.signed', now()->addDays($days), ['resume' => $this->id]);
    }

    /**
     * Short-lived variant for the admin preview through the Next.js PDF proxy.
     */
    public function previewUrl(int $minutes = 30): string
    {
        return URL::temporarySignedRoute('resumes.signed', now()->addMinutes($minutes), ['resume' => $this->id]);
    }

    /** The PDF shown inline in the browser, or a 404 message when the file is missing. */
    public function inlineResponse(): StreamedResponse|JsonResponse
    {
        if (! Storage::disk('local')->exists($this->file_path)) {
            return response()->json(['message' => 'The file is missing.'], 404);
        }

        return Storage::disk('local')->response($this->file_path, $this->downloadName(), [
            'Content-Type' => 'application/pdf',
        ], 'inline');
    }

    public function downloadName(): string
    {
        $roll = $this->studentProfile?->roll_no ?? 'resume';

        return sprintf('%s_%s.pdf', $roll, preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $this->label) ?: $this->slot);
    }
}
