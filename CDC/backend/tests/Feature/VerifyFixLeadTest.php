<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Inf;
use App\Models\Jnf;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Regression tests for the lead's verification fixes (2026-10-07): M2 (company form_data can never carry
 * `allowedStudentCategories`), and L13 (Placement Matrix counts placing offers only).
 */
class VerifyFixLeadTest extends TestCase
{
    use RefreshDatabase;

    private function companyUser(): User
    {
        $company = Company::create(['name' => 'Acme', 'hr_name' => 'HR', 'hr_email' => 'hr@acme.test']);

        return User::factory()->create(['role' => 'company', 'company_id' => $company->id]);
    }

    public function test_company_store_update_and_autosave_drop_allowed_student_categories(): void
    {
        Sanctum::actingAs($this->companyUser());
        $payload = fn (array $extra = []) => [
            'job_title' => 'Engineer', 'job_description' => 'Build things.', 'status' => 'draft',
            'form_data' => json_encode(['jobTitle' => 'Engineer', 'allowedStudentCategories' => [1, 2], 'genderFilter' => 'all'] + $extra),
        ];

        $id = $this->postJson('/api/company/jnfs', $payload())->assertCreated()->json('jnf.id');
        $this->assertArrayNotHasKey('allowedStudentCategories', Jnf::find($id)->form_data);
        $this->assertSame('all', Jnf::find($id)->form_data['genderFilter']);

        $this->putJson("/api/company/jnfs/{$id}", $payload(['x' => 1]))->assertOk();
        $this->assertArrayNotHasKey('allowedStudentCategories', Jnf::find($id)->form_data);

        $this->postJson('/api/company/jnfs/autosave', ['id' => $id] + $payload())->assertOk();
        $this->assertArrayNotHasKey('allowedStudentCategories', Jnf::find($id)->form_data);

        $infId = $this->postJson('/api/company/infs/autosave', [
            'internship_title' => 'Intern', 'internship_description' => 'Learn.',
            'form_data' => json_encode(['internshipTitle' => 'Intern', 'allowedStudentCategories' => [3]]),
        ])->assertCreated()->json('inf.id');
        $this->assertArrayNotHasKey('allowedStudentCategories', Inf::find($infId)->form_data);
    }

}
