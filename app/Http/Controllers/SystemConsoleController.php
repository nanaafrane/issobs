<?php

namespace App\Http\Controllers;

use App\Models\DataChange;
use App\Models\PermissionAudit;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Support\Access\Access;
use App\Support\Dashboards\DashboardContext;
use App\Support\System\DataEditor;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The System console (/system): health, every table's data (browse, export, change any
 * field, add and delete rows), the log of those changes (revert / restore), and
 * maintenance. Permissions "system.view / print / edit / maintenance": everyone in the
 * System department has them. See docs/system-console.md.
 */
class SystemConsoleController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /* ------------------------------------------------------------------
     | Health
     * ------------------------------------------------------------------ */

    public function index()
    {
        Gate::authorize('system.view');

        $since = now()->subDays(7);
        $denials = Schema::hasTable('access_denials')
            ? DB::table('access_denials')->where('last_seen_at', '>=', $since)
                ->selectRaw('SUM(CASE WHEN enforced THEN hits ELSE 0 END) as refused, SUM(CASE WHEN enforced THEN 0 ELSE hits END) as logged, COUNT(DISTINCT user_id) as users')
                ->first()
            : null;

        return view('system.console.index', [
            'counts' => [
                'users' => User::count(),
                'by_department' => User::query()->leftJoin('departments', 'departments.id', '=', 'users.department_id')
                    ->selectRaw('COALESCE(departments.name, ?) as name, COUNT(*) as n', ['No department'])
                    ->groupBy('departments.name')->orderByDesc('n')->pluck('n', 'name'),
                'tables' => count(DataEditor::tables()),
            ],
            'failedJobs' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->latest('failed_at')->limit(5)->get() : collect(),
            'failedJobsCount' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
            'logErrors' => $this->recentErrors(8),
            'access' => [
                'mode' => config('access.mode'),
                'enforce' => config('access.enforce'),
                'enforce_roles' => config('access.enforce_roles'),
                'denials' => $denials,
            ],
            'permissionChanges' => PermissionAudit::latest('id')->limit(5)->get(),
            'dataChanges' => DataChange::with('user')->latest('id')->limit(5)->get(),
            'app' => [
                'Laravel' => app()->version(),
                'PHP' => PHP_VERSION,
                'Environment' => app()->environment(),
                'Debug mode' => config('app.debug') ? 'ON' : 'off',
                'Database' => config('database.default'),
                'Queue' => config('queue.default'),
                'Cache' => config('cache.default'),
            ],
            'boards' => DashboardContext::boardsFor(Auth::user()),
        ]);
    }

    /** The last ERROR / CRITICAL lines of storage/logs/laravel*.log. */
    private function recentErrors(int $limit): array
    {
        $files = glob(storage_path('logs/laravel*.log')) ?: [];
        rsort($files);
        $out = [];
        foreach (array_slice($files, 0, 2) as $file) {
            $size = filesize($file);
            $fh = fopen($file, 'r');
            if (! $fh) {
                continue;
            }
            fseek($fh, max(0, $size - 400_000));
            $chunk = stream_get_contents($fh);
            fclose($fh);
            preg_match_all('/^\[([0-9:\- T.+]+)\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.{0,300})/m', (string) $chunk, $m, PREG_SET_ORDER);
            foreach (array_reverse($m) as $hit) {
                $out[] = ['at' => $hit[1], 'level' => $hit[2], 'message' => $hit[3]];
                if (count($out) >= $limit) {
                    return $out;
                }
            }
        }

        return $out;
    }

    /* ------------------------------------------------------------------
     | Data
     * ------------------------------------------------------------------ */

    public function tables(Request $request)
    {
        Gate::authorize('system.view');
        $q = strtolower((string) $request->query('q', ''));

        $tables = collect(DataEditor::tables())
            ->filter(fn ($t) => $q === '' || str_contains(strtolower($t['name']), $q))
            ->map(fn ($t) => $t + ['editable' => DataEditor::isEditable($t['name']), 'rows' => DB::table($t['name'])->count()]);

        return view('system.console.tables', ['tables' => $tables, 'q' => $q]);
    }

    public function browse(Request $request, string $table)
    {
        Gate::authorize('system.view');
        abort_unless(DataEditor::exists($table), 404);

        $columns = DataEditor::columns($table);
        $pk = DataEditor::primaryKey($table);
        $query = $this->filtered($request, $table, $columns);

        $sort = array_key_exists((string) $request->query('sort'), $columns) ? $request->query('sort') : ($pk ?? array_key_first($columns));
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        return view('system.console.browse', [
            'table' => $table,
            'columns' => $columns,
            'pk' => $pk,
            'editable' => DataEditor::isEditable($table),
            'rows' => $query->orderBy($sort, $dir)->paginate(50)->withQueryString(),
            'sort' => $sort,
            'dir' => $dir,
            'filters' => $request->only(['q', 'col', 'val']),
            'changes' => DataChange::where('table_name', $table)->count(),
        ]);
    }

    public function export(Request $request, string $table): StreamedResponse
    {
        Gate::authorize('system.print');
        abort_unless(DataEditor::exists($table), 404);
        $columns = DataEditor::columns($table);
        $query = $this->filtered($request, $table, $columns);
        $pk = DataEditor::primaryKey($table) ?? array_key_first($columns);

        return response()->streamDownload(function () use ($query, $columns, $pk) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_keys($columns));
            $query->orderBy($pk)->limit(50_000)->get()->each(function ($row) use ($out) {
                $row = (array) $row;
                foreach ($row as $col => $v) {
                    if (DataEditor::isSecret($col) && $v !== null && $v !== '') {
                        $row[$col] = '[hidden]';
                    }
                }
                fputcsv($out, $row);
            });
            fclose($out);
        }, $table . '-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv']);
    }

    /** ?q= searches the text columns; ?col=&val= matches one column exactly ("NULL" for null). */
    private function filtered(Request $request, string $table, array $columns)
    {
        $query = DB::table($table);
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $text = collect($columns)->filter(fn ($c) => in_array(DataEditor::inputType($c), ['text', 'textarea'], true) && ! DataEditor::isSecret($c['name']))->keys()->take(15);
            $numeric = collect($columns)->filter(fn ($c) => DataEditor::inputType($c) === 'number')->keys();
            $query->where(function ($w) use ($text, $numeric, $q) {
                foreach ($text as $col) {
                    $w->orWhere($col, 'like', '%' . $q . '%');
                }
                if (is_numeric($q)) {
                    foreach ($numeric as $col) {
                        $w->orWhere($col, $q);
                    }
                }
            });
        }
        $col = (string) $request->query('col', '');
        if ($col !== '' && array_key_exists($col, $columns)) {
            $val = (string) $request->query('val', '');
            $val === 'NULL' ? $query->whereNull($col) : $query->where($col, $val);
        }

        return $query;
    }

    public function create(string $table)
    {
        Gate::authorize('system.edit');
        abort_unless(DataEditor::exists($table), 404);
        abort_unless(DataEditor::isEditable($table), 403, "$table cannot be changed here.");

        return view('system.console.row', $this->rowView($table, null, null));
    }

    public function show(string $table, string $key)
    {
        Gate::authorize('system.view');
        abort_unless(DataEditor::exists($table), 404);
        $row = DataEditor::find($table, $key) ?? abort(404);

        return view('system.console.row', $this->rowView($table, $key, $row));
    }

    private function rowView(string $table, ?string $key, ?array $row): array
    {
        return [
            'table' => $table,
            'key' => $key,
            'row' => $row,
            'columns' => DataEditor::columns($table),
            'pk' => DataEditor::primaryKey($table),
            'canEdit' => DataEditor::isEditable($table) && Gate::allows('system.edit'),
            'history' => $key === null ? collect() : DataChange::with('user')->where('table_name', $table)->where('row_key', $key)->latest('id')->limit(20)->get(),
        ];
    }

    public function store(Request $request, string $table)
    {
        Gate::authorize('system.edit');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000'], 'f' => ['array'], 'null' => ['array']]);
        abort_unless(DataEditor::exists($table), 404);

        try {
            $change = (new DataEditor($request->user()))->insert($table,
                DataEditor::fromForm($table, $data['f'] ?? [], $data['null'] ?? [], true), $data['reason']);
        } catch (QueryException $e) {
            return back()->withInput()->with('error', 'The database refused it: ' . $this->dbMessage($e));
        }

        return redirect()->route('system.row', [$table, $change->row_key])->with('success', "Row {$change->row_key} added to $table (change #{$change->id}).");
    }

    public function update(Request $request, string $table, string $key)
    {
        Gate::authorize('system.edit');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000'], 'f' => ['array'], 'null' => ['array']]);
        abort_unless(DataEditor::exists($table), 404);

        try {
            $change = (new DataEditor($request->user()))->update($table, $key,
                DataEditor::fromForm($table, $data['f'] ?? [], $data['null'] ?? [], false), $data['reason']);
        } catch (QueryException $e) {
            return back()->withInput()->with('error', 'The database refused it: ' . $this->dbMessage($e));
        }

        return redirect()->route('system.row', [$table, $key])->with(
            $change ? 'success' : 'info',
            $change ? 'Saved: ' . implode(', ', array_keys($change->diff())) . " (change #{$change->id})." : 'Nothing was different, so nothing was saved.'
        );
    }

    public function destroy(Request $request, string $table, string $key)
    {
        Gate::authorize('system.edit');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);
        abort_unless(DataEditor::exists($table), 404);

        try {
            $change = (new DataEditor($request->user()))->delete($table, $key, $data['reason']);
        } catch (QueryException $e) {
            return back()->with('error', 'The database refused it (other rows may point to this one): ' . $this->dbMessage($e));
        }

        return redirect()->route('system.browse', $table)->with('success', "Row $key deleted from $table. It can be restored from change #{$change->id}.");
    }

    private function dbMessage(QueryException $e): string
    {
        return mb_substr(preg_replace('/\s*\(Connection:.*$/s', '', $e->getMessage()), 0, 300);
    }

    /* ------------------------------------------------------------------
     | The change log
     * ------------------------------------------------------------------ */

    public function changes(Request $request)
    {
        Gate::authorize('system.view');

        return view('system.console.changes', [
            'changes' => DataChange::with('user')
                ->when($request->query('table'), fn ($q, $t) => $q->where('table_name', $t))
                ->when($request->query('action'), fn ($q, $a) => $q->where('action', $a))
                ->latest('id')->paginate(30)->withQueryString(),
            'filters' => $request->only(['table', 'action']),
        ]);
    }

    public function revert(Request $request, DataChange $change)
    {
        Gate::authorize('system.edit');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);

        try {
            $new = (new DataEditor($request->user()))->revert($change, $data['reason']);
        } catch (QueryException $e) {
            return back()->with('error', 'The database refused it: ' . $this->dbMessage($e));
        }

        return back()->with('success', "Change #{$change->id} reverted (change #{$new->id}).");
    }

    /* ------------------------------------------------------------------
     | Maintenance
     * ------------------------------------------------------------------ */

    public const ACTIONS = [
        'clear_cache' => 'Clear caches (config, routes, views, application cache)',
        'sync_permissions' => 'Sync permissions with config/modules.php',
        'reseed_role' => 'Reset a role to its standard permissions',
        'clear_denials' => 'Clear the recorded access refusals',
    ];

    public function maintenance()
    {
        Gate::authorize('system.view');

        return view('system.console.maintenance', [
            'actions' => self::ACTIONS,
            'roles' => Role::orderBy('name')->get(),
            'profiles' => array_keys(AccessSeeder::PROFILES),
            'log' => DataChange::with('user')->where('action', 'maintenance')->latest('id')->limit(15)->get(),
        ]);
    }

    public function runMaintenance(Request $request)
    {
        Gate::authorize('system.maintenance');
        $data = $request->validate([
            'action' => ['required', 'in:' . implode(',', array_keys(self::ACTIONS))],
            'role_id' => ['required_if:action,reseed_role', 'nullable', 'integer', 'exists:roles,id'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $editor = new DataEditor($request->user());
        $details = [];

        switch ($data['action']) {
            case 'clear_cache':
                Artisan::call('optimize:clear');
                $details['output'] = trim(Artisan::output());
                $message = 'Caches cleared.';
                break;
            case 'sync_permissions':
                $before = DB::table('permissions')->count();
                (new AccessSeeder())->syncPermissions();
                Access::flush();
                $details = ['permissions_before' => $before, 'permissions_after' => DB::table('permissions')->count()];
                $message = "Permissions in step with config/modules.php ({$details['permissions_after']}).";
                break;
            case 'reseed_role':
                $role = Role::findOrFail($data['role_id']);
                $details = ['role' => $role->name, 'grants_before' => RolePermission::where('role_id', $role->id)->count()];
                DB::transaction(function () use ($role) {
                    RolePermission::where('role_id', $role->id)->delete();
                    (new AccessSeeder())->seedRoles();
                });
                Access::flush();
                $details['grants_after'] = RolePermission::where('role_id', $role->id)->count();
                $message = "{$role->name} reset to its standard permissions ({$details['grants_after']} grants).";
                break;
            default: // clear_denials
                $details['rows'] = Schema::hasTable('access_denials') ? DB::table('access_denials')->count() : 0;
                if (Schema::hasTable('access_denials')) {
                    DB::table('access_denials')->delete();
                }
                $message = "Cleared {$details['rows']} recorded refusals.";
        }

        $editor->logMaintenance($data['action'], $data['reason'], $details);

        return back()->with('success', $message);
    }
}
