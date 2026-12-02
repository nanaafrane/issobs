<?php

namespace App\Http\Controllers;

use App\Jobs\VerifyMomoName;
use App\Services\Hubtel\MomoNameCheck;

use App\Http\Requests\EmployeeClientRequest;
use App\Models\employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Http\Requests\StoreemployeeRequest;
use App\Http\Requests\UpdateemployeeRequest;
use App\Http\Requests\StorePaymentInfoRequest;
use App\Http\Requests\UpdatePaymentInfoRequest;
use App\Exports\FilteredQueryExport;
use App\Http\Controllers\Concerns\SearchesDates;
use App\Support\PayPriority;
use App\Models\Bank;
use App\Models\Client;
use App\Models\Department;
use App\Models\Field;
use App\Models\PaymentInfo;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EmployeeController extends Controller
{
      use SearchesDates;

    public function __construct()
    {
        $this->middleware('auth');
    }


    /**
     * Employees report: the HR movements figures (App\Support\EmployeeMovementsReport) for a
     * period, plus their trend, so this page and the HR movements page always agree.
     * Active at start + new recruits + re-instated +/- transfers - terminated = active at end.
     */
    public function report(Request $request)
    {
        $periods = ['weekly' => 'Weekly', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'semiannual' => 'Half-year', 'yearly' => 'Yearly'];
        $period = array_key_exists($request->input('period'), $periods) ? $request->input('period') : 'monthly';
        try {
            $anchor = $request->filled('date') ? Carbon::parse($request->input('date')) : Carbon::today();
        } catch (\Throwable) {
            $anchor = Carbon::today();
        }

        $window = function (Carbon $d) use ($period): array {
            return match ($period) {
                'weekly' => [$d->copy()->startOfWeek(), $d->copy()->endOfWeek()->startOfDay()],
                'quarterly' => [$d->copy()->startOfQuarter(), $d->copy()->endOfQuarter()->startOfDay()],
                'semiannual' => $d->month <= 6
                    ? [$d->copy()->startOfYear(), $d->copy()->startOfYear()->addMonths(5)->endOfMonth()->startOfDay()]
                    : [$d->copy()->startOfYear()->addMonths(6), $d->copy()->endOfYear()->startOfDay()],
                'yearly' => [$d->copy()->startOfYear(), $d->copy()->endOfYear()->startOfDay()],
                default => [$d->copy()->startOfMonth(), $d->copy()->endOfMonth()->startOfDay()],
            };
        };
        $label = fn (Carbon $f, Carbon $t) => match ($period) {
            'weekly' => $f->format('d M'),
            'quarterly' => 'Q' . $f->quarter . ' ' . $f->format('Y'),
            'semiannual' => ($f->month <= 6 ? 'H1 ' : 'H2 ') . $f->format('Y'),
            'yearly' => $f->format('Y'),
            default => $f->format('M Y'),
        };
        [$from, $to] = $window($anchor);

        // Offices: head office sees all (or picks one); a field office its own + sub-offices.
        [$all, $allowed] = \App\Support\EmployeeMovementsReport::scopeFor(Auth::user());
        $field = $request->filled('field') ? (int) $request->input('field') : null;
        $fieldIds = $field && in_array($field, $allowed, true) ? array_values(array_intersect(Field::managedIds($field), $allowed)) : ($all ? null : $allowed);
        $offices = Field::whereIn('id', $allowed ?: [0])->orderBy('name')->get(['id', 'name']);

        $report = \App\Support\EmployeeMovementsReport::build($from, $to, $fieldIds);

        // Trend: the selected period and the ones before it (12 months, 8 quarters, ...).
        $count = ['weekly' => 12, 'monthly' => 12, 'quarterly' => 8, 'semiannual' => 6, 'yearly' => 5][$period];
        $buckets = [];
        $cursor = $from->copy();
        for ($i = 0; $i < $count; $i++) {
            [$bf, $bt] = $window($cursor);
            array_unshift($buckets, [$bf, $bt, $label($bf, $bt)]);
            $cursor = $bf->copy()->subDay();
        }
        $trend = \App\Support\EmployeeMovementsReport::series($buckets, $fieldIds);

        // Link to the same figures, person by person, on the HR movements page.
        $movementsUrl = route('employees.movements', array_filter($period === 'monthly'
            ? ['month' => $from->format('Y-m'), 'field' => $field]
            : ['mode' => 'range', 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'field' => $field]));

        return view('employees.report', compact('period', 'periods', 'anchor', 'from', 'to', 'report', 'trend', 'offices', 'field', 'all', 'movementsUrl')
            + ['periodLabel' => $label($from, $to)]);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // One grouped query instead of loading the whole employees table per field office.
        // Explicit grouping also fixes the old where(...)->orWhere('status','Terminated')
        // precedence bug, which counted unapproved terminated staff in every total.
        $counts = employee::query()
            ->where('ho_status', 'approved')
            ->whereIn('status', ['Active', 'Terminated'])
            ->selectRaw('field_id, status, COUNT(*) as total')
            ->groupBy('field_id', 'status')
            ->get();

        $count = function (string $status, ?int $fieldId = null) use ($counts): int {
            return (int) $counts
                ->when($fieldId !== null, fn ($c) => $c->where('field_id', $fieldId))
                ->where('status', $status)
                ->sum('total');
        };

        // Every office (App\Support\Offices): name => id for the page's script, and a card each.
        $offices = \App\Support\Offices::ordered()->pluck('id', 'name')->map(fn ($id) => (int) $id)->all();

        $data = [
            'activeEmployees'     => $count('Active'),
            'terminatedEmployees' => $count('Terminated'),
            'canViewSalary'       => $this->employeeCanViewSalary(),
        ];
        // Pay-priority cards count ACTIVE employees within what this user may see.
        $priorityCounts = $this->employeeListBase()->where('employees.status', 'Active')
            ->reorder()->toBase()
            ->select(DB::raw('employees.pay_priority as level, COUNT(DISTINCT employees.id) as total')) // replaces the list columns
            ->groupBy('employees.pay_priority')->pluck('total', 'level');
        $data['payFirstCount'] = (int) ($priorityCounts[PayPriority::URGENT] ?? 0);
        $data['payEarlyCount'] = (int) ($priorityCounts[PayPriority::PRIORITY] ?? 0);
        $data['offices'] = $offices;

        $data['officeCards'] = \App\Support\Offices::split([])->map(function ($office) use ($count) {
            $office->employeeActive = $count('Active', $office->id);
            $office->employeeTerminated = $count('Terminated', $office->id);

            return $office;
        });

        // The user's own office and its sub-offices, for users outside head office.
        $user = Auth::user();
        $ids = \App\Support\Offices::idsFor($user);
        if ($user && $user->field_id) {
            $data['mine'] = (object) [
                'id' => (int) $user->field_id,
                'name' => $user->field?->name,
                'label' => mb_strtoupper((string) $user->field?->name),
                'employeeActive' => array_sum(array_map(fn ($id) => $count('Active', $id), $ids)),
                'employeeTerminated' => array_sum(array_map(fn ($id) => $count('Terminated', $id), $ids)),
            ];
        }

        return view('employees.index', $data);
    }

    private const EMPLOYEE_RANGE_COLUMNS = [
        'date_of_joining' => 'employees.date_of_joining',
        'created_at'      => 'employees.created_at',
        'status_date'     => 'employees.status_date',
    ];
 
    /** DataTables column index => SQL column. Indexes match the columns[] order in the view. */
    private const EMPLOYEE_TEXT_COLUMNS = [
        2  => 'employees.name',
        3  => 'employees.gender',
        4  => 'employees.phone_number',
        6  => 'departments.name',
        7  => 'roles.name',
        8  => 'fields.name',
        10 => 'employees.location',
        11 => 'employees.payment_type',
        12 => 'banks.name',
        13 => 'payment_infos.acc_number',
        14 => 'employees.status',
        17 => 'payment_infos.tin_number',
        19 => 'payment_infos.ssnit_number',
        26 => 'users.name',
    ];
 
    private const EMPLOYEE_DATE_COLUMNS = [
        5  => 'employees.date_of_joining',
        15 => 'employees.status_date',
        22 => 'employees.created_at',
        23 => 'employees.created_at',   // "created (relative)" column
        24 => 'employees.updated_at',
        25 => 'employees.updated_at',   // "updated (relative)" column
    ];
 
    private const EMPLOYEE_SALARY_COLUMNS = [
        20 => 'employees.basic_salary',
        21 => 'employees.allowances',
    ];
 
    private const EMPLOYEE_ORDER_COLUMNS = [
        1  => 'employees.id',
        2  => 'employees.name',
        3  => 'employees.gender',
        4  => 'employees.phone_number',
        5  => 'employees.date_of_joining',
        6  => 'departments.name',
        7  => 'roles.name',
        8  => 'fields.name',
        9  => 'clients.business_name',
        10 => 'employees.location',
        11 => 'employees.payment_type',
        12 => 'banks.name',
        13 => 'payment_infos.acc_number',
        14 => 'employees.status',
        15 => 'employees.status_date',
        20 => 'employees.basic_salary',
        21 => 'employees.allowances',
        22 => 'employees.created_at',
        24 => 'employees.updated_at',
        26 => 'users.name',
    ];
 
    private function employeeCanViewAll(): bool
    {
        $user = Auth::user();
 
        return (bool) ($user?->hasRole(['Invoice', 'Finance Manager'])
            || ($user?->department?->name === 'HR' && $user?->role?->name === 'Manager'));
    }
 
    /** Same rule the original list used: Managers do not see salaries. */
    private function employeeCanViewSalary(): bool
    {
        return \Illuminate\Support\Facades\Gate::allows('view-salaries'); // shared rule (AppServiceProvider)
    }
 
    private function employeeListBase()
    {
        $user = Auth::user();
 
        $query = employee::query()
            ->select([
                'employees.id', 'employees.name', 'employees.gender', 'employees.phone_number',
                'employees.date_of_joining', 'employees.location', 'employees.payment_type',
                'employees.status', 'employees.status_date', 'employees.tax_button', 'payment_infos.tin_number',
                'employees.ssnit_button', 'payment_infos.ssnit_number', 'employees.basic_salary',
                'employees.allowances', 'employees.created_at', 'employees.updated_at', 'employees.ho_status',
                'employees.pay_priority', 'employees.pay_priority_reason',
                'departments.name as department_name', 'roles.name as role_name', 'fields.name as field_name',
                'clients.name as client_name', 'clients.business_name as client_business_name',
                'payment_infos.acc_number', 'banks.name as bank_name', 'users.name as staff_name',
            ])
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->leftJoin('roles', 'roles.id', '=', 'employees.role_id')
            ->leftJoin('fields', 'fields.id', '=', 'employees.field_id')
            ->leftJoin('clients', 'clients.id', '=', 'employees.client_id')
            // payment_infos.employee_id is not unique: join only the first record per employee
            // (what hasOne() returns) so an extra record can never duplicate a row.
            ->leftJoinSub(
                DB::table('payment_infos')->selectRaw('employee_id, MIN(id) as id')->groupBy('employee_id'),
                'pi_first',
                'pi_first.employee_id',
                '=',
                'employees.id'
            )
            ->leftJoin('payment_infos', 'payment_infos.id', '=', 'pi_first.id')
            ->leftJoin('banks', 'banks.id', '=', 'payment_infos.bank_id')
            ->leftJoin('users', 'users.id', '=', 'employees.user_id1')
            ->where('employees.ho_status', 'approved')
            ->whereIn('employees.status', ['Active', 'Terminated']);
 
        if (! $this->employeeCanViewAll()) {
            $fieldIds = \App\Support\Offices::idsFor($user);
            $fieldIds ? $query->whereIn('employees.field_id', $fieldIds) : $query->whereRaw('1 = 0');
        }
 
        return $query;
    }
 
    /**
     * Employees in the list's scope that match the list's current filters (date range,
     * cards, search box, column filters) - for the bulk update download.
     */
    public function bulkUpdateEmployeeIds(Request $request): array
    {
        $query = $this->employeeListBase();
        $this->employeeListFilters($query, $request);

        return $query->reorder()->orderBy('employees.name')->orderBy('employees.id')
            ->pluck('employees.id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** Which of these employees this user may see (and therefore bulk update). */
    public function visibleEmployeeIds(array $ids): array
    {
        return $this->employeeListBase()->whereIn('employees.id', $ids ?: [0])
            ->pluck('employees.id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private function employeeListFilters($query, Request $request): void
    {
        $canViewSalary = $this->employeeCanViewSalary();
 
        // Range picker. "range_by" is validated against a whitelist.
        $rangeBy = $this->requestString($request, 'range_by');
        $rangeColumn = self::EMPLOYEE_RANGE_COLUMNS[$rangeBy ?? ''] ?? self::EMPLOYEE_RANGE_COLUMNS['date_of_joining'];
        $this->whereWithinRange(
            $query,
            $rangeColumn,
            $this->requestString($request, 'from'),
            $this->requestString($request, 'to')
        );
 
        // Summary-card filters (clickable cards on the page). They narrow WITHIN the
        // user's scope from employeeListBase(), so a card can never widen access.
        $fieldId = $this->requestString($request, 'field_id');
        if ($fieldId !== null && ctype_digit($fieldId)) {
            $query->where('employees.field_id', (int) $fieldId);
        }
        $status = $this->requestString($request, 'status');
        if (in_array($status, ['Active', 'Terminated'], true)) {
            $query->where('employees.status', $status);
        }
        $priority = $this->requestString($request, 'priority');
        if (isset(PayPriority::FILTERS[$priority])) {
            $query->where('employees.pay_priority', PayPriority::FILTERS[$priority]);
        } elseif ($priority === 'flagged') {
            $query->where('employees.pay_priority', '>', PayPriority::NORMAL);
        }

        // Global search box - same rules as the invoice / receipt lists.
        $search = trim((string) $this->requestString($request, 'search.value'));
        if ($search !== '') {
            $term = $this->likeTerm($search);

            $query->where(function ($q) use ($search, $term) {
                foreach ([
                    'employees.name', 'employees.phone_number', 'employees.location', 'employees.status',
                    'employees.gender', 'employees.payment_type', 'departments.name', 'roles.name',
                    'fields.name', 'clients.name', 'clients.business_name', 'banks.name',
                    'payment_infos.acc_number', 'users.name',
                ] as $column) {
                    $q->orWhere($column, 'like', $term);
                }

                foreach (['employees.date_of_joining', 'employees.status_date', 'employees.created_at'] as $column) {
                    $q->orWhere(function ($w) use ($column, $search) {
                        $this->whereDateMatches($w, $column, $search);
                    });
                }

                // Only treat it as an id when it looks like one ("45", or an employee number such as "FWSS 45").
                if (\App\Support\Company::looksLikeId($search, 'employee')) {
                    $q->orWhere('employees.id', 'like', '%' . preg_replace('/\D/', '', $search) . '%');
                }
            });
        }

        $columns = $request->input('columns', []);
        foreach (is_array($columns) ? $columns : [] as $index => $column) {
            $value = $this->columnFilterValue($column);
            if ($value === '') {
                continue;
            }
 
            $index = (int) $index;
 
            switch (true) {
                case $index === 1:
                    $this->whereIdMatches($query, 'employees.id', $value);   // "FWSS 45" -> 45
                    break;
 
                case $index === 9:
                    $term = $this->likeTerm($value);
                    $query->where(function ($q) use ($term) {
                        $q->where('clients.name', 'like', $term)
                            ->orWhere('clients.business_name', 'like', $term);
                    });
                    break;
 
                case $index === 16 || $index === 18:   // TAX / SSNIT switch columns: on | off
                    $flag = $index === 16 ? 'employees.tax_button' : 'employees.ssnit_button';
                    $word = strtolower($value);
                    if ($word === 'on') {
                        $query->where($flag, 'on');
                    } elseif ($word === 'off') {
                        $query->where(function ($q) use ($flag) {
                            $q->whereNull($flag)->orWhere($flag, '!=', 'on');
                        });
                    }
                    break;
 
                case isset(self::EMPLOYEE_DATE_COLUMNS[$index]):
                    $this->whereDateMatches($query, self::EMPLOYEE_DATE_COLUMNS[$index], $value);
                    break;
 
                case isset(self::EMPLOYEE_SALARY_COLUMNS[$index]):
                    if ($canViewSalary) {   // never let a filter reveal hidden salary data
                        $this->whereNumberMatches($query, self::EMPLOYEE_SALARY_COLUMNS[$index], $value);
                    }
                    break;
 
                case isset(self::EMPLOYEE_TEXT_COLUMNS[$index]):
                    $query->where(self::EMPLOYEE_TEXT_COLUMNS[$index], 'like', $this->likeTerm($value));
                    break;
            }
        }
    }
 
    private function employeeListOrder($query, Request $request): void
    {
        $orderColumn = (int) $request->input('order.0.column', 22);
        $orderDir = $request->input('order.0.dir', 'desc') === 'asc' ? 'asc' : 'desc';
 
        $sortable = self::EMPLOYEE_ORDER_COLUMNS;
        if (! $this->employeeCanViewSalary()) {
            unset($sortable[20], $sortable[21]);   // sorting by salary would leak it too
        }
 
        $query->orderBy($sortable[$orderColumn] ?? 'employees.created_at', $orderDir)
            ->orderBy('employees.id', 'desc');   // unique tiebreaker (paging + chunked export)
    }
 
    /** Paginated employee data for the employee-list DataTable. */
    public function datatable(Request $request)
    {
        $query = $this->employeeListBase();
 
        $recordsTotal = (clone $query)->count();

        $this->employeeListFilters($query, $request);
        $recordsFiltered = (clone $query)->count();
 
        $this->employeeListOrder($query, $request);
 
        $start = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 25);
        $length = $length > 0 ? min($length, 2000) : 25;   // -1 ("All") falls back to 25, as on invoices

        $rows = $query->offset($start)->limit($length)->get();
 
        $user = Auth::user();
        $canViewAll = $this->employeeCanViewAll();
        $canEditAll = $user?->hasRole(['Finance Manager']) ?? false;
        $canViewSalary = $this->employeeCanViewSalary();
 
        $data = $rows->map(function ($employee) use ($canViewAll, $canEditAll, $canViewSalary) {
            $clientName = trim($employee->client_name . ' ' . $employee->client_business_name);
            $actions = '<div class="dropdown"><button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown"><i class="icon-base bx bx-dots-vertical-rounded"></i></button><div class="dropdown-menu"><a class="dropdown-item" href="' . e(url('employees/' . $employee->id)) . '"><i class="icon-base bx bxs-bullseye"></i> view</a>';
            if ($canViewAll || $employee->ho_status !== 'approved' || $canEditAll) {
                $actions .= '<a class="dropdown-item" href="' . e(url('employees/' . $employee->id . '/edit')) . '"><i class="icon-base bx bx-edit-alt me-1"></i> Edit</a>';
            }
            if ($canViewSalary) {
                $actions .= '<hr><a class="dropdown-item" href="' . e(url('employeesSalary/' . $employee->id)) . '"><i class="icon-base bx bx-money-withdraw"></i> Salaries</a>';
            }
            $actions .= '</div></div>';
 
            return [
                'row_number' => '', 'employee_id' => employee_prefix() . ' ' . $employee->id,
                'name' => PayPriority::badge($employee->pay_priority, $employee->pay_priority_reason) . e($employee->name),
                'gender' => $employee->gender, 'phone_number' => $employee->phone_number,
                'date_of_joining' => $employee->date_of_joining ? Carbon::parse($employee->date_of_joining)->format('l F d, Y') : '',
                'department' => $employee->department_name, 'role' => $employee->role_name, 'field' => $employee->field_name,
                'client' => $clientName, 'location' => $employee->location, 'payment_type' => $employee->payment_type,
                'bank' => $employee->bank_name, 'account_number' => $employee->acc_number,
                'status' => '<span class="badge ' . ($employee->status === 'Active' ? 'bg-label-success' : 'bg-label-danger') . '">' . e($employee->status) . '</span>',
                'status_date' => $employee->status_date ? Carbon::parse($employee->status_date)->format('F, Y') : '',
                'tax' => $employee->tax_button === 'on' ? '<span class="badge bg-label-dark">on</span>' : '<span class="badge bg-label-danger">OFF</span>',
                'tin' => $employee->tin_number, 'ssnit' => $employee->ssnit_button === 'on' ? '<span class="badge bg-label-dark">on</span>' : '<span class="badge bg-label-danger">OFF</span>',
                'ssnit_number' => $employee->ssnit_number, 'basic_salary' => $canViewSalary ? $employee->basic_salary : '', 'allowances' => $canViewSalary ? $employee->allowances : '',
                'created_at' => $employee->created_at ? Carbon::parse($employee->created_at)->format('F, Y') : '',
                'created_period' => $employee->created_at ? Carbon::parse($employee->created_at)->diffForHumans() : '',
                'updated_at' => $employee->updated_at ? Carbon::parse($employee->updated_at)->format('F, Y') : '',
                'updated_period' => $employee->updated_at ? Carbon::parse($employee->updated_at)->diffForHumans() : '',
                'staff' => $employee->staff_name, 'action' => $actions,
            ];
        })->all();
 
        return response()->json([
            'draw' => (int) $request->input('draw', 1),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]);
    }
 
    /** Excel export of EVERY employee matching the current filters. */
    public function export(Request $request)
    {
        $canViewSalary = $this->employeeCanViewSalary();
 
        $query = $this->employeeListBase();
        $this->employeeListFilters($query, $request);
        $this->employeeListOrder($query, $request);
 
        $headings = [
            'Employee ID', 'Name', 'Pay Priority', 'Gender', 'Phone', 'Date Joined', 'Department', 'Role', 'Field Office',
            'Client', 'Location', 'Payment Type', 'Bank', 'Account No.', 'Status', 'Status Date',
            'TIN', 'SSNIT No.',
        ];
        if ($canViewSalary) {
            array_push($headings, 'Basic Salary', 'Allowances');
        }
        array_push($headings, 'Created', 'Updated', 'Updated By');
 
        $export = new FilteredQueryExport($query, $headings, function ($e) use ($canViewSalary) {
            $day = fn ($v) => $v ? Carbon::parse($v)->format('Y-m-d') : '';
 
            $row = [
                employee_prefix() . ' ' . $e->id, $e->name, $e->pay_priority ? PayPriority::LABELS[(int) $e->pay_priority] : '', $e->gender, $e->phone_number, $day($e->date_of_joining),
                $e->department_name, $e->role_name, $e->field_name,
                trim($e->client_name . ' ' . $e->client_business_name), $e->location, $e->payment_type,
                $e->bank_name, $e->acc_number, $e->status, $day($e->status_date),
                $e->tin_number, $e->ssnit_number,
            ];
            if ($canViewSalary) {
                array_push($row, (float) $e->basic_salary, (float) $e->allowances);
            }
            array_push(
                $row,
                $e->created_at ? Carbon::parse($e->created_at)->format('Y-m-d H:i') : '',
                $e->updated_at ? Carbon::parse($e->updated_at)->format('Y-m-d H:i') : '',
                $e->staff_name
            );
 
            return $row;
        });
 
        return $export->download('Employees-' . now()->format('Ymd-His') . '.xlsx');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
        $Departments = Department::all();
        $Roles = Role::all();
        $fieldsAll = Field::all();
        $fields = null;
        $clients = null;
        $banks = Bank::banksOnly()->get();
        $staff =  User::all();
        $user =  Auth::user();

        $manager = $staff->whereIn('department_id', Department::idsOf(Department::ADMINISTRATION))->whereIn('role_id', Role::idsOf(Role::MANAGER));
        $headOfficemanager = $staff->whereIn('department_id', Department::idsOf(Department::ACCOUNTS, Department::HR))->whereIn('role_id', Role::idsOf(Role::INVOICE_OFFICER, Role::MANAGER));
        $assign_staff = [];

        if($user->role->name == 'Admin Assistant')
            {
                $assign_staff = $manager;
            }

        if($user->role->name == 'Manager')
            {
                $assign_staff = $headOfficemanager;
            }


        // Offices and clients a new / moved employee can be put in: every office for head office,
        // else the user's office and its sub-offices (App\Support\Offices). The old Tema rule
        // loaded clients number 3 and 7 instead of the clients OF offices 3 and 7.
        $headOffice = $user->role?->name == 'Finance Manager' || $user->role?->name == 'Invoice' || ($user->department?->name == 'HR' && $user->role?->name == 'Manager');
        $officeIds = $headOffice ? null : \App\Support\Offices::idsFor($user);
        $clients = Client::where('status', 'Active')->where('ho_status', 'approved')
            ->when($officeIds !== null, fn ($q) => $q->whereIn('field_id', $officeIds ?: [0]))->get();
        $fields = $officeIds === null ? $fieldsAll : $fieldsAll->whereIn('id', $officeIds)->values();


        return view('employees.create', compact('Departments', 'Roles', 'clients', 'banks', 'fields', 'assign_staff'));
    }

    public function EmpPayInfo($id)
    {
        //
        $employee_pay_info = PaymentInfo::where('employee_id', $id)->first();
        $banks = Bank::banksOnly()->get();
        return view('employees.payinfo', compact('employee_pay_info', 'banks'));
    }


    public function EmpPayInfoUpdate(UpdatePaymentInfoRequest $request, $id)
    {
        //
        $employee_pay_info = PaymentInfo::findOrFail($id);
        // dd($request->all(), $employee_pay_info->employee->id);
        $employee_pay_info->bank_id = $request->input('bank_id');
        $employee_pay_info->acc_number = $request->input('acc_number');
        $employee_pay_info->branch = $request->input('branch');
        $employee_pay_info->branch_code = $request->input('branch_code');
        // $employee_pay_info->tin_number = $request->input('tin_number');
        // $employee_pay_info->ssnit_number = $request->input('ssnit_number');
        $employee_pay_info->user_id = Auth::id();
        $employee_pay_info->save();

        // Update Employee Model payment_type
        $employee = employee::findOrFail( $employee_pay_info->employee->id);
        // dd($employee);
        $employee->update(['payment_type' => $request->payment_type]);


        return redirect()->route('employees.ViewPayInfo',['id' => $employee_pay_info->employee_id])->with('success', 'Employee Payment Information updated successfully.');
        
        // return back()->with('success', 'Employee Payment Information updated successfully.');
    }

    

    public function EmpViewPayInfo($id)
    {
        //
        $employee_pay_info = PaymentInfo::where('employee_id', $id)->first();
        $banks = Bank::banksOnly()->get();
        return view('employees.viewpayinfo', compact('employee_pay_info', 'banks'));
    }



    public function EmpSalary($id)
    {
        if(Auth::user()->roleIs(Role::FINANCE_MANAGER, Role::MANAGER))
            {
                $employee = employee::with('salaries.client')->findOrFail($id);
                return view('employees.salaries', compact('employee'));
            }
        else{
            return back();
        }

    }


    public function EmpViewSalaryInfo()
    {
        //
        return view('employees.viewsalaryinfo');
    }   

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreemployeeRequest $request, StorePaymentInfoRequest $payRequest) 
    {
        //
        // dd($request->all());
        // dd(Auth::id());
        $user_id = Auth::id();
        $image = null;
        $tin_number = null;
        $ssnit_number = null;

        if($request->file('image'))
        {
           $image = ($request->file('image'))->store('images', 'public_html_disk');
        }

        if($request->input('tin'))
        {
            $tin_number = $request->input('tin_number');
        }
        if( $request->input('ssnit'))
        {
            $ssnit_number = $request->input('ssnit_number');
        }

        // dd($request->input('tin'), $tin_number, $request->input('ssnit'), $ssnit_number);
        // Same creation path as the bulk upload (App\Support\EmployeeCreator): same approval
        // status by role, employee + payment details in ONE transaction, and TIN / SSNIT
        // written to every place that has the column.
        $employee = \App\Support\EmployeeCreator::create([
            'name' => $request->input('name'),
            'gender' => $request->input('gender'),
            'phone_number' => $request->input('phone_number'),
            'channel' => $request->input('channel'),
            'date_of_birth' => $request->input('date_of_birth'),
            'nia_number' => $request->input('nia_number'),
            'address' => $request->input('address'),
            'marital_status' => $request->input('marital_status'),
            'worker_type' => $request->input('worker_type'),
            'date_of_joining' => $request->input('date_of_joining'),
            'department_id' => $request->input('department_id'),
            'role_id' => $request->input('role_id'),
            'field_id' => $request->input('field_id'),
            'client_id' => $request->input('client_id'),
            'location' => $request->input('location'),
            'tax_button' => $request->input('tin'),
            'tin_number' => $tin_number,
            'ssnit_button' => $request->input('ssnit'),
            'ssnit_number' => $ssnit_number,
            'basic_salary' => $request->input('basic_salary'),
            'allowances' => $request->input('allowances'),
            'payment_type' => $request->input('payment_type'),
            'gurantor_name' => $request->input('gurantor_name'),
            'gurantor_number' => $request->input('gurantor_number'),
            'gurantor_address' => $request->input('gurantor_address'),
            'gurantor_nia_number' => $request->input('gurantor_nia_number'),
            'relationship' => $request->input('relationship'),
            'image' => $image,
        ], [
            'bank_id' => $payRequest->input('bank_id'),
            'acc_number' => $payRequest->input('acc_number'),
            'branch' => $payRequest->input('branch'),
            'branch_code' => $payRequest->input('branch_code'),
        ], Auth::user(), $request->input('staff'));

        return redirect()->route('employees.show',['employee' => $employee->id])->with('success', 'Employee created successfully.');
        //return redirect()->route('employees.index')->with('success', 'Employee created successfully.');

    }

    /**
     * Display the specified resource.
     */
    /** One month of a guard's shifts and overtime, day by day (the panel on his employee page). */
    public function workMonth(\Illuminate\Http\Request $request, employee $employee)
    {
        $m = (string) $request->query('month', '');
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $m), 422, 'Choose a month.');

        return response()->json(\App\Support\Attendance\GuardMonths::month($employee, $m));
    }

    public function show(employee $employee)
    {
        //
        $channels = DB::table('hubtel_channel')->get();
        $Departments = Department::all();
        $Roles = Role::all();
        $Fields = Field::all();
        $clients = Client::all();
        $banks = Bank::banksOnly()->get();

        $user = Auth::user();
        $staff =  User::all();
        $manager = $staff->whereIn('department_id', Department::idsOf(Department::ADMINISTRATION))->whereIn('role_id', Role::idsOf(Role::MANAGER));
        $finance_manager = $staff->whereIn('department_id', Department::idsOf(Department::ACCOUNTS))->whereIn('role_id', Role::idsOf(Role::INVOICE_OFFICER));
        $assign_staff = [];
        // dd($manager);
        if($user->role->name == 'Admin Assistant')
            {
                $assign_staff = $manager;
            }

        if($user->role->name == 'Manager')
            {
                $assign_staff = $finance_manager;
            }


        // Shifts and overtime, month by month (App\Support\Attendance\GuardMonths).
        $workMonths = \App\Support\Attendance\GuardMonths::months($employee);

        return view('employees.show', compact('employee', 'Departments', 'Roles', 'Fields', 'clients', 'banks', 'channels', 'assign_staff', 'workMonths'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(employee $employee)
    {
        //
        // dd($employee);
        $channels = DB::table('hubtel_channel')->get();
        $Departments = Department::all();
        $Roles = Role::all();
        $fieldsAll = Field::all();
        $Fields= null;
        $clients = null;
        $banks = Bank::banksOnly()->get();

        $user = Auth::user();
        $staff =  User::all();
        $manager = $staff->whereIn('department_id', Department::idsOf(Department::ADMINISTRATION))->whereIn('role_id', Role::idsOf(Role::MANAGER));
        $finance_manager = $staff->whereIn('department_id', Department::idsOf(Department::ACCOUNTS))->whereIn('role_id', Role::idsOf(Role::INVOICE_OFFICER));
        $assign_staff = [];
        // dd($manager);
        if($user->role->name == 'Admin Assistant')
            {
                $assign_staff = $manager;
            }

        if($user->role->name == 'Manager')
            {
                $assign_staff = $finance_manager;
            }



        // Offices and clients a new / moved employee can be put in: every office for head office,
        // else the user's office and its sub-offices (App\Support\Offices). The old Tema rule
        // loaded clients number 3 and 7 instead of the clients OF offices 3 and 7.
        $headOffice = $user->role?->name == 'Finance Manager' || $user->role?->name == 'Invoice' || ($user->department?->name == 'HR' && $user->role?->name == 'Manager');
        $officeIds = $headOffice ? null : \App\Support\Offices::idsFor($user);
        $clients = Client::where('status', 'Active')->where('ho_status', 'approved')
            ->when($officeIds !== null, fn ($q) => $q->whereIn('field_id', $officeIds ?: [0]))->get();
        $Fields = $officeIds === null ? $fieldsAll : $fieldsAll->whereIn('id', $officeIds)->values();

        return view('employees.edit', compact('employee', 'Departments', 'Roles', 'Fields', 'clients', 'banks', 'channels', 'assign_staff'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateemployeeRequest $request, employee $employee)
    {
        //
        // dd($request->all());
        if ($request->hasFile('image')) {

            // get current image path to delete old file
            $employee = employee::findOrFail($employee->id);
            $employeeImagePath = $employee?->image; 
            // remove old file — ensure the stored value matches what you saved earlier
            $employeeImagePath = $employeeImagePath ? Storage::disk('public')->path($employeeImagePath) : null;
            // Storage::disk('public')->delete($employee?->image);
            // store returns a string path (or false on failure)
            $path = $request->file('image')->store('images', 'public_html_disk');

            if ($path === false) {
                return back()->withErrors(['image' => 'Failed to store image.']);
            }
            // save the stored path (or use basename($path) if you only store filename)
            // dd($path);
        }

        // $tax_button = null ;
        $tin_number = null;
        // $ssnit_button = null;
        $ssnit_number = null;
        $staff = $request->input('staff');

        if($request->input('tin'))
        {
            $tin_number = $request->input('tin_number');
        }
        if( $request->input('ssnit'))
        {
            $ssnit_number = $request->input('ssnit_number');
        }

        $user_id = Auth::id();
        $employee->image = $path ?? $employee->image;
        $employee->name = $request->input('name');
        $employee->gender = $request->input('gender');
        $employee->phone_number = $request->input('phone_number');
        $employee->channel = $request->input('channel');
        $employee->date_of_birth = $request->input('date_of_birth');
        $employee->nia_number = $request->input('nia_number');
        $employee->address = $request->input('address');
        $employee->marital_status = $request->input('marital_status');
        $employee->worker_type = $request->input('worker_type');
        $employee->date_of_joining = $request->input('date_of_joining');
        $employee->department_id = $request->input('department_id');
        $employee->role_id = $request->input('role_id');
        $employee->field_id = $request->input('field_id');
        $employee->client_id = $request->input('client_id');
        $employee->location = $request->input('location');
        $employee->payment_type = $request->input('payment_type');
        $employee->basic_salary = $request->input('basic_salary');

        $employee->tax_button = $request->input('tin');
        $employee->ssnit_button = $request->input('ssnit');

        $employee->tin_number = $tin_number;
        $employee->ssnit_number = $ssnit_number;

        $employee->allowances = $request->input('allowances');
        $employee->gurantor_name = $request->input('gurantor_name');
        $employee->gurantor_number = $request->input('gurantor_number');
        $employee->gurantor_address = $request->input('gurantor_address');
        $employee->gurantor_nia_number = $request->input('gurantor_nia_number');
        $employee->relationship = $request->input('relationship');


        // A Terminated employee stays Terminated when edited: the approval rules below set
        // "Active" / "Pending", which would silently re-instate them (no status month, no NRRIT
        // record). Re-instating is done with "Re-instate". Same rule as bulk update.
        $statusBeforeEdit = $employee->getOriginal('status');

        if(Auth::user()->roleIs(Role::INVOICE_OFFICER))
            {
                $employee->status = 'Active';
               $employee->ho_status = 'approved';
               $employee->user_id2 = $user_id;
            }
        if(Auth::user()->inDepartment(Department::ADMINISTRATION) && Auth::user()->roleIs(Role::MANAGER))
            {
               $employee->ho_status = 'pending';
               $employee->user_id2 = $staff;
               $employee->status = 'Pending';

               $employee->bran_status = 'approved';
               $employee->user_id1 = $user_id;
            }
        if(Auth::user()->inDepartment(Department::ADMINISTRATION) && Auth::user()->roleIs(Role::ADMIN_ASSISTANT))
            {
               $employee->ho_status = null;
               $employee->bran_status = 'pending';
               $employee->user_id1 = $staff;
               $employee->status = 'Pending';

               $employee->assit_status = 'pending';

            }

        if(Auth::user()->inDepartment(Department::HR) && Auth::user()->roleIs(Role::ADMIN_ASSISTANT))
            {
               $employee->ho_status = null;
               $employee->bran_status = 'pending';
               $employee->user_id1 = $staff;
               $employee->status = 'Pending';

               $employee->assit_status = 'pending';

            }

        // $employee->user_id1 = Auth::id();

        if (\App\Support\EmployeeCreator::keepsStatus($statusBeforeEdit)) {
            $employee->status = $statusBeforeEdit;
        }

        $employee->save();

        return redirect()->route('employees.show',['employee' => $employee])->with('success', 'Employee updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(employee $employee)
    {
        //
        dd($employee);
    }

    
    /**
     * Get All Employees with role of security guard for incoming client.
     */
    public function GuardClient($id)
    {


       $guards =  employee::where('client_id',$id)->whereIn('role_id', Role::idsOf(Role::GUARD))->where('status', 'Active')->get();

       if($guards->isEmpty())
       {
            return back()->with('error', 'Client has no current Guards');
       }

       $client = Client::findOrFail($id);
       $clients = Client::all();

        return view('employees.GuardView', compact('guards', 'clients', 'client'));
    }

    public function GuardReAassign(EmployeeClientRequest $request) 
    {
        // dd($request->all());

        $employees = $request->input('employees', []);
        // $clients = $request->input('client_id', []);
        // $locations = $request->input('location', []);

        // dd($employees, $clients, $locations);
        if (empty($employees)) {
            return back()->with('error', 'No Guard Selected to ReAssign.');
        }

        collect($request->employees)->map(function ($employeeId, $index) use ($request) {

            //  $clients = $request->input('client_id', []);
            //  $locations = $request->input('location', []);

            // update category for the client and month
            $employee = employee::findOrFail($employeeId);
            if ($employee) {
                $employee->client_id = $request->client_id[$index];
                $employee->location = $request->location[$index];
                $employee->save();
            }

            
        });

         return back()->with('success', 'Guard successfully ReAssigned!');  
        

        // // dd($employees);
        // foreach ($employees as $key => $employee)
        // {

        //     // echo $employee .' ' . $clients[$key]. ' ' .$locations[$key] .'<br>';
        //     $employee = employee::findOrFail($employee);
        //     $employee->client_id = $clients[$key];
        //     $alreadyProcessed[] =  $clients[$key];
        //     $employee->location = $locations[$key];
        //     $employee->save();

        //     $employee->update([
        //         'client_id' => $clients[$key],
        //         'location' => $locations[$key],
        //     ]);
        // }

        // if(!empty( $alreadyProcessed))
        // {
        //     return redirect()->route('client.index')->with('success', 'Guard successfully ReAssigned! Client: '. implode(', ', $alreadyProcessed));
        // }
        // // // return back()->with('success', 'Guard successfully ReAssigned!');
   
    }

    public function terminateEmployee(Request $request, $id)
    {
        return $this->changeEmploymentStatus($request, (int) $id, \App\Support\EmployeeMovements::TERMINATION);
    }

    public function employeeReinstate(Request $request, $id)
    {
        return $this->changeEmploymentStatus($request, (int) $id, \App\Support\EmployeeMovements::REINSTATEMENT);
    }

    /**
     * Terminate or re-instate, with the effective date, the reason and who asked.
     * Head office (the invoice officer) decides at once; anyone else's request waits for head office
     * on the pending page (approve = it counts, decline = the employee's status is put back).
     * Recorded in employee_movements (the HR movements report), never in nrrit.
     */
    private function changeEmploymentStatus(Request $request, int $id, string $type)
    {
        $M = \App\Support\EmployeeMovements::class;
        $terminate = $type === $M::TERMINATION;
        $data = $request->validate([
            'effective_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:' . now()->addDays(90)->toDateString()],
            'reason' => $terminate ? ['required', \Illuminate\Validation\Rule::in(array_keys($M::REASONS))] : ['nullable'],
            'note' => [$terminate && $request->input('reason') === 'other' ? 'required' : 'nullable', 'string', 'max:255'],
            'staff' => ['nullable', 'integer', 'exists:users,id'],
        ], [
            'note.required' => 'Say what the reason is when you choose "Other".',
        ]);

        $employee = employee::findOrFail($id);
        $user = Auth::user();
        $name = $employee->name . ' (' . employee_prefix() . ' ' . $employee->id . ')';

        // Only an active employee can be terminated, only a terminated one re-instated, and
        // never while a request of that kind is already waiting.
        if ($terminate ? $employee->status !== 'Active' : $employee->status !== 'Terminated') {
            return back()->with('error', $name . ' is ' . ($employee->status ?: 'not active') . ': '
                . ($terminate ? 'only an Active employee can be terminated.' : 'only a Terminated employee can be re-instated.'));
        }
        if ($M::pending($employee->id, $type)) {
            return back()->with('error', 'A ' . strtolower($M::LABELS[$type]) . ' request for ' . $name . ' is already waiting for head office.');
        }

        // Head office / HR decide at once; anyone else's request waits for them.
        $headOffice = $M::canDecide($user);
        $date = \Carbon\Carbon::parse($data['effective_date'])->toDateString();
        $M::changeStatus($employee, $type, $date, [
            'reason' => $terminate ? $data['reason'] : null,
            'note' => $data['note'] ?? null,
            'source' => $terminate ? 'terminate' : 'reinstate',
        ], $user, isset($data['staff']) ? (int) $data['staff'] : null);

        $what = $terminate ? 'terminated' : 're-instated';

        return redirect()->route('employees.show', $employee->id)->with($terminate ? 'error' : 'success', $headOffice
            ? $name . ' ' . $what . ' with effect from ' . \Carbon\Carbon::parse($date)->format('d M Y') . '.'
            : 'Request to ' . ($terminate ? 'terminate' : 're-instate') . ' ' . $name . ' sent to head office for approval.');
    }

    public function employeesBank()
    {
        // LIST ALL BANKS , EACH WITH ALL EMPLOYEES ASSIGNED TO THAT BANK
        $bankIds = Bank::banksOnly()->pluck('id');
        $banks = Bank::banksOnly()->get();

        // $groupedBankEmployees = PaymentInfo::with('employee') ->whereIn('bank_id', $bankIds)->get()->groupBy('bank_id');

        $groupedBankEmployees = PaymentInfo::whereIn('bank_id', $bankIds)
                                    ->select('bank_id', DB::raw('count(employee_id) as total_employees'))
                                    ->groupBy('bank_id')
                                    ->get();

        // dd($groupedBankEmployees);
        return view('employees.banks', compact('groupedBankEmployees', 'banks'));

    }

    public function employeesBankView($bank_id)
    {
        // dd($bank_id);
        // $bank = Bank::findOrfail($bank_id);
        // $groupedBankEmployees = employee::where('bank_id', $bank_id)->get();
        $groupedBankEmployees = PaymentInfo::with('employee')->where('status', 'Active')->where('bank_id', $bank_id)->get();

        // dd($groupedBankEmployees);

        // foreach($groupedBankEmployees as $employee)
        //     {
        //         echo $employee->employee->name . " / " . $employee . "<br/>";
        //     } 

        return view('employees.bank_view', compact('groupedBankEmployees'));

    }


    public function employeesCash()
    {

        $fields = Field::all(); 

        $groupedCashkEmployees = employee::where('status', 'Active')->where('payment_type', 'Cash')->whereIn('field_id', $fields->pluck('id')->toArray())->groupBy('field_id')->get(['field_id',  DB::raw('COUNT(*) as total_employees')]);

        // dd($groupedCashkEmployees);
        return view('employees.cash', compact('groupedCashkEmployees', 'fields'));

    }

    public function employeesCashView($field_id)
    {

        $groupedCashEmployees = employee::where('status', 'Active')->where('payment_type', 'Cash')->where('field_id', $field_id)->get();

        // dd($groupedCashEmployees);
        return view('employees.cash_view', compact('groupedCashEmployees'));

    }


    public function employeesCashVerify(Request $request)
    {

        // dd($request->all());
         $employeeIds = $request->input('employees', []);
        //  dd($salaryIds);
        if (empty($employeeIds)) {
            return back()->with('error', 'No employee selected MoMo Name and Number Processing.');
        }

        $employees =  employee::findOrFail($request->employees);
        // dd($employees);

        // Each number is checked with Hubtel on the queue (VerifyMomoName), so the page returns at once
        // and a dropped connection to Hubtel is retried instead of stopping the whole batch.
        foreach ($employees as $employee) {
            VerifyMomoName::dispatch($employee->id);
        }

        return back()->with('success', count($employees) . ' MoMo number(s) queued for checking with Hubtel. Reload in a minute to see the names.');


    }

    /** Kept for any caller outside this class; the lookup itself lives in MomoNameCheck (credentials in .env). */
    public function verifyMoMoName($number, $channel)
    {
        return app(MomoNameCheck::class)->check($number, $channel);
    }

    public function employeesPending()
    {
        // ONE list, and every card is counted from it, so the office cards always add up to
        // the total. Pending = waiting for head-office approval: a new recruit, termination
        // or re-instatement whose HO status is still pending (or not set yet).
        // The old queries ended in ->orwhere('ho_status', null) without brackets, which let
        // ANY employee with an empty HO status in (Active ones too), and each card ran its own
        // query, so cards and total could disagree.
        $pendingEmployees = employee::with(['user', 'user1', 'user2', 'department', 'role', 'field', 'client', 'paymentInfo.bank'])
            ->whereIn('status', ['Pending', 'Terminated', 'Re-Instate'])
            ->where(fn ($q) => $q->where('ho_status', 'pending')->orWhereNull('ho_status'))
            ->orderBy('id')
            ->get();

        $inField = fn (array $ids) => $pendingEmployees->filter(fn ($e) => in_array((int) $e->field_id, $ids, true))->values();

        // A card per office (every office, App\Support\Offices) with its pending staff.
        $pendingOffices = \App\Support\Offices::split($pendingEmployees, 'field_id')->map(function ($office) {
            $office->employee = $office->rows;

            return $office;
        });
        // Pending staff with no (or an unknown) field office: counted in the total, so shown too.
        $knownOffices = \App\Models\Field::pluck('id')->map(fn ($id) => (int) $id)->all();
        $employeeNoOffice = $pendingEmployees->reject(fn ($e) => in_array((int) $e->field_id, $knownOffices, true))->values();

        // Head office sees every office; a field office sees its own office and its
        // sub-offices (a Tema officer also sees Shai Hills), one card each.
        $user = Auth::user();
        $seesAllOffices = $user->hasRole(['Invoice', 'Finance Manager']) || ($user->hasRole(['Manager']) && $user->hasPermission('HR'));
        $managed = $seesAllOffices ? [] : \App\Models\Field::managedIds($user->field_id ? (int) $user->field_id : null);
        $visiblePending = $seesAllOffices ? $pendingEmployees : $inField($managed);
        $officeNames = \App\Models\Field::whereIn('id', $managed ?: [0])->pluck('name', 'id');
        $officeCards = collect($managed)->filter(fn ($id) => $officeNames->has($id))
            ->map(fn ($id) => ['name' => $officeNames[$id], 'count' => $inField([$id])->count()])->values();

        // The waiting request behind each row (termination / re-instatement date and reason).
        $pendingMoves = \App\Models\EmployeeMovement::whereIn('employee_id', $visiblePending->pluck('id')->all() ?: [0])
            ->where('status', 'pending')->orderBy('id')->get()->keyBy('employee_id');

        return view('employees.pending', compact('pendingMoves', 'pendingEmployees', 'pendingOffices', 'employeeNoOffice', 'visiblePending', 'officeCards'));
    }


    public function employeesAproval(Request $request)
    {
                // dd($request->all());
         $employeeIds = $request->input('employees', []);
        //  dd($employeeIds);
        if (empty($employeeIds)) {
            return back()->with('error', 'No employee selected !');
        }
        
         $employees =  employee::findOrFail($request->employees);
        //  dd($employees);

        //  foreach ($employees as $employee )
        //     {
        //         $employee->status = 'Active';
        //         $employee->user_id2 = Auth::id();
        //         $employee->save();

        //         DB::table('nrrit')->insert([
        //             'employee_id' =>  $employee->id,
        //             'name' => $employee->name,
        //             'status_month' =>  $employee->date_of_joining,
        //             'status' => 'Active',
        //             'status1' => 'New Recruit',
        //         ]);
        //     }

        $action = $request->input('action_type') ?? $request->input('submit') ?? $request->input('decline'); 

        $alreadyProcessed = [];
        $declined = [];
        $approvedMoves = [];

        $invoice_manager =  User::withRoleKey(Role::INVOICE_OFFICER, Department::ACCOUNTS)->first();
        $user = Auth::user();

        // The buttons on the pending page are shown by role; check the same here, so a
        // decision is never taken by someone who could not see the button.
        $M = \App\Support\EmployeeMovements::class;
        if (in_array($action, ['headOffice', 'decline'], true) && ! $M::canDecide($user)) {
            return back()->with('error', 'Only head office or HR can approve or decline.');
        }
        if ($action === 'branch' && ! ($user->hasRole(['Manager']) && $user->hasPermission('Administration'))) {
            return back()->with('error', 'Only a branch (Administration) manager can give branch approval.');
        }
        if (! in_array($action, ['branch', 'headOffice', 'decline'], true)) {
            return back()->with('error', 'Choose Approve or Decline.');
        }

        // $invoice_manager = $staff->;

        foreach( $employees as $employee)
        {

            if( $action == 'branch' )
                
                {
                    // dd($employee);
                    $exists = employee::where('id', $employee->id)
                        ->where('bran_status', 'approved')
                        ->exists();
                    if ($exists) {
                        $alreadyProcessed[] =  " employee: " . $employee->id;
                        continue;
                    }
                    // update branch to approved, collection to approved and dates.
                    $employee->bran_status = 'approved';
                    $employee->user_id1 = $user->id;
                    $employee->bran_date = now();

                    $employee->assit_status = 'approved';
                    $employee->ho_status = 'pending';
                    $employee->user_id2 =  $invoice_manager?->id ?? $employee->user_id2;

                    $employee->save();
                    // return 'you are a Branch Manager';

                }

            if($action == 'headOffice' )
                {
                    // // dd($client);
                    $exists = employee::where('id', $employee->id)
                        ->where('ho_status', 'approved')
                        ->exists();
                    if ($exists) {
                        $alreadyProcessed[] =  " employee: " . $employee->id;
                        continue;
                    }

                    $employee->ho_status = 'approved';
                    $employee->user_id2 = $user->id;
                    $employee->ho_date = now();

                    // HR movements: approve what was waiting. A re-instatement is a re-instatement,
                    // never a new recruit (nrrit used to log both).
                    $movement = match (true) {
                        $employee->status === 'Re-Instate' => \App\Support\EmployeeMovements::REINSTATEMENT,
                        $employee->status === 'Terminated' => \App\Support\EmployeeMovements::TERMINATION,
                        // An edit of someone already employed also comes back as Pending: that is
                        // approving the edit, not a new recruit (no second hire).
                        in_array($employee->status, ['Pending', null, ''], true)
                            && ! \App\Models\EmployeeMovement::where('employee_id', $employee->id)->where('type', 'hire')->where('status', 'approved')->exists()
                            => \App\Support\EmployeeMovements::HIRE,
                        default => null,
                    };
                    if ($employee->status === 'Pending' || $employee->status === 'Re-Instate' || $employee->status === null || $employee->status === '') {
                        $employee->status = 'Active';
                    }

                    $approved = \Illuminate\Support\Facades\DB::transaction(function () use ($employee, $movement) {
                        $employee->save();

                        return $movement ? \App\Support\EmployeeMovements::approve($employee, $movement) : null;
                    });
                    if ($approved) {
                        $approvedMoves[] = $approved;
                    }

                    // return 'you are at the head office';
                    
                }


            if($action == 'decline' )
                {
                    // A termination / re-instatement request declined by head office: the request
                    // is declined and the employee goes back to the status they had.
                    if (in_array($employee->status, ['Terminated', 'Re-Instate'], true) && $employee->ho_status !== 'approved') {
                        \Illuminate\Support\Facades\DB::transaction(function () use ($employee) {
                            $m = \App\Support\EmployeeMovements::decline($employee);
                            $employee->status = $m?->previous_status ?: ($employee->status === 'Terminated' ? 'Active' : 'Terminated');
                            $employee->ho_status = 'approved';
                            $employee->save();
                        });
                        $declined[] = $employee->name . ' (' . employee_prefix() . ' ' . $employee->id . ')';
                        continue;
                    }

                    $employee->bran_status = 'pending';
                    // $employee->user_id2 = Auth::id();
                    $employee->assit_status = 'pending';
                    $employee->assit_date = now();


                    $employee->save();
                    // return 'you are at the head office Declining'; 

                }



        }



               if (! empty($declined)) {
                   return back()->with('success', 'Request declined; status restored for: ' . implode(', ', $declined) . '.');
               }

               // Say what was approved and where it now shows in the HR movements report.
               $parts = collect($approvedMoves)->groupBy('type')->map(function ($ms, $type) use ($M) {
                   $months = $ms->map(fn ($m) => $m->effective_date?->format('M Y') ?? 'no date')->unique()->implode(', ');

                   $noun = ['hire' => 'new recruit', 'termination' => 'termination', 'reinstatement' => 're-instatement'][$type] ?? $type;

                   return $ms->count() . ' ' . $noun . ($ms->count() === 1 ? '' : 's') . ' (HR movements: ' . $months . ')';
               })->values()->all();
               $msg = $action === 'branch' ? 'Branch approval given; waiting for head office.'
                   : ($parts ? 'Approved: ' . implode('; ', $parts) . '.' : 'Selected employees approved.');
               if ($alreadyProcessed) {
                   $msg .= ' Already approved, skipped:' . implode(',', $alreadyProcessed) . '.';
               }

               return back()->with('success', $msg);


    }



}