<?php

namespace Tests\Feature\Upgrades;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\MenuItem;
use App\Models\StaffRole;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\MenuService;
use App\Support\StaffPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Upgrade 3.9: menus come from the menu_items table; only super admins turn items on or off. */
class MenuTest extends TestCase
{
    use RefreshDatabase;

    /** APIs several pages share (owner's review): never closed by a menu item. */
    private const SHARED = [
        'admin' => ['/api/auth/user', '/api/auth/notifications', '/api/calendar/entries', '/api/programme-branches', '/api/meta', '/api/menu', '/api/admin/me/access', '/api/admin/me/profile'],
        'student' => ['/api/auth/user', '/api/auth/notifications', '/api/calendar/entries', '/api/programme-branches', '/api/meta', '/api/menu', '/api/student/profile'],
        'company' => ['/api/auth/user', '/api/auth/notifications', '/api/calendar/entries', '/api/programme-branches', '/api/meta', '/api/menu', '/api/company/profile'],
    ];

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);

        return $this;
    }

    /** A non-super admin whose role may read and write everything, so only the menu can refuse them. */
    private function fullStaff(): User
    {
        $levels = collect(StaffPermissions::CATALOGUE)->collapse()->map(fn (array $p) => end($p[1]))->all();
        $role = StaffRole::firstOrCreate(['name' => 'Everything (test)']);
        app(\App\Services\StaffAccessService::class)->setRoleLevels($role, $levels);

        return User::factory()->create(['role' => 'admin', 'staff_role_id' => $role->id, 'profile_completed_at' => now()]);
    }

    /** @return array<string, User> */
    private function users(): array
    {
        $student = StudentProfile::factory()->create();
        $company = Company::create(['name' => 'Acme', 'hr_name' => 'HR', 'hr_email' => 'hr@acme.test']);
        $companyUser = User::factory()->create(['role' => 'company', 'company_id' => $company->id]);

        return ['admin' => $this->fullStaff(), 'student' => $student->user, 'company' => $companyUser];
    }

    private function item(string $role, string $key): MenuItem
    {
        return MenuItem::where('role', $role)->where('key', $key)->firstOrFail();
    }

    public function test_each_role_gets_its_menu_and_staff_see_only_what_their_access_allows(): void
    {
        $student = StudentProfile::factory()->create()->user;
        $menu = $this->as($student)->getJson('/api/menu')->assertOk();
        $this->assertSame(['Overview', 'Placement', 'Campus', 'Account'], $menu->json('sections.*.heading'));
        $this->assertSame(['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/student', 'icon' => 'dashboard', 'exact' => true], $menu->json('sections.0.items.0'));

        $super = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $superKeys = collect($this->as($super)->getJson('/api/menu')->json('sections'))->pluck('items')->collapse()->pluck('key');
        $this->assertContains('menus', $superKeys);
        $this->assertCount(MenuItem::where('role', 'admin')->count(), $superKeys);

        $role = StaffRole::create(['name' => 'Notices only (test)']);
        app(\App\Services\StaffAccessService::class)->setRoleLevels($role, ['notices' => 'write']);
        $staff = User::factory()->create(['role' => 'admin', 'staff_role_id' => $role->id, 'profile_completed_at' => now()]);
        $this->assertSame(['notices'], collect($this->as($staff)->getJson('/api/menu')->json('sections'))->pluck('items')->collapse()->pluck('key')->all());
    }

    public function test_an_item_turned_off_disappears_its_api_is_refused_and_super_admins_are_not_blocked(): void
    {
        $student = StudentProfile::factory()->create()->user;
        app(MenuService::class)->setEnabled($this->item('student', 'surveys'), false);

        $menu = $this->as($student)->getJson('/api/menu')->assertOk();
        $this->assertNotContains('surveys', collect($menu->json('sections'))->pluck('items')->collapse()->pluck('key'));
        $this->assertSame(['/student/surveys'], $menu->json('disabled'));
        $this->getJson('/api/student/surveys')->assertForbidden()->assertJson(['message' => 'Surveys has been turned off by the CDC.', 'menu_disabled' => true]);
        $this->getJson('/api/student/notices')->assertOk();

        app(MenuService::class)->setEnabled($this->item('admin', 'events'), false);
        $super = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $this->as($super)->getJson('/api/admin/events')->assertOk();
        $this->assertSame([], $this->getJson('/api/menu')->json('disabled'));
        $this->as($this->fullStaff())->getJson('/api/admin/events')->assertForbidden();
    }

    public function test_only_super_admins_turn_items_on_or_off_locked_items_stay_on_and_changes_are_audited(): void
    {
        $events = $this->item('admin', 'events');
        $this->as($this->fullStaff())->patchJson("/api/admin/menus/{$events->id}", ['enabled' => false])->assertForbidden();
        $this->getJson('/api/admin/menus')->assertForbidden();

        $super = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $this->as($super);
        $this->assertCount(MenuItem::where('role', 'student')->count(), $this->getJson('/api/admin/menus')->assertOk()->json('roles.student'));
        $this->patchJson("/api/admin/menus/{$events->id}", ['enabled' => false])->assertOk()->assertJson(['message' => 'Events is now off.']);
        $this->assertFalse($events->fresh()->enabled);
        $this->assertSame(['menu.disable', false], [AuditLog::sole()->action, AuditLog::sole()->after['enabled'] ?? null]);

        $menus = $this->item('admin', 'menus');
        $this->patchJson("/api/admin/menus/{$menus->id}", ['enabled' => false])->assertStatus(422);
        $this->assertTrue($menus->fresh()->enabled);
        $this->patchJson("/api/admin/menus/{$events->id}", ['enabled' => true])->assertOk();
        $this->as($this->fullStaff())->getJson('/api/admin/events')->assertOk();
    }

    /**
     * Owner's review: turning off any one item must not break any other page or the shared APIs. For every item that
     * can be turned off: its own API is refused, every other API of that role stays open, and the shared endpoints
     * still answer.
     */
    public function test_turning_off_any_one_item_breaks_no_other_page(): void
    {
        $users = $this->users();
        $menus = app(MenuService::class);
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn (Route $r) => in_array('GET', $r->methods(), true))
            ->map(fn (Route $r) => $r->uri());

        foreach (MenuItem::where('locked', false)->whereIn('role', array_keys($users))->get() as $item) {
            $user = $users[$item->role];
            $menus->setEnabled($item, false);
            $own = fn (string $uri) => collect($item->api)->contains(fn ($p) => $uri === $p || str_starts_with($uri, $p.'/'));

            $roleRoutes = $routes->filter(fn ($uri) => str_starts_with($uri, "api/{$item->role}/"));
            foreach ($roleRoutes->reject($own) as $uri) {
                $this->assertNull($menus->blocking($user, $uri), "{$item->role}.{$item->key} off must not close {$uri}");
            }
            foreach ($roleRoutes->filter($own) as $uri) {
                $this->assertNotNull($menus->blocking($user, $uri), "{$item->role}.{$item->key} off must close {$uri}");
            }
            foreach (self::SHARED[$item->role] as $url) {
                $this->assertSame(200, $this->as($user)->getJson($url)->status(), "{$item->role}.{$item->key} off: {$url}");
            }
            foreach ($item->api as $prefix) {
                if ($routes->contains($prefix)) {
                    $this->as($user)->getJson('/'.$prefix)->assertForbidden()->assertJson(['menu_disabled' => true]);
                }
            }

            $menus->setEnabled($item, true);
        }
    }

    /**
     * The API a menu item closes must belong to that page alone: no other page or shared component of the portal
     * may call it (else turning the item off would break that page too).
     */
    public function test_an_items_api_is_called_only_from_its_own_page(): void
    {
        $frontend = base_path('../frontend');
        $files = [];
        foreach (['app', 'components', 'lib'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$frontend}/{$dir}", \FilesystemIterator::SKIP_DOTS)) as $f) {
                if (preg_match('/\.(js|jsx)$/', $f->getFilename())) {
                    $files["{$dir}/".substr($f->getPathname(), strlen("{$frontend}/{$dir}") + 1)] = file_get_contents($f->getPathname());
                }
            }
        }

        foreach (MenuItem::whereNotNull('api')->get() as $item) {
            $page = 'app'.$item->href.'/';
            foreach ($item->api as $prefix) {
                $path = preg_quote(substr($prefix, 3), '#'); // api/admin/events -> /admin/events
                $callers = array_keys(array_filter($files, fn ($code) => preg_match("#(Api|Download|Upload|endpoint=)\\(?\\s*[\"'`]{$path}([/?\"'`]|\\$)#", $code)));
                foreach ($callers as $file) {
                    if (str_starts_with($file, $page)) {
                        continue;
                    }
                    // A component is fine when only this page uses it.
                    $name = preg_replace('/\.(js|jsx)$/', '', $file);
                    $importers = array_keys(array_filter($files, fn ($code) => str_contains($code, "\"@/{$name}\"")));
                    $this->assertNotEmpty($importers, "{$file} calls {$prefix} but is not imported");
                    foreach ($importers as $importer) {
                        $this->assertStringStartsWith($page, $importer, "{$prefix} closes with {$item->role}.{$item->key}, but {$importer} uses it through {$file}");
                    }
                }
            }
        }
    }
}
