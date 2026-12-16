<?php

namespace App\Services;

use App\Models\JobPosting;
use App\Models\PostingRound;

/**
 * Upgrade 4.11: the matching check for a list of students uploaded against a job profile's stage (admin stage
 * results and attendance, company decision sheets and roll lists). It compares the list with the stage's pool (the
 * students who passed the previous stage, or every applicant at the first stage) and with the students' records,
 * and reports, before anything is saved:
 *   - added_since_previous: applicants who were not in the previous stage's list but are in this file;
 *   - unknown: roll numbers / emails that are not applicants of this job profile (or are invalid);
 *   - duplicates: the same student listed more than once;
 *   - mismatches: a Name or Branch column that does not match the student's record.
 */
class UploadMatchService
{
    private const ROLL_HEADERS = ['rollno', 'rollnumber', 'institutorollnumber', 'admissionno', 'admissionnumber', 'email', 'emailid', 'emailaddress'];

    private const COLUMNS = [
        'name' => ['name', 'fullname', 'studentname', 'candidatename', 'nameofthestudent'],
        'branch' => ['branch', 'department', 'discipline'],
    ];

    private const RECORD = ['name' => 'full_name', 'branch' => 'branch'];

    public function __construct(private readonly PipelineService $pipeline)
    {
    }

    /**
     * @param  array<int, list<mixed>>  $sheet  the uploaded sheet's rows (row number => cells); [] for a pasted list
     * @param  list<string>  $rolls  the pasted roll numbers / emails when there is no sheet
     * @return array{rows: int, matched: int, clean: bool, added_since_previous: list<array>, unknown: list<array>, duplicates: list<array>, mismatches: list<array>}
     */
    public function report(JobPosting $posting, PostingRound $round, array $sheet = [], array $rolls = [], bool $forCompany = false): array
    {
        $lines = $sheet !== [] ? $this->lines($sheet) : array_map(fn ($r) => ['row' => null, 'roll_no' => (string) $r], $rolls);

        [$lines, $emailErrors] = $this->pipeline->resolveEmails($posting, array_values(array_filter(
            array_map(fn ($l) => ['roll_no' => trim((string) $l['roll_no'])] + $l, $lines),
            fn ($l) => $l['roll_no'] !== ''
        )));

        $first = [];
        $duplicates = [];
        foreach ($lines as $line) {
            $roll = strtoupper($line['roll_no']);
            if (isset($first[$roll])) {
                $duplicates[] = ['roll_no' => $roll, 'row' => $line['row'], 'first_row' => $first[$roll]['row']];

                continue;
            }
            $first[$roll] = $line;
        }

        [$found, $unknown] = $this->pipeline->resolveApplicants($posting, array_keys($first), $forCompany);
        $pool = $this->pipeline->pool($round)->pluck('id')->flip();

        $added = [];
        $mismatches = [];
        foreach ($found as $roll => $application) {
            $line = $first[$roll];
            if (! $pool->has($application->id)) {
                // A company sees only its current stage's students, so it gets no name for the others.
                $added[] = ['roll_no' => $roll, 'row' => $line['row'], 'name' => $forCompany ? null : $application->studentProfile?->full_name];
            }
            if ($forCompany && ! $pool->has($application->id)) {
                continue; // never show a company the record of a student outside its stage
            }
            foreach (self::RECORD as $field => $column) {
                $given = trim((string) ($line[$field] ?? ''));
                $record = (string) $application->studentProfile?->{$column};
                if ($given !== '' && self::normalise($given) !== self::normalise($record)) {
                    $mismatches[] = ['roll_no' => $roll, 'row' => $line['row'], 'field' => $field, 'in_file' => $given, 'on_record' => $record];
                }
            }
        }
        $unknown = array_merge(
            array_map(fn ($u) => $u + ['row' => null], $emailErrors),
            array_map(fn ($u) => $u + ['row' => $first[$u['roll_no']]['row'] ?? null], $unknown),
        );

        return [
            'rows' => count($first) + count($emailErrors),
            'matched' => count($found) - count($added),
            'clean' => $added === [] && $unknown === [] && $duplicates === [] && $mismatches === [],
            'added_since_previous' => $added,
            'unknown' => $unknown,
            'duplicates' => $duplicates,
            'mismatches' => $mismatches,
        ];
    }

    /**
     * The sheet's student lines: the roll column (by its header, else the first column) and any Name / Branch column.
     *
     * @return list<array{row: int, roll_no: string, name?: string, branch?: string}>
     */
    private function lines(array $sheet): array
    {
        $header = null;
        $columns = ['roll_no' => 0];
        foreach (array_slice($sheet, 0, 10, true) as $number => $cells) {
            $keys = array_map(fn ($c) => preg_replace('/[^a-z]/', '', strtolower((string) $c)), $cells);
            $roll = array_search(true, array_map(fn ($k) => in_array($k, self::ROLL_HEADERS, true), $keys), true);
            if ($roll !== false) {
                $header = $number;
                $columns = ['roll_no' => $roll];
                foreach (self::COLUMNS as $field => $aliases) {
                    $index = array_search(true, array_map(fn ($k) => in_array($k, $aliases, true), $keys), true);
                    if ($index !== false) {
                        $columns[$field] = $index;
                    }
                }
                break;
            }
        }

        $lines = [];
        foreach ($sheet as $number => $cells) {
            if ($header !== null && $number <= $header) {
                continue;
            }
            $line = ['row' => $number];
            foreach ($columns as $field => $index) {
                $line[$field] = trim((string) ($cells[$index] ?? ''));
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /** Compare text the way people mean it: case, spaces, dots and "&" / "and" do not matter. */
    private static function normalise(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', str_replace('&', 'and', strtolower($value)));
    }
}
