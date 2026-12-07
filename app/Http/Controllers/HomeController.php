<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Field;
use App\Models\User;
use App\Models\Role;
use App\Support\Dashboards\DashboardContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Policies\UserPolicy;
use App\Support\Access\Access;

class HomeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the application dashboard: the Accounts, HR or Operations dashboard for the
     * user's department (see DashboardController), the System dashboard for System users.
     */
    public function index(Request $request)
    {
        $user = Auth::user();

        if ($user->inDepartment(Department::GUEST)) {
            return view('auth.login');
        }

        if ($user->inDepartment(Department::SYSTEM)) {
            // The old system.dashboard view was given no data (500 "Undefined variable
            // $sum_invoices"). System users open on the System console.
            return redirect()->route('system.index');
        }

        $board = DashboardContext::homeBoardFor($user);
        if ($board === null) {
            // No dashboard for this department (as before): send them somewhere useful instead of a blank page.
            $boards = DashboardContext::boardsFor($user);
            abort_if(! $boards, 403, 'Your role has no access yet. Whoever manages access can tick what it may see on the Access screen.');
            $board = $boards[0];
        }

        return app(DashboardController::class)->show($request, $board);
    }

    public function showAllStaffs()
    {
        $this->authorize('viewAny', User::class);
        $users = User::with(['department', 'role', 'field'])->get();
        $UsersCount = count($users);
        return view('users.index', compact('users', 'UsersCount'));
    }


    public function staffProfile($id)
    {
        // dd($id);
        $user = User::findOrFail($id);
        $this->authorize('view', $user);
        if ($user->inDepartment(\App\Models\Department::ACCOUNTS)) {
            return view('sales.userProfile', compact('user'));
        }

        return view('hr.userProfile', compact('user'));
    }

    public function staffProfileImage(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $this->authorize('update', $user);

        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ]);

        // dd($user);
        // delete old image
        if ($user->path) {
            Storage::disk('public')->delete($user->path);
        }
        $user->path   = $request->file('image')->store('images', 'public_html_disk');
        $user->save();

        return back()->with('success', 'Staff Image Updated Successfully');

    }


    public function show($id)
    {
        $user = User::findOrFail($id);
        $this->authorize('view', $user);

        return view('hr.userProfile', compact('user'));
    }

    public function edit($id)
    {
        $user = User::findOrFail($id);
        $this->authorize('update', $user);
        $Departments = Department::all();
        $Roles = Role::all();
        $fields = Field::all();
        return view('users.edit', compact('user', 'Departments', 'Roles', 'fields'));
    }


    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $this->authorize('update', $user);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone_number' => ['required', 'min:10', 'max:10'],
            'gender' => ['nullable', 'string', 'max:20'],
        ]);

        // Department, role and office only by someone who manages staff, and never your own.
        // (Before, the whole request was saved, so anyone could make themselves Finance Manager.)
        if ($request->user()->can('changeAccess', $user)) {
            $data += $this->validatedAccessFields($request);
        }

        $user->fill($data);
        $accessChanged = $user->isDirty(['department_id', 'role_id', 'field_id']);
        $user->save();
        if ($accessChanged) {
            Access::flush();
        }

        return back()->with('info', 'Staff Details Updated Successfull');
    }

    /** department_id / role_id / field_id from the request: must exist, System only by System users. */
    private function validatedAccessFields(Request $request): array
    {
        $fields = $request->validate([
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'field_id' => ['nullable', 'integer', 'exists:fields,id'],
        ]);

        if (! UserPolicy::mayAssignDepartment($request->user(), $fields['department_id'])) {
            throw ValidationException::withMessages(['department_id' => 'Only System users can put someone in the System department.']);
        }

        return $fields;
    }

    public function staffPasswordReset(Request $request, $id)
    {
        // dd($request->all());
        $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            // 'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::findOrFail($id);
        $this->authorize('resetPassword', $user);
        $pwd = Hash::make($request->input('password'));
        // $user->update(['password', $pwd]);
        // dd($user);
        $user->password = $pwd;
        $user->save();

        return back()->with('success', 'Staff Password Updated Successfully');

    }

    public function staffCreate()
    {
        $this->authorize('create', User::class);
        $Departments = Department::all();
        $Roles = Role::all();
        $fields = Field::all();
        return view('users.create', compact('Departments', 'Roles', 'fields'));
    }

    public function store(Request $request)
    {
        $this->authorize('create', User::class);
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'phone_number' => ['required', 'min:10', 'max:10'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $access = $this->validatedAccessFields($request);

        $user = new User();
        $user->name = $request->input('name');
        $user->email = $request->input('email');
        $user->phone_number = $request->input('phone_number');
        $user->gender = $request->input('gender');
        $user->department_id = $access['department_id'];
        $user->role_id = $access['role_id'];
        $user->field_id = $access['field_id'] ?? null;
        $user->password = Hash::make($request->input('password'));
        $user->save();

        return redirect('staff')->with('info', 'New User Created Successfully');
    }


}
