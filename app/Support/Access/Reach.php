<?php

namespace App\Support\Access;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route as Router;

/**
 * Would the signed-in user get through the module route check for a link? For views, so
 * that a link the user would be refused shows as plain text and a button they cannot use
 * is not shown (e.g. a Director's reports linking to records they may not open).
 *
 * Same answer as CheckModulePermission: true when the route has no module check, the user
 * has one of the permissions, or the check is not enforced for them (log mode).
 */
final class Reach
{
    /** By route name: Reach::route('fleet.vehicles.show', $vehicle) */
    public static function route(string $name, mixed $parameters = [], ?User $user = null): bool
    {
        $route = Router::getRoutes()->getByName($name);

        return $route === null || self::allows($route, $user);
    }

    /** By path: Reach::url('/invoice') */
    public static function url(string $path, string $method = 'GET', ?User $user = null): bool
    {
        try {
            $route = Router::getRoutes()->match(Request::create('/' . ltrim(parse_url($path, PHP_URL_PATH) ?? '', '/'), $method));
        } catch (\Throwable) {
            return true;
        }

        return self::allows($route, $user);
    }

    public static function allows(Route $route, ?User $user = null): bool
    {
        $user ??= Auth::user();
        if (! $user) {
            return true;
        }

        return self::refusal($user, $route) === null;
    }

    /**
     * Why the route check would refuse this user, or null if it would not:
     * ['needs' => [...], 'enforced' => bool]. Used by CheckModulePermission too.
     *
     * @return array{needs: array, enforced: bool}|null
     */
    public static function check(User $user, Route $route): ?array
    {
        $mode = config('access.mode', 'log');
        $needs = RoutePermission::for($route);
        if ($needs === null) {
            return null;
        }
        // A switched-over module has no other check: it is checked in every mode.
        $switched = in_array($needs['module'], config('access.switched', []), true)
            && ! in_array($needs['module'], config('access.trial', []), true);
        if ($mode === 'off' && ! $switched) {
            return null;
        }
        $access = Access::for($user);
        foreach ($needs['actions'] as $action) {
            if ($access->allows($needs['module'] . '.' . $action)) {
                return null;
            }
        }

        return [
            'needs' => $needs,
            'enforced' => $switched || $mode === 'enforce'
                || in_array('*', config('access.enforce', []), true)
                || in_array($needs['module'], config('access.enforce', []), true)
                || in_array($user->role?->name, config('access.enforce_roles', []), true)
                // ... by name or key: a renamed Director stays enforced.
                || ($user->role?->key && in_array(\App\Support\Organisation::ROLES[$user->role->key][0] ?? '', config('access.enforce_roles', []), true)),
        ];
    }

    /** Refused for real (enforced), or null. */
    private static function refusal(User $user, Route $route): ?array
    {
        $check = self::check($user, $route);

        return $check && $check['enforced'] ? $check : null;
    }
}
