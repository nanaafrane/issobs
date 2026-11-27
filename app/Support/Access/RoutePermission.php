<?php

namespace App\Support\Access;

use Illuminate\Routing\Route;

/**
 * Which permission a route needs: the module comes from the controller (config/modules.php),
 * the action from config/access.php "routes", or else from the method name and HTTP verb:
 *
 *   export / print / pdf / excel / poster / id cards / template  → print
 *   GET report / statement / dashboard… pages, …Details drill-downs → reports or view
 *   non-GET approve / decide / confirm / reject / aproval        → approve_branch or approve_ho
 *   non-GET void / reverse / cancel / undo / give back           → void or reverse, else edit
 *   terminate / reinstate                                        → terminate, else edit
 *   non-GET pay / disburse / send money / repay / clear payment  → pay, else edit
 *   destroy / delete                                             → delete
 *   GET create… / …Create forms → create;  GET edit → edit;  any other GET → view
 *   store / create / upload / generate / duplicate → create;
 *   any other POST, PUT, PATCH → edit;  DELETE → delete
 *
 * Returns null for routes outside the modules (home, dashboards, approvals inbox, scan pages).
 */
final class RoutePermission
{
    /** @var array<class-string, string>|null controller => module */
    private static ?array $controllers = null;

    /** @return array{module: string, actions: list<string>, key: string}|null */
    public static function for(Route $route): ?array
    {
        $controller = $route->getControllerClass();
        if (! $controller) {
            return null;
        }

        $module = self::moduleOf(ltrim($controller, '\\'));
        if ($module === null) {
            return null;
        }

        $method = $route->getActionMethod();
        $verbs = array_diff($route->methods(), ['HEAD']);
        $isRead = $verbs === [] || array_diff($verbs, ['GET']) === [];

        $override = config('access.routes', []);
        $overrideKey = ltrim($controller, '\\') . '@' . $method;
        if (array_key_exists($overrideKey, $override)) {
            if ($override[$overrideKey] === null) {
                return null;
            }
            $actions = (array) $override[$overrideKey];
        } else {
            $actions = self::guess($module, $method, $isRead, $verbs);
        }

        return ['module' => $module, 'actions' => $actions, 'key' => implode('|', array_map(fn ($a) => "$module.$a", $actions))];
    }

    public static function moduleOf(string $controller): ?string
    {
        if (self::$controllers === null) {
            self::$controllers = [];
            foreach (config('modules.modules', []) as $module => $def) {
                foreach ($def['controllers'] ?? [] as $class) {
                    self::$controllers[ltrim($class, '\\')] = $module;
                }
            }
        }

        return self::$controllers[$controller] ?? null;
    }

    /** Forget the controller map (tests change config/modules.php). */
    public static function flush(): void
    {
        self::$controllers = null;
    }

    /** @return list<string> */
    private static function guess(string $module, string $method, bool $isRead, array $verbs): array
    {
        $has = fn (string $action) => array_key_exists($action, config("modules.modules.$module.actions", []));
        $m = strtolower($method);

        if (preg_match('/export|print|pdf|excel|poster|idcards|template/', $m)) {
            return ['print'];
        }

        if (preg_match('/terminate|reinstate/', $m)) {
            return [$has('terminate') ? 'terminate' : 'edit'];
        }

        if (preg_match('/destroy|delete/', $m)) {
            return ['delete'];
        }

        if (! $isRead) {
            if (preg_match('/approv|aproval|decide|confirm|reject/', $m)) {
                $approvals = array_values(array_filter(['approve_branch', 'approve_ho'], $has));

                return $approvals ?: ['edit'];
            }
            if (preg_match('/void|reverse|cancel|undo|giveback/', $m)) {
                return [$has('void') ? 'void' : ($has('reverse') ? 'reverse' : 'edit')];
            }
            if (preg_match('/^pay|disburse|sendmoney|repay|clearpayment|bulkcashstore|transactionsalary/', $m)) {
                return [$has('pay') ? 'pay' : 'edit'];
            }
        }

        // Report pages, and the drill-downs their pop-ups load (…/field/{id}/details etc.).
        if ($isRead && $has('reports') && preg_match('/report|statement|^dashboard|details$/', $m)) {
            return ['reports', 'view'];
        }

        if ($isRead) {
            // The forms behind create and edit need what saving them needs.
            if (preg_match('/^create|create$/', $m)) {
                return ['create'];
            }
            if ($m === 'edit') {
                return ['edit'];
            }

            return ['view'];
        }

        if (in_array('DELETE', $verbs, true)) {
            return ['delete'];
        }

        if (preg_match('/^(store|create|upload|generate|duplicate|register)/', $m)) {
            return ['create'];
        }

        return ['edit'];
    }
}
