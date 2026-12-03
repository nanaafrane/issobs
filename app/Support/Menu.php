<?php

namespace App\Support;

use App\Models\User;
use App\Support\Access\Access;
use App\Support\Access\RoutePermission;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

/**
 * The side menu for a user (config/menu.php): only the links whose page they have the
 * permission for, the permission being the one the route check asks for. docs/access-control.md
 */
final class Menu
{
    /**
     * @return list<array{heading: ?string, class: ?string, items: list<array>}> sections with
     *   the visible entries; each entry has href and active, a group has its visible items
     */
    public static function for(?User $user, ?Request $request = null): array
    {
        if (! $user) {
            return [];
        }
        $request ??= request();
        $access = Access::for($user);
        $out = [];
        foreach (config('menu', []) as $section) {
            $items = [];
            foreach ($section['items'] as $entry) {
                if (isset($entry['items'])) {
                    $links = [];
                    foreach ($entry['items'] as $link) {
                        if (self::shows($link, $access, $user)) {
                            $links[] = self::resolve($link, $request);
                        }
                    }
                    if ($links) {
                        $items[] = array_merge($entry, ['open' => (bool) array_filter($links, fn ($l) => $l['active']), 'links' => $links]);
                    }
                } elseif (self::shows($entry, $access, $user)) {
                    $items[] = self::resolve($entry, $request);
                }
            }
            if ($items) {
                $out[] = ['heading' => $section['heading'] ?? null, 'class' => $section['class'] ?? null, 'items' => $items];
            }
        }

        return $out;
    }

    /**
     * The permission a link needs: its own "can", else its page's route check. Null when the
     * page has no module check (then the link is not shown: every link must say).
     */
    public static function needs(array $link): ?string
    {
        if (isset($link['can'])) {
            return $link['can'];
        }
        $route = self::route($link);

        return $route ? (RoutePermission::for($route)['key'] ?? null) : null;
    }

    /** "a.view|b.view": any one of them. Super users (System) hold every permission. */
    private static function shows(array $link, Access $access, User $user): bool
    {
        if (! empty($link['always'])) {
            return true;
        }
        if (isset($link['gate'])) {
            [$ability, $arguments] = is_array($link['gate']) ? [$link['gate'][0], array_slice($link['gate'], 1)] : [$link['gate'], []];

            return \Illuminate\Support\Facades\Gate::forUser($user)->allows($ability, $arguments);
        }
        if (! empty($link['approvals'])) {
            return (bool) (\App\Support\Approvals\ApprovalInbox::for($user)?->summary()['can'] ?? false);
        }
        $needs = self::needs($link);
        if ($needs === null) {
            return $access->isSuper();
        }
        foreach (explode('|', $needs) as $key) {
            if ($access->allows($key)) {
                return true;
            }
        }

        return false;
    }

    private static function route(array $link): ?Route
    {
        if (isset($link['route'])) {
            return Router::getRoutes()->getByName($link['route']);
        }
        try {
            return Router::getRoutes()->match(Request::create('/' . ltrim($link['url'], '/'), 'GET'));
        } catch (\Throwable) {
            return null;
        }
    }

    private static function resolve(array $link, Request $request): array
    {
        $href = isset($link['route']) ? route($link['route'], $link['params'] ?? []) : url($link['url']);
        $path = ltrim(isset($link['route']) ? parse_url($href, PHP_URL_PATH) ?? '' : $link['url'], '/');
        $patterns = $link['active'] ?? [$path, $path . '/*'];
        $active = $request->is(...$patterns) && ! (isset($link['except']) && $request->is(...$link['except']));

        // array_merge, not +: 'active' arrives as the list of patterns and must become true/false.
        return array_merge($link, ['href' => $href, 'active' => $active]);
    }
}
