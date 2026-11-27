<?php

namespace App\Console\Commands;

use App\Support\Access\RoutePermission;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

/** The permission each route needs, to check the naming rules (and config/access.php "routes"). */
class AccessRoutes extends Command
{
    protected $signature = 'access:routes {--module= : Only this module} {--unchecked : Only routes with no module check}';

    protected $description = 'List routes with the module permission each one needs';

    public function handle(): int
    {
        $rows = [];
        foreach (Route::getRoutes() as $route) {
            $needs = RoutePermission::for($route);
            if ($this->option('unchecked') ? $needs !== null : $needs === null) {
                continue;
            }
            if (($m = $this->option('module')) && ($needs['module'] ?? null) !== $m) {
                continue;
            }
            $rows[] = [
                implode('|', array_diff($route->methods(), ['HEAD'])),
                $route->uri(),
                class_basename((string) $route->getControllerClass()) . '@' . $route->getActionMethod(),
                $needs ? str_replace('|', ' or ', $needs['key']) : '—',
            ];
        }
        usort($rows, fn ($a, $b) => [$a[3], $a[1]] <=> [$b[3], $b[1]]);
        $this->table(['Verb', 'URI', 'Action', 'Needs'], $rows);
        $this->line(count($rows) . ' routes.');

        return self::SUCCESS;
    }
}
