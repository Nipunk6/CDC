<?php

namespace Tests\Feature;

use App\Mail\FormSubmittedMail;
use App\Models\Company;
use App\Models\EmailLog;
use App\Models\FormStatusHistory;
use App\Models\Inf;
use App\Models\Jnf;
use App\Models\PortalNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The company JNF / INF actions behave per kind (one shared CompanyFormController since the cleanup merge):
 * submission mails and notices, edit-access requests, duplicates and legacy form_data.
 */
class CompanyFormFlowTest extends TestCase
{
    use RefreshDatabase;

    public static function kinds(): array
    {
        return [
            'jnf' => ['jnf', ['job_title' => 'SDE', 'job_description' => 'Build things', 'job_location' => 'Pune', 'ctc_min' => 1200000, 'ctc_max' => 1500000], 'jobTitle', 'a JNF', 'INR 1,200,000 - 1,500,000 CTC'],
            'inf' => ['inf', ['internship_title' => 'SDE', 'internship_description' => 'Build things', 'internship_location' => 'Pune', 'stipend' => 50000, 'internship_duration_weeks' => 8], 'internshipTitle', 'an INF', 'INR 50,000 / month stipend'],
        ];
    }

    private function companyUser(): User
    {
        $company = Company::create(['name' => 'Acme', 'hr_name' => 'HR', 'hr_email' => 'hr@acme.example']);
        User::factory()->create(['role' => 'admin', 'is_super_admin' => true, 'is_active' => true]);

        return User::factory()->create(['role' => 'company', 'company_id' => $company->id, 'email' => 'hr@acme.example']);
    }

    #[DataProvider('kinds')]
    public function test_submit_mails_and_notifies_the_reviewers(string $kind, array $columns, string $titleKey, string $named, string $pay): void
    {
        Mail::fake();
        Sanctum::actingAs($this->companyUser());
        $label = strtoupper($kind);

        $this->postJson("/api/company/{$kind}s", $columns + ['status' => 'submitted', 'form_data' => json_encode([$titleKey => 'SDE'])])
            ->assertCreated()
            ->assertJsonPath('message', "{$label} created successfully.");

        Mail::assertSent(FormSubmittedMail::class, fn (FormSubmittedMail $m) => $m->formType === $label && $m->compensation === $pay && $m->location === 'Pune');
        $this->assertSame("Acme submitted {$named}: SDE", PortalNotification::where('title', "New {$label} Submission")->sole()->message);
        $this->assertEqualsCanonicalizing(
            ["company.{$kind}.submitted", "company.{$kind}.submission_confirmation"],
            EmailLog::pluck('source')->all(),
        );
    }

    #[DataProvider('kinds')]
    public function test_edit_access_is_requested_once(string $kind, array $columns): void
    {
        Mail::fake();
        Sanctum::actingAs($this->companyUser());
        $label = strtoupper($kind);
        $id = $this->postJson("/api/company/{$kind}s", $columns + ['status' => 'submitted'])->json("{$kind}.id");

        $this->postJson("/api/company/{$kind}s/{$id}/request-edit-access", ['reason' => 'Wrong CTC'])
            ->assertOk()
            ->assertJsonPath('message', 'Edit access request submitted successfully.');
        $this->assertSame("Acme requested edit access for {$label}: SDE", PortalNotification::where('title', "{$label} Edit Access Request")->sole()->message);
        $this->assertSame('Edit access requested: Wrong CTC', FormStatusHistory::latest('id')->first()->remarks);

        $this->postJson("/api/company/{$kind}s/{$id}/request-edit-access", ['reason' => 'Again'])
            ->assertStatus(409)
            ->assertJsonPath('message', "Edit access has already been requested for this {$label}.");
    }

    #[DataProvider('kinds')]
    public function test_duplicate_copies_the_columns_and_resets_batch_and_declarations(string $kind, array $columns, string $titleKey): void
    {
        Sanctum::actingAs($this->companyUser());
        $label = strtoupper($kind);
        $formData = ['graduatingBatch' => '2027', 'declarations' => ['aipc' => true], 'signatory' => ['name' => 'Ana']];
        $id = $this->postJson("/api/company/{$kind}s", $columns + ['status' => 'submitted', 'form_data' => json_encode($formData)])->json("{$kind}.id");

        $copyId = $this->postJson("/api/company/{$kind}s/{$id}/duplicate")
            ->assertCreated()
            ->assertJsonPath('message', "{$label} duplicated successfully.")
            ->json('id');

        $model = $kind === 'jnf' ? Jnf::class : Inf::class;
        $copy = $model::findOrFail($copyId);
        $this->assertSame('draft', $copy->status);
        foreach ($columns as $column => $value) {
            $this->assertEquals($value, $copy->{$column}, $column);
        }
        $this->assertSame('SDE', $copy->form_data[$titleKey]);
        $this->assertSame('', $copy->form_data['graduatingBatch']);
        $this->assertFalse($copy->form_data['declarations']['aipc']);
        $this->assertSame('', $copy->form_data['signatory']['name']);
        $this->assertSame("Duplicated from {$label} #{$id}", FormStatusHistory::where('form_id', $copyId)->where('form_type', $model)->sole()->remarks);
    }

    #[DataProvider('kinds')]
    public function test_show_fills_form_data_for_a_legacy_form(string $kind, array $columns, string $titleKey): void
    {
        $user = $this->companyUser();
        Sanctum::actingAs($user);
        $model = $kind === 'jnf' ? Jnf::class : Inf::class;
        $form = $model::create($columns + ['company_id' => $user->company_id, 'status' => 'submitted', 'vacancies' => 3]);

        $data = $this->getJson("/api/company/{$kind}s/{$form->id}")->assertOk()->json("{$kind}.form_data");

        $expected = $kind === 'jnf'
            ? ['jobTitle' => 'SDE', 'jobDescription' => 'Build things', 'jobLocation' => 'Pune', 'expectedHires' => '3']
            : ['internshipTitle' => 'SDE', 'internshipDescription' => 'Build things', 'internshipLocation' => 'Pune', 'duration' => '8', 'expectedHires' => '3'];
        $this->assertSame($expected, $data);
    }
}
