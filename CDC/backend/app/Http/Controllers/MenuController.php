<?php

namespace App\Http\Controllers;

use App\Models\MenuItem;
use App\Services\AuditService;
use App\Services\MenuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Upgrade 3.9: the signed-in person's menu, and the super admin's Settings > Menus screen. */
class MenuController extends Controller
{
    public function __construct(private readonly MenuService $menus, private readonly AuditService $audit)
    {
    }

    /** GET /api/menu — every role. */
    public function mine(Request $request): JsonResponse
    {
        return response()->json($this->menus->forUser($request->user()));
    }

    /** GET /api/admin/menus — super admins: every role's items. */
    public function index(): JsonResponse
    {
        $items = MenuItem::query()->orderBy('role')->orderBy('sort')->get(['id', 'role', 'section', 'label', 'href', 'icon', 'permission', 'locked', 'api', 'enabled']);

        return response()->json(['roles' => $items->groupBy('role')]);
    }

    /** PATCH /api/admin/menus/{menuItem} — super admins: turn one item on or off. */
    public function update(Request $request, MenuItem $menuItem): JsonResponse
    {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);
        if ($menuItem->locked && ! $validated['enabled']) {
            return response()->json(['message' => "{$menuItem->label} is always on."], 422);
        }

        $before = $menuItem->only(['enabled']);
        $this->menus->setEnabled($menuItem, (bool) $validated['enabled']);
        $this->audit->log($request, 'menu.'.($menuItem->enabled ? 'enable' : 'disable'), $menuItem, $before, $menuItem->only(['role', 'key', 'enabled']));

        return response()->json(['message' => $menuItem->label.($menuItem->enabled ? ' is now on.' : ' is now off.'), 'item' => $menuItem]);
    }
}
