<?php

namespace Tests\Feature\Upgrades;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/** Upgrade 1.3: every API error answers JSON {"message"} with a clear sentence; internal details never leak. */
class ErrorResponsesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('api')->prefix('api')->group(function () {
            Route::get('/_test/abort/{status}', fn (int $status) => abort($status));
            Route::get('/_test/abort-with-message', fn () => abort(403, 'Only the HR contact can do this.'));
            Route::get('/_test/crash', fn () => throw new RuntimeException('SQLSTATE secret table name'));
            Route::get('/_test/csrf', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
        });
    }

    public function test_each_status_gets_its_clear_message(): void
    {
        foreach ([403, 404, 405, 409, 429, 503] as $status) {
            $this->getJson("/api/_test/abort/{$status}")->assertStatus($status)->assertExactJson(['message' => config("cdc.error_messages.{$status}")]);
        }
        $this->getJson('/api/_test/csrf')->assertStatus(419)->assertExactJson(['message' => config('cdc.error_messages.419')]);
    }

    public function test_401_and_unknown_route_404_and_422(): void
    {
        $this->getJson('/api/auth/user')->assertStatus(401)->assertExactJson(['message' => 'Unauthenticated.']);
        $this->getJson('/api/no-such-route')->assertStatus(404)->assertExactJson(['message' => config('cdc.error_messages.404')]);

        $this->postJson('/api/auth/login', [])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['email']]);
    }

    public function test_a_controller_message_is_kept(): void
    {
        $this->getJson('/api/_test/abort-with-message')->assertStatus(403)->assertExactJson(['message' => 'Only the HR contact can do this.']);
    }

    public function test_a_crash_never_shows_its_internal_message_when_debug_is_off(): void
    {
        config(['app.debug' => false]);
        $response = $this->getJson('/api/_test/crash')->assertStatus(500)->assertExactJson(['message' => config('cdc.error_messages.500')]);
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
    }

    public function test_a_wrong_role_gets_403_json(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $this->getJson('/api/admin/manage-admins')->assertStatus(403)->assertJsonStructure(['message']);
    }
}
