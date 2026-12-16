<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\User;
use App\Support\StaffPermissions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Upgrade 3.9: the menus each role sees (from menu_items) and the API paths a turned-off item closes. Super admins
 * are never blocked, so they can always reach Settings > Menus to turn things back on.
 */
class MenuService
{
    public function __construct(private readonly StaffAccessService $access)
    {
    }

    /**
     * The signed-in person's menu: their role's items that are on (and, for staff, that their access allows),
     * grouped by section, plus the pages that are off (the portal shows its "turned off" page there).
     *
     * @return array{sections: list<array{heading: string, items: list<array>}>, disabled: list<string>}
     */
    public function forUser(User $user): array
    {
        $items = MenuItem::query()->where('role', $user->role)->orderBy('sort')->get();
        $visible = $items->filter(fn (MenuItem $item) => $item->enabled && $this->allowed($user, $item->permission));

        return [
            'sections' => $visible->groupBy('section')->map(fn (Collection $group, string $heading) => [
                'heading' => $heading,
                'items' => $group->map(fn (MenuItem $item) => $item->only(['key', 'label', 'href', 'icon', 'exact']))->values()->all(),
            ])->values()->all(),
            'disabled' => $user->is_super_admin ? [] : $items->reject->enabled->pluck('href')->values()->all(),
        ];
    }

    /** The turned-off item whose API this request path belongs to, if any. */
    public function blocking(User $user, string $path): ?string
    {
        if ($user->is_super_admin) {
            return null;
        }
        foreach ($this->closedPrefixes((string) $user->role) as $prefix => $label) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return $label;
            }
        }

        return null;
    }

    public function setEnabled(MenuItem $item, bool $enabled): void
    {
        $item->update(['enabled' => $enabled]);
        Cache::forget("menus.closed.{$item->role}");
    }

    /** @return array<string, string> API prefix => label of the turned-off item (cached; cleared on every change) */
    private function closedPrefixes(string $role): array
    {
        return Cache::rememberForever("menus.closed.{$role}", fn () => MenuItem::query()
            ->where('role', $role)->where('enabled', false)->get()
            ->flatMap(fn (MenuItem $item) => array_fill_keys($item->api ?? [], $item->label))
            ->all());
    }

    private function allowed(User $user, ?string $permission): bool
    {
        if ($permission === null || $user->role !== 'admin') {
            return $permission === null;
        }

        return $permission === StaffPermissions::SUPER ? (bool) $user->is_super_admin : $this->access->can($user, $permission, 'read');
    }
}
