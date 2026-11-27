<?php

namespace App\Http\Middleware;

use App\Support\Access\Access;
use App\Support\Access\RoutePermission;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * A request to a module's controller needs one of the permissions RoutePermission names
 * for it (signed-in users only; guests are left to the "auth" middleware).
 *
 * In "log" mode (the default, config/access.php) nobody is refused: a refusal that would
 * happen is counted in access_denials instead, so the role grants can be put right before
 * a module is enforced. Modules listed in ACCESS_ENFORCE are refused for real.
 */
class CheckModulePermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $mode = config('access.mode', 'log');
        $user = $request->user();
        $route = $request->route();

        if ($mode === 'off' || ! $user || ! $route instanceof \Illuminate\Routing\Route) {
            return $next($request);
        }

        $needs = RoutePermission::for($route);
        if ($needs === null) {
            return $next($request);
        }

        $access = Access::for($user);
        foreach ($needs['actions'] as $action) {
            if ($access->allows($needs['module'] . '.' . $action)) {
                return $next($request);
            }
        }

        $enforced = $mode === 'enforce'
            || in_array('*', config('access.enforce', []), true)
            || in_array($needs['module'], config('access.enforce', []), true)
            || in_array($user->role?->name, config('access.enforce_roles', []), true);

        $this->record($user->id, $needs['key'], $route, $enforced);

        if ($enforced) {
            abort(403, 'You do not have access to this (' . str_replace('|', ' or ', $needs['key']) . ').');
        }

        return $next($request);
    }

    /** One row per user, permission and route, counting hits. Never breaks the page. */
    private function record(int $userId, string $permission, \Illuminate\Routing\Route $route, bool $enforced): void
    {
        try {
            $now = now();
            $routeName = $route->getName() ?: implode('|', array_diff($route->methods(), ['HEAD'])) . ' ' . $route->uri();
            DB::table('access_denials')->upsert(
                [[
                    'user_id' => $userId,
                    'permission' => $permission,
                    'route' => mb_substr($routeName, 0, 190),
                    'action' => mb_substr($route->getActionName(), 0, 250),
                    'enforced' => $enforced,
                    'hits' => 1,
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                ]],
                ['user_id', 'permission', 'route'],
                ['hits' => DB::raw('hits + 1'), 'last_seen_at' => $now, 'enforced' => $enforced],
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
