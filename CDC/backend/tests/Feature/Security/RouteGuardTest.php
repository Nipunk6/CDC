<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Upgrade 1.1: every protected API route is guarded by middleware, never by checks inside controllers. A route is either
 * on the public list below, or it runs auth:sanctum + active + a role middleware (admin routes also run `staff`, whose
 * StaffPermissions rule table makes any route without a rule super-admin only). A new route that forgets its group fails here.
 */
class RouteGuardTest extends TestCase
{
    /** Routes anyone may call (sign-in, password reset, registration, branding, signed links, the alumni form). */
    private const PUBLIC = [
        'api/alumni-outreach',
        'api/auth/company/recruiter-email/verification-link',
        'api/auth/company/recruiter-email/verification-status',
        'api/auth/company/recruiter-email/verify',
        'api/auth/company/register',
        'api/auth/forgot-password',
        'api/auth/login',
        'api/auth/reset-password',
        'api/branding',
        'api/branding/logo',
        'api/company-exports/{jobPosting}', // signed URL
        'api/resumes/signed/{resume}', // signed URL
    ];

    /** Signed-in routes every role uses (own account, own notifications, own calendar, the programme list, display rules in /meta). */
    private const ANY_ROLE = ['api/auth/', 'api/calendar/', 'api/programme-branches', 'api/meta', 'api/menu'];

    private const ROLE_PREFIX = ['api/admin/' => 'admin', 'api/company/' => 'company', 'api/student/' => 'student', 'api/mentor/' => 'mentor'];

    public function test_every_api_route_is_public_by_list_or_guarded_by_login_active_and_role_middleware(): void
    {
        $problems = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/') || in_array($uri, self::PUBLIC, true)) {
                continue;
            }
            $middleware = $route->gatherMiddleware();
            foreach (['auth:sanctum', 'active'] as $needed) {
                if (! in_array($needed, $middleware, true)) {
                    $problems[] = "{$uri}: missing {$needed}";
                }
            }
            $role = collect(self::ROLE_PREFIX)->first(fn ($r, $prefix) => str_starts_with($uri.'/', $prefix));
            if ($role !== null) {
                $hasRole = collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'role:') && in_array($role, explode(',', substr($m, 5)), true));
                if (! $hasRole) {
                    $problems[] = "{$uri}: missing role:{$role}";
                }
                // api/admin/ping only answers "pong" (a session check), so it needs no staff permission.
                if ($role === 'admin' && $uri !== 'api/admin/ping' && ! in_array('staff', $middleware, true)) {
                    $problems[] = "{$uri}: missing staff";
                }
            } elseif (! collect(self::ANY_ROLE)->contains(fn ($prefix) => str_starts_with($uri, $prefix))) {
                $problems[] = "{$uri}: no role middleware and not on the any-role list";
            }
        }

        $this->assertSame([], $problems);
    }
}
