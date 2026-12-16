<?php

namespace Tests\Feature\Upgrades;

use App\Models\ProgrammeBranch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Upgrade 1.2: rules the screens used to copy now come from the backend; the screens only display them. */
class DisplayRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_gives_offer_categories_consequences_and_block_labels_to_any_signed_in_role(): void
    {
        $this->getJson('/api/meta')->assertStatus(401);

        foreach (['admin', 'company', 'student'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $meta = $this->getJson('/api/meta')->assertOk();

            $this->assertSame([['value' => 'intern', 'label' => 'Internship']], $meta->json('offer_categories.internship'));
            $this->assertSame(['fulltime', 'intern_performance_ppo', 'intern_fulltime'], array_column($meta->json('offer_categories.fulltime'), 'value'));
            $this->assertStringContainsString('all further placement', $meta->json('offer_consequences.fulltime.admin'));
            $this->assertStringContainsString('full-time opportunities stay open', $meta->json('offer_consequences.intern.student'));
            $this->assertStringContainsString('does not block', $meta->json('offer_consequences.ppo_offered.admin'));
            $this->assertSame('Completely — every placement', $meta->json('block_scope_labels.all'));
        }
    }

    public function test_programme_branches_includes_the_whole_catalogue_with_custom_branches(): void
    {
        $programme = array_key_first(config('programmes'));
        ProgrammeBranch::create(['programme_name' => $programme, 'branch_name' => 'Quantum Studies', 'is_custom' => true, 'is_active' => true]);
        ProgrammeBranch::create(['programme_name' => $programme, 'branch_name' => 'Retired Branch', 'is_custom' => true, 'is_active' => false]);
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));

        $catalogue = $this->getJson('/api/programme-branches')->assertOk()->json('catalogue');

        $this->assertSame(array_keys(config('programmes')), array_keys($catalogue));
        $this->assertContains('Quantum Studies', $catalogue[$programme]);
        $this->assertNotContains('Retired Branch', $catalogue[$programme]);
    }
}
