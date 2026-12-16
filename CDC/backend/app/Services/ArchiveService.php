<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ApplicationRoundResult;
use App\Models\ArchiveExport;
use App\Models\CycleEnrollment;
use App\Models\EmailLog;
use App\Models\FileUpload;
use App\Models\JobPosting;
use App\Models\JobPostingSpoc;
use App\Models\Offer;
use App\Models\PlacementCycle;
use App\Models\User;
use App\Support\Ist;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Upgrade 4.12: archive and export. A ZIP of Excel sheets (and the kept upload originals) for one placement and/or
 * a date range. Nothing is ever deleted automatically: deleting a placement's data (purge) needs a downloaded archive
 * of that whole placement, the placement's name typed again, and a fresh database backup taken just before.
 * Student, company and user accounts are never deleted: they are not part of a placement.
 */
class ArchiveService
{
    public function __construct(
        private readonly ExportService $exports,
        private readonly ReportService $reports,
        private readonly DatabaseBackupService $backups,
    ) {
    }

    public function build(?PlacementCycle $cycle, ?string $from, ?string $to, User $by): ArchiveExport
    {
        // shortcut: built inside the request; if a full placement outgrows the server's request timeout, move this
        // to a queued job that marks the archive ready.
        set_time_limit(600);
        $start = $from ? Carbon::parse($from, Ist::TZ)->startOfDay()->utc() : null;
        $end = $to ? Carbon::parse($to, Ist::TZ)->endOfDay()->utc() : null;
        $postingIds = $cycle ? JobPosting::where('placement_cycle_id', $cycle->id)->pluck('id') : null;
        $inRange = fn (Builder $q, string $column) => $q
            ->when($start, fn ($q) => $q->where($column, '>=', $start))
            ->when($end, fn ($q) => $q->where($column, '<=', $end));

        $tmp = storage_path('app/private/tmp/archive-'.Str::uuid());
        File::ensureDirectoryExists($tmp.'/files', 0700);
        $contents = [];
        $sheet = function (string $file, string $title, array $headers, iterable $rows) use ($tmp, &$contents): void {
            $this->exports->saveTable("{$tmp}/{$file}.xlsx", $title, $headers, $rows, $title);
            $contents[] = "{$file}.xlsx";
        };
        $student = fn ($s) => [$s?->roll_no, $s?->full_name, $s?->programme, $s?->branch];
        $date = fn ($value) => $value ? Carbon::parse($value)->timezone(Ist::TZ)->format('Y-m-d H:i') : null;

        try {
            if ($cycle) {
                foreach (ReportService::REPORTS as $key => $label) {
                    $report = $this->reports->build($cycle, $key);
                    $sheet('report-'.$key, $report['title'], $report['headers'], $report['rows']);
                }
                $sheet('enrolled-students', 'Enrolled students', ['Roll No', 'Name', 'Programme', 'Branch', 'Status', 'Enrolled On (IST)'],
                    CycleEnrollment::with('studentProfile')->where('placement_cycle_id', $cycle->id)->get()
                        ->map(fn ($e) => [...$student($e->studentProfile), $e->status, $date($e->created_at)]));
                $sheet('spocs', 'SPOCs', ['Roll No', 'Name', 'Programme', 'Branch', 'Company', 'Job Profile', 'Assigned On (IST)'],
                    JobPostingSpoc::with(['scptMember.studentProfile', 'jobPosting.postable.company'])->whereIn('job_posting_id', $postingIds)->get()
                        ->map(fn ($s) => [...$student($s->scptMember?->studentProfile), $s->jobPosting?->company()?->name, $s->jobPosting?->title(), $date($s->created_at)]));
            }

            $applications = Application::with(['studentProfile', 'jobPosting.postable.company', 'jobPosting.placementCycle'])
                ->when($postingIds, fn ($q) => $q->whereIn('job_posting_id', $postingIds));
            $sheet('applications', 'Applications', ['Roll No', 'Name', 'Programme', 'Branch', 'Placement', 'Company', 'Job Profile', 'Status', 'Applied On (IST)'],
                $inRange($applications, 'applied_at')->orderBy('id')->get()
                    ->map(fn ($a) => [...$student($a->studentProfile), $a->jobPosting?->placementCycle?->name, $a->jobPosting?->company()?->name, $a->jobPosting?->title(), $a->status, $date($a->applied_at)]));

            $results = ApplicationRoundResult::with(['application.studentProfile', 'application.jobPosting.postable.company', 'postingRound'])
                ->when($postingIds, fn ($q) => $q->whereHas('application', fn ($a) => $a->whereIn('job_posting_id', $postingIds)));
            $sheet('stage-results', 'Stage results', ['Roll No', 'Name', 'Programme', 'Branch', 'Company', 'Job Profile', 'Stage', 'Attendance', 'Result', 'Published On (IST)'],
                $inRange($results, 'created_at')->orderBy('id')->get()
                    ->map(fn ($r) => [...$student($r->application?->studentProfile), $r->application?->jobPosting?->company()?->name, $r->application?->jobPosting?->title(), $r->postingRound?->name, $r->attendance, $r->result, $date($r->published_at)]));

            $offers = Offer::with(['studentProfile', 'company:id,name', 'jobPosting.postable', 'placementCycle:id,name'])
                ->when($cycle, fn ($q) => $q->where('placement_cycle_id', $cycle->id));
            $sheet('offers', 'Offers', ['Roll No', 'Name', 'Programme', 'Branch', 'Placement', 'Company', 'Job Profile', 'Offer Type', 'CTC (annual)', 'Stipend (monthly)', 'Currency', 'Announced On (IST)'],
                $inRange($offers, 'announced_at')->orderBy('id')->get()
                    ->map(fn ($o) => [...$student($o->studentProfile), $o->placementCycle?->name, $o->company?->name, $o->jobPosting?->title(), Offer::LABELS[$o->offer_type] ?? $o->offer_type, $o->ctc_annual, $o->stipend_monthly, $o->currency, $date($o->announced_at)]));

            $mails = EmailLog::query()->when($postingIds, fn ($q) => $q->whereIn('job_posting_id', $postingIds));
            $sheet('mail-log', 'Mail log', ['When (IST)', 'To', 'Subject', 'Sent by', 'Status'],
                $inRange($mails, 'created_at')->orderBy('id')->get()
                    ->map(fn ($m) => [$date($m->created_at), $m->recipient_email, $m->subject, $m->source ?? $m->template, $m->status]));

            $uploads = $this->uploadsQuery($cycle, $postingIds);
            $files = $inRange($uploads, 'created_at')->with('user:id,name')->orderBy('id')->get();
            $sheet('uploads', 'Uploaded files', ['File in this ZIP', 'Original name', 'Type', 'What for', 'Uploaded by', 'When (IST)'],
                $files->map(fn (FileUpload $u) => [$this->zipName($u), $u->original_name, $u->type, $u->purpose, $u->user?->name, $date($u->created_at)]));

            $name = 'archives/'.Str::uuid().'.zip';
            $path = Storage::disk('local')->path(config('cdc.archive.dir').'/'.basename($name));
            File::ensureDirectoryExists(dirname($path), 0700);
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException('The archive could not be created.');
            }
            foreach ($contents as $file) {
                $zip->addFile("{$tmp}/{$file}", $file);
            }
            foreach ($files as $upload) {
                $disk = Storage::disk($upload->original_disk);
                if ($disk->exists($upload->original_path)) {
                    $zip->addFile($disk->path($upload->original_path), $this->zipName($upload));
                    $contents[] = $this->zipName($upload);
                }
            }
            if (! $zip->close()) {
                throw new RuntimeException('The archive could not be written.');
            }
        } finally {
            File::deleteDirectory($tmp);
        }

        return ArchiveExport::create([
            'user_id' => $by->id,
            'placement_cycle_id' => $cycle?->id,
            'cycle_name' => $cycle?->name,
            'from_date' => $from,
            'to_date' => $to,
            'path' => config('cdc.archive.dir').'/'.basename($name),
            'size' => filesize($path),
            'sha256' => hash_file('sha256', $path),
            'contents' => $contents,
        ]);
    }

    /**
     * Delete one placement's data after its archive was downloaded. Refuses unless every guard holds; takes a fresh
     * database backup first and deletes nothing if that fails.
     *
     * @return array{backup: string, postings: int, applications: int, files: int}
     */
    public function purge(ArchiveExport $archive, string $confirmName): array
    {
        $cycle = $archive->placementCycle;
        $refusal = match (true) {
            $archive->purged_at !== null || $cycle === null => 'This placement\'s data has already been deleted.',
            ! $archive->isWholeCycle() => 'Only an archive of one whole placement (no date range) can delete data.',
            $archive->downloaded_at === null => 'Download this archive first. Data can be deleted only after a finished download.',
            $cycle->status !== 'closed' => 'Close the placement first. An open placement cannot be deleted.',
            trim($confirmName) !== $cycle->name => 'Type the placement\'s name exactly to confirm.',
            default => null,
        };
        if ($refusal) {
            throw new RuntimeException($refusal);
        }

        $backup = $this->backups->dump('before-purge-'.$cycle->name);

        $postingIds = JobPosting::where('placement_cycle_id', $cycle->id)->pluck('id');
        $counts = ['postings' => $postingIds->count(), 'applications' => Application::whereIn('job_posting_id', $postingIds)->count()];
        $uploads = $this->uploadsQuery($cycle, $postingIds)->get();

        // Cascades remove the placement's job profiles, applications, stages, results, offers, blocks, enrolments and
        // SCPT. Users, student profiles and companies have no link that cascades from a placement.
        DB::transaction(function () use ($cycle, $uploads, $archive, $backup): void {
            FileUpload::whereIn('id', $uploads->pluck('id'))->delete();
            $cycle->delete();
            $archive->update(['purged_at' => now(), 'backup_path' => $backup]);
        });
        foreach ($uploads as $upload) { // after the commit: the files are in the downloaded ZIP
            Storage::disk($upload->original_disk)->delete($upload->original_path);
            if ($upload->stored_disk && $upload->stored_path) {
                Storage::disk($upload->stored_disk)->delete($upload->stored_path);
            }
        }

        return ['backup' => $backup] + $counts + ['files' => $uploads->count()];
    }

    /** Uploads that belong to a placement: to the placement itself or one of its job profiles. */
    private function uploadsQuery(?PlacementCycle $cycle, $postingIds): Builder
    {
        return FileUpload::query()->when($cycle, fn ($q) => $q->where(fn ($w) => $w
            ->where(fn ($p) => $p->where('uploadable_type', (new JobPosting())->getMorphClass())->whereIn('uploadable_id', $postingIds))
            ->orWhere(fn ($p) => $p->where('uploadable_type', $cycle->getMorphClass())->where('uploadable_id', $cycle->id))));
    }

    private function zipName(FileUpload $upload): string
    {
        return 'files/'.$upload->id.'-'.(Str::slug(pathinfo($upload->original_name, PATHINFO_FILENAME)) ?: 'file')
            .'.'.strtolower(pathinfo($upload->original_path, PATHINFO_EXTENSION));
    }
}
