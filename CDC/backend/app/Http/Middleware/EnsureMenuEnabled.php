<?php

namespace App\Http\Middleware;

use App\Services\MenuService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Upgrade 3.9: refuses the API of a page a super admin turned off in Settings > Menus (only the paths that page
 * alone uses, see config/menus.php). Runs after `role:*`, so the user is known.
 */
class EnsureMenuEnabled
{
    public function __construct(private readonly MenuService $menus)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ($label = $this->menus->blocking($user, $request->path()))) {
            return response()->json(['message' => "{$label} has been turned off by the CDC.", 'menu_disabled' => true], 403);
        }

        return $next($request);
    }
}
