<?php

namespace App\Http\Controllers;

use App\Mail\CompanyFormSubmissionConfirmationMail;
use App\Mail\EditAccessRequestedMail;
use App\Mail\FormSubmittedMail;
use App\Models\FormStatusHistory;
use App\Models\Inf;
use App\Models\Jnf;
use App\Models\PortalNotification;
use App\Support\FrontendUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * A company's JNFs and INFs: one set of actions, with the real differences (columns, pay fields, form_data keys)
 * in KINDS. CompanyJnfController and CompanyInfController pick the kind and keep the route-bound signatures.
 */
abstract class CompanyFormController extends Controller
{
    /** 'jnf' or 'inf'. */
    protected const KIND = '';

    private const KINDS = [
        'jnf' => [
            'model' => Jnf::class,
            'title' => 'job_title',
            'description' => 'job_description',
            'location' => 'job_location',
            'pay' => [
                'ctc_min' => ['nullable', 'integer', 'min:0'],
                'ctc_max' => ['nullable', 'integer', 'min:0', 'gte:ctc_min'],
            ],
            'titleKey' => 'jobTitle',
            'descriptionKey' => 'jobDescription',
            'locationKey' => 'jobLocation',
            'designationKey' => 'jobDesignation',
            'article' => 'a',
        ],
        'inf' => [
            'model' => Inf::class,
            'title' => 'internship_title',
            'description' => 'internship_description',
            'location' => 'internship_location',
            'pay' => [
                'stipend' => ['nullable', 'integer', 'min:0'],
                'internship_duration_weeks' => ['nullable', 'integer', 'min:1'],
            ],
            'titleKey' => 'internshipTitle',
            'descriptionKey' => 'internshipDescription',
            'locationKey' => 'internshipLocation',
            'designationKey' => 'internshipDesignation',
            'article' => 'an',
        ],
    ];

    private function kind(string $key): mixed
    {
        return self::KINDS[static::KIND][$key];
    }

    /** "JNF" or "INF", as every message and mail names the form. */
    private function label(): string
    {
        return strtoupper(static::KIND);
    }

    public function index(Request $request): JsonResponse
    {
        $company = $request->user()?->company;

        if (! $company) {
            return response()->json(['message' => 'Company profile not found.'], 404);
        }

        $items = $company->{static::KIND.'s'}()
            ->select(['id', $this->kind('title'), 'status', 'updated_at', 'created_at', 'company_id', 'edit_access_requested_at', 'form_data'])
            ->with(['statusHistories:id,form_id,form_type,new_status'])
            ->latest()
            ->get();

        $items->each(function (Model $item): void {
            $this->applyCompanyVisibleStatus($item);
            $item->unsetRelation('statusHistories');

            $batch = 'Unknown Batch';
            if (is_array($item->form_data) && isset($item->form_data['graduatingBatch'])) {
                $batch = $item->form_data['graduatingBatch'];
            } elseif (is_array($item->form_data) && isset($item->form_data['eligibility']) && is_array($item->form_data['eligibility']) && count($item->form_data['eligibility']) > 0) {
                $batch = (string)($item->form_data['eligibility'][0]['batch'] ?? 'Unknown Batch');
            }
            $item->graduating_batch = $batch;
            unset($item->form_data);
        });

        return response()->json([static::KIND.'s' => $items]);
    }

    protected function showForm(Request $request, Model $form): JsonResponse
    {
        $company = $request->user()?->company;

        if (! $company || $form->company_id !== $company->id) {
            return $this->notFound();
        }

        $this->hydrateLegacyFormDataIfMissing($form);
        $form->refresh();
        $form->loadMissing('company:id,name,logo_path');

        $statusHistory = $form->statusHistories()->latest()->get();
        $this->applyCompanyVisibleStatus($form, $statusHistory);

        return response()->json([
            static::KIND => $form,
            'status_history' => $statusHistory,
        ]);
    }

    protected function storeForm(FormRequest $request): JsonResponse
    {
        $company = $request->user()?->company;

        if (! $company) {
            return response()->json(['message' => 'Company profile not found.'], 404);
        }

        $status = $request->input('status') ?? 'draft'; // F-040: an explicit null/blank status means the default
        $validated = $this->companyInput($request);

        if ($invalid = $this->joiningMonthError($validated)) {
            return $invalid;
        }

        $data = array_merge($validated, [
            'company_id' => $company->id,
            'status' => $status,
        ]);

        $form = $this->kind('model')::create($data);

        $this->logStatus($request, $form, null, $status, $status === 'draft' ? 'Auto-saved draft created.' : 'Form created.');

        if ($status === 'submitted') {
            $this->sendSubmissionEmailAndNotify($request, $form);
        }

        return response()->json([
            'message' => $status === 'draft' ? $this->label().' draft saved.' : $this->label().' created successfully.',
            static::KIND => $form,
        ], 201);
    }

    protected function updateForm(FormRequest $request, Model $form): JsonResponse
    {
        $company = $request->user()?->company;

        if (! $company || $form->company_id !== $company->id) {
            return $this->notFound();
        }

        if (! in_array((string) $form->status, ['draft', 'under_review'], true)) {
            return $this->notEditable();
        }

        $oldStatus = (string) $form->status;
        $newStatus = (string) ($request->input('status') ?? $oldStatus); // F-040: null/blank keeps the current status
        $validated = $this->companyInput($request);

        if ($invalid = $this->joiningMonthError($validated)) {
            return $invalid;
        }

        $payload = array_merge($validated, ['status' => $newStatus]);

        // Clear edit access request when form is resubmitted
        if ($newStatus === 'submitted') {
            $payload['edit_access_requested_at'] = null;
            $payload['edit_access_requested_reason'] = null;
        }

        $form->fill($payload);
        $hasFormChanges = $form->isDirty(array_keys($validated));
        $form->update($payload);

        if ($oldStatus !== $newStatus || $hasFormChanges) {
            $remarks = $oldStatus !== $newStatus
                ? ($hasFormChanges ? 'Form updated by company and status changed.' : 'Status updated by company.')
                : 'Form updated by company.';

            $this->logStatus($request, $form, $oldStatus, $newStatus, $remarks);
        }

        if ($oldStatus !== 'submitted' && $newStatus === 'submitted') {
            $this->sendSubmissionEmailAndNotify($request, $form);
        }

        return response()->json([
            'message' => $newStatus === 'draft' ? $this->label().' draft auto-saved.' : $this->label().' updated successfully.',
            static::KIND => $form->fresh(),
        ]);
    }

    protected function destroyForm(Request $request, Model $form): JsonResponse
    {
        $company = $request->user()?->company;

        if (! $company || $form->company_id !== $company->id) {
            return $this->notFound();
        }

        $deletableStatuses = ['draft', 'submitted', 'under_review', 'accepted', 'rejected'];
        $isDraft = (string) $form->status === 'draft';
        $isUnfloatedForm = in_array((string) $form->status, $deletableStatuses, true) && ! $form->isFloated();

        if (! $isDraft && ! $isUnfloatedForm) {
            return response()->json([
                'message' => 'This '.$this->label().' has been opened for applications and cannot be deleted.',
            ], 422);
        }

        $form->delete();

        return response()->json(['message' => $this->label().' deleted successfully.']);
    }

    public function autosave(Request $request): JsonResponse
    {
        $company = $request->user()?->company;

        if (! $company) {
            return response()->json(['message' => 'Company profile not found.'], 404);
        }

        $validated = $request->validate([
            // SEC-022: no `exists` rule — an unknown id and another company's id both get "JNF/INF not found." below.
            'id' => ['nullable', 'integer'],
            $this->kind('title') => ['required', 'string', 'max:255'],
            $this->kind('description') => ['required', 'string', 'max:5000'],
            $this->kind('location') => ['nullable', 'string', 'max:255'],
            ...$this->kind('pay'),
            'vacancies' => ['nullable', 'integer', 'min:1'],
            'application_deadline' => ['nullable', 'date'],
            'form_data' => ['nullable', 'string'],
        ]);

        $id = $validated['id'] ?? null;
        unset($validated['id']);

        // Parse form_data if it's a JSON string
        if (isset($validated['form_data']) && is_string($validated['form_data'])) {
            $validated['form_data'] = \App\Models\JobPosting::withoutAdminOnlyKeys(json_decode($validated['form_data'], true) ?: null); // fix M2
        }

        if ($id !== null) {
            $form = $this->kind('model')::where('id', $id)->where('company_id', $company->id)->first();

            if (! $form) {
                return $this->notFound();
            }

            if (! in_array((string) $form->status, ['draft', 'under_review'], true)) {
                return $this->notEditable();
            }

            $preservedStatus = (string) $form->status;
            $form->update(array_merge($validated, ['status' => $preservedStatus]));

            return response()->json([
                'message' => $preservedStatus === 'draft' ? $this->label().' draft auto-saved.' : $this->label().' auto-saved.',
                static::KIND => $form->fresh(),
            ]);
        }

        $form = $this->kind('model')::create(array_merge($validated, [
            'company_id' => $company->id,
            'status' => 'draft',
        ]));

        $this->logStatus($request, $form, null, 'draft', 'Auto-saved draft created.');

        return response()->json([
            'message' => $this->label().' draft auto-saved.',
            static::KIND => $form,
        ], 201);
    }

    protected function duplicateForm(Request $request, Model $form): JsonResponse
    {
        $company = $request->user()?->company;

        if (! $company || $form->company_id !== $company->id) {
            return $this->notFound();
        }

        // Create a copy with "Copy of" prefix
        $formData = $form->form_data;
        if ($formData) {
            if (is_string($formData)) {
                $formData = json_decode($formData, true);
            }
            if (is_array($formData)) {
                // Update title in form_data
                $formData[$this->kind('titleKey')] = $formData[$this->kind('titleKey')] ?? $form->{$this->kind('title')};

                // Clear graduating batch
                $formData['graduatingBatch'] = '';
                if (isset($formData['eligibility']) && is_array($formData['eligibility'])) {
                    foreach ($formData['eligibility'] as $k => $prog) {
                        $formData['eligibility'][$k]['graduatingBatch'] = '';
                        $formData['eligibility'][$k]['graduatingBatches'] = [];
                    }
                }

                // Reset declarations to false
                $formData['declarations'] = [
                    'aipc' => false,
                    'shortlistCriteria' => false,
                    'infoVerified' => false,
                    'consentLogo' => false,
                    'confirmAccuracy' => false,
                    'resultsViaCdc' => false,
                ];

                // Reset signatory to empty
                $formData['signatory'] = [
                    'name' => '',
                    'designation' => '',
                    'date' => '',
                ];
            }
        }

        $copied = ['company_id' => $company->id];
        foreach ([$this->kind('title'), $this->kind('description'), $this->kind('location'), ...array_keys($this->kind('pay')), 'vacancies', 'application_deadline'] as $column) {
            $copied[$column] = $form->{$column};
        }

        $newForm = $this->kind('model')::create($copied + [
            'form_data' => $formData,
            'status' => 'draft',
        ]);

        $this->logStatus($request, $newForm, null, 'draft', 'Duplicated from '.$this->label().' #'.$form->id);

        return response()->json([
            'message' => $this->label().' duplicated successfully.',
            'id' => $newForm->id,
            static::KIND => $newForm,
        ], 201);
    }

    protected function requestEditAccessForm(Request $request, Model $form): JsonResponse
    {
        $company = $request->user()?->company;

        if (! $company || $form->company_id !== $company->id) {
            return $this->notFound();
        }

        if ($form->status !== 'submitted') {
            return response()->json(['message' => 'Edit access can only be requested for submitted '.$this->label().'s.'], 422);
        }

        if ($form->edit_access_requested_at !== null) {
            return response()->json(['message' => 'Edit access has already been requested for this '.$this->label().'.'], 409);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $form->update([
            'edit_access_requested_at' => now(),
            'edit_access_requested_reason' => trim($validated['reason']),
        ]);

        $this->logStatus($request, $form, 'submitted', 'submitted', 'Edit access requested: '.trim($validated['reason']));

        $this->sendEditAccessRequestEmailAndNotify($form, $company->name, trim($validated['reason']));

        return response()->json([
            'message' => 'Edit access request submitted successfully.',
            static::KIND => $form->fresh(),
        ]);
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['message' => $this->label().' not found.'], 404);
    }

    private function notEditable(): JsonResponse
    {
        return response()->json([
            'message' => 'This '.$this->label().' cannot be edited in its current status.',
        ], 422);
    }

    /** The validated input a company may write: never admin remarks, never admin-only eligibility keys. */
    private function companyInput(FormRequest $request): array
    {
        $validated = $request->validated();
        unset($validated['admin_remarks']); // companies never write admin remarks

        if (isset($validated['form_data']) && is_string($validated['form_data'])) {
            $decoded = json_decode($validated['form_data'], true);
            $validated['form_data'] = \App\Models\JobPosting::withoutAdminOnlyKeys(is_array($decoded) ? $decoded : null); // companies never set admin-only eligibility keys (fix M2)
        }

        return $validated;
    }

    /** A 422 when form_data names a joining month that is not in the future. */
    private function joiningMonthError(array $validated): ?JsonResponse
    {
        if (isset($validated['form_data']['joiningMonth']) && !empty($validated['form_data']['joiningMonth'])) {
            $joiningMonth = $validated['form_data']['joiningMonth'];
            // joiningMonth is in YYYY-MM format, ensure it's after current month
            $currentDate = new \DateTime();
            $joiningDate = new \DateTime($joiningMonth . '-01');
            if ($joiningDate <= $currentDate) {
                return response()->json([
                    'message' => 'Date of joining must be in the future.',
                    'errors' => ['joiningMonth' => ['Date of joining must be a future date.']],
                ], 422);
            }
        }

        return null;
    }

    private function logStatus(Request $request, Model $form, ?string $old, string $new, string $remarks): void
    {
        FormStatusHistory::create([
            'form_type' => $this->kind('model'),
            'form_id' => $form->id,
            'old_status' => $old,
            'new_status' => $new,
            'changed_by' => $request->user()?->id,
            'remarks' => $remarks,
        ]);
    }

    private function sendEditAccessRequestEmailAndNotify(Model $form, string $companyName, string $reason): void
    {
        // Only the admins who review forms (super admins and staff with JNF & INF reviews: verify).
        $admins = app(\App\Services\StaffAccessService::class)->recipients('form_reviews', 'verify');
        $reviewUrl = FrontendUrl::base() . '/admin/'.static::KIND.'s/' . $form->id;
        $title = $form->{$this->kind('title')};

        foreach ($admins as $admin) {
            app(\App\Services\MailDispatchService::class)->send($admin, new EditAccessRequestedMail(
                $this->label(),
                $companyName,
                $title,
                $reason,
                $reviewUrl
            ), sprintf('%s Edit Access Request: %s', $this->label(), $title), 'edit-access-requested', [
                'source' => 'company.'.static::KIND.'.edit_access_requested', 'immediate' => true,
            ]);

            PortalNotification::create([
                'user_id' => $admin->id,
                'title' => $this->label().' Edit Access Request',
                'message' => sprintf('%s requested edit access for %s: %s', $companyName, $this->label(), $title),
                'type' => 'warning',
            ]);
        }
    }

    private function sendSubmissionEmailAndNotify(Request $request, Model $form): void
    {
        $company = $request->user()?->company;

        if (! $company) {
            return;
        }

        // Only the admins who review forms (super admins and staff with JNF & INF reviews: verify).
        $admins = app(\App\Services\StaffAccessService::class)->recipients('form_reviews', 'verify');
        $summary = $this->buildSubmissionSummary($form);
        $reviewUrl = FrontendUrl::base() . '/admin/'.static::KIND.'s/' . $form->id;
        $title = $form->{$this->kind('title')};

        foreach ($admins as $admin) {
            app(\App\Services\MailDispatchService::class)->send($admin, new FormSubmittedMail(
                $this->label(),
                $company->name,
                $title,
                $summary['role'],
                $summary['location'],
                $summary['compensation'],
                $summary['eligibility'],
                $reviewUrl
            ), sprintf('%s Submitted: %s', $this->label(), $title), 'form-submitted', [
                'source' => 'company.'.static::KIND.'.submitted', 'immediate' => true,
            ]);

            PortalNotification::create([
                'user_id' => $admin->id,
                'title' => 'New '.$this->label().' Submission',
                'message' => sprintf('%s submitted %s %s: %s', $company->name, $this->kind('article'), $this->label(), $title),
                'type' => 'info',
            ]);
        }

        $companyFormUrl = FrontendUrl::base() . '/company/'.static::KIND.'/' . $form->id;
        $this->sendCompanySubmissionConfirmation(
            request: $request,
            formType: $this->label(),
            formTitle: $title,
            formUrl: $companyFormUrl,
        );
    }

    private function sendCompanySubmissionConfirmation(
        Request $request,
        string $formType,
        string $formTitle,
        ?string $formUrl = null,
    ): void {
        $company = $request->user()?->company;

        if (! $company) {
            return;
        }

        $recipientMap = [];

        $companyUsers = $company->users()
            ->select(['id', 'email'])
            ->get();

        foreach ($companyUsers as $companyUser) {
            $email = strtolower(trim((string) $companyUser->email));

            if ($email === '') {
                continue;
            }

            $recipientMap[$email] = [
                'user_id' => $companyUser->id,
                'email' => $email,
            ];
        }

        $hrEmail = strtolower(trim((string) ($company->hr_email ?? '')));
        if ($hrEmail !== '' && ! array_key_exists($hrEmail, $recipientMap)) {
            $recipientMap[$hrEmail] = [
                'user_id' => null,
                'email' => $hrEmail,
            ];
        }

        $subject = sprintf('%s Submission Received: %s', $formType, $formTitle);

        foreach ($recipientMap as $recipient) {
            app(\App\Services\MailDispatchService::class)->send($recipient['email'], new CompanyFormSubmissionConfirmationMail(
                formType: $formType,
                companyName: $company->name,
                title: $formTitle,
                formUrl: $formUrl,
            ), $subject, 'company-form-submission-confirmation', [
                'source' => 'company.'.static::KIND.'.submission_confirmation', 'immediate' => true,
            ]);
        }
    }

    /**
     * @return array{role:?string,location:?string,compensation:?string,eligibility:?string}
     */
    private function buildSubmissionSummary(Model $form): array
    {
        $formData = is_array($form->form_data) ? $form->form_data : [];

        $role = $this->nullableString($formData[$this->kind('designationKey')] ?? null) ?? $this->nullableString($form->{$this->kind('title')});
        $location = $this->nullableString($formData[$this->kind('locationKey')] ?? null) ?? $this->nullableString($form->{$this->kind('location')});

        $eligibility = $this->buildEligibilitySummary($formData['eligibility'] ?? null);

        return [
            'role' => $role,
            'location' => $location,
            'compensation' => static::KIND === 'jnf' ? $this->ctcText($form) : $this->stipendText($form),
            'eligibility' => $eligibility,
        ];
    }

    private function ctcText(Model $jnf): ?string
    {
        $ctcMin = is_numeric($jnf->ctc_min) ? (int) $jnf->ctc_min : null;
        $ctcMax = is_numeric($jnf->ctc_max) ? (int) $jnf->ctc_max : null;

        if ($ctcMin !== null && $ctcMax !== null && $ctcMin !== $ctcMax) {
            return sprintf('INR %s - %s CTC', number_format($ctcMin), number_format($ctcMax));
        }

        return $ctcMin !== null ? sprintf('INR %s CTC', number_format($ctcMin)) : null;
    }

    private function stipendText(Model $inf): ?string
    {
        $stipend = is_numeric($inf->stipend) ? (int) $inf->stipend : null;

        return $stipend !== null ? sprintf('INR %s / month stipend', number_format($stipend)) : null;
    }

    private function buildEligibilitySummary(mixed $eligibility): ?string
    {
        if (! is_array($eligibility)) {
            return null;
        }

        $selectedBranches = 0;
        $selectedProgrammes = [];

        foreach ($eligibility as $programme) {
            if (! is_array($programme)) {
                continue;
            }

            $programmeName = $this->nullableString($programme['programme'] ?? null);
            $branches = $programme['branches'] ?? [];

            if (! is_array($branches)) {
                continue;
            }

            foreach ($branches as $branch) {
                if (! is_array($branch)) {
                    continue;
                }

                if (($branch['selected'] ?? false) === true) {
                    $selectedBranches++;
                    if ($programmeName !== null) {
                        $selectedProgrammes[$programmeName] = true;
                    }
                }
            }
        }

        if ($selectedBranches === 0) {
            return null;
        }

        $programmeList = array_slice(array_keys($selectedProgrammes), 0, 2);
        $programmePreview = implode(', ', $programmeList);
        if (count($selectedProgrammes) > 2) {
            $programmePreview .= sprintf(' +%d more', count($selectedProgrammes) - 2);
        }

        if ($programmePreview === '') {
            return sprintf('%d branches selected', $selectedBranches);
        }

        return sprintf('%d branches selected across %s', $selectedBranches, $programmePreview);
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function hydrateLegacyFormDataIfMissing(Model $form): void
    {
        if (is_array($form->form_data) && count($form->form_data) > 0) {
            return;
        }

        $legacy = [
            $this->kind('titleKey') => $form->{$this->kind('title')} ?? '',
            $this->kind('descriptionKey') => $form->{$this->kind('description')} ?? '',
            $this->kind('locationKey') => $form->{$this->kind('location')} ?? '',
        ];
        if (static::KIND === 'inf') {
            $legacy['duration'] = $form->internship_duration_weeks !== null ? (string) $form->internship_duration_weeks : '';
        }
        $legacy['expectedHires'] = $form->vacancies !== null ? (string) $form->vacancies : '';

        $form->form_data = $legacy;
        $form->save();
    }

    private function applyCompanyVisibleStatus(Model $form, ?Collection $statusHistory = null): void
    {
        if ($form->status !== 'under_review') {
            return;
        }

        $history = $statusHistory;

        if ($history === null) {
            $history = $form->relationLoaded('statusHistories')
                ? $form->statusHistories
                : $form->statusHistories()->get(['new_status']);
        }

        $hasSubmitted = $history->contains(function (FormStatusHistory $entry): bool {
            return $entry->new_status === 'submitted';
        });

        if (! $hasSubmitted) {
            $form->setAttribute('status', 'draft');
        }
    }
}
