<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\Request;
use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Models\employee;
use App\Models\Field;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Receipts\ClientStatement;
use App\Support\Attendance\ShiftPlans;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ClientController extends Controller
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
     * Display a listing of the resource.
     */
    public function index()
    {
        $user = Auth::user();
        $clients = null;
        $fields = null;
        $totalGuards = null;

        if($user->role->name == 'Invoice' || $user->role->name == 'Finance Manager' || ($user->role->name == 'Manager' && $user->department->name == 'HR' ) )
        {
                $clients = Client::where('status', 'active')->where('ho_status', 'approved')->get();
                $standardClients = $clients->where('state_institution', null)->values();
                $stateClients = $clients->where('state_institution', 1)->values();

                $fields = Field::all();

                $totalGuards = employee::where('department_id', '6')->count();
            // return "You're the Manager";
            return view('clients.index', compact('clients', 'stateClients' ,'standardClients','fields','totalGuards'));


        }elseif($user->field?->name == 'Accra')
        {
            $clients = Client::where('field_id', 1)->where('ho_status', 'approved')->where('status', 'active')->get();
            $standardClients = $clients->where('state_institution', null)->values();
            $stateClients = $clients->where('state_institution', 1)->values();
            // $botweCount = count($clients);
            $totalGuards = employee::where('department_id', '6')->where('field_id', 1)->count();
            return view('clients.index', compact('clients', 'standardClients', 'stateClients'));
            // return "You're in Accra";

        }

        if ($user->field?->name == 'Botwe')
        {

            $clients = Client::where('field_id', 2)->where('ho_status', 'approved')->where('status', 'active')->get();
            $standardClients = $clients->where('state_institution', null)->values();
            $stateClients = $clients->where('state_institution', 1)->values();
            // $botweCount = count($clients);
            $totalGuards = employee::where('department_id', '6')->where('field_id', 2)->count();
            return view('clients.index', compact('clients', 'standardClients', 'stateClients'));

            // return "You're in Botwe";

        }

        if ($user->field?->name == 'Tema')
        {
            $clients = Client::whereIn('field_id', [3,7])->where('ho_status', 'approved')->where('status', 'active')->get();
            $standardClients = $clients->where('state_institution', null)->values();
            $stateClients = $clients->where('state_institution', 1)->values();
            // $botweCount = count($clients);
            $totalGuards = employee::where('department_id', '6')->whereIn('field_id', [3,7])->count();
            return view('clients.index', compact('clients', 'standardClients', 'stateClients'));
            // return "You're in Tema";

        }

        if ($user->field?->name == 'Takoradi')
        {
            $clients = Client::where('field_id', 4)->where('ho_status', 'approved')->where('status', 'active')->get();
            $standardClients = $clients->where('state_institution', null)->values();
            $stateClients = $clients->where('state_institution', 1)->values();
            // $botweCount = count($clients);
            $totalGuards = employee::where('department_id', '6')->where('field_id', 4)->count();
            return view('clients.index', compact('clients', 'standardClients', 'stateClients'));
            // return "You're in Takoradi";
        }

        if ($user->field?->name == 'Koforidua')
        {
            $clients = Client::where('field_id', 5)->where('ho_status', 'approved')->where('status', 'active')->get();
            $standardClients = $clients->where('state_institution', null)->values();
            $stateClients = $clients->where('state_institution', 1)->values();
            // $botweCount = count($clients);
            $totalGuards = employee::where('department_id', '6')->where('field_id', 5)->count();
            return view('clients.index', compact('clients', 'standardClients', 'stateClients'));
            // return "You're in Koforidua";
        }

        if ($user->field?->name == 'Kumasi')
        {
            $clients = Client::where('field_id', 6)->where('ho_status', 'approved')->where('status', 'active')->get();
            $standardClients = $clients->where('state_institution', null)->values();
            $stateClients = $clients->where('state_institution', 1)->values();
            // $botweCount = count($clients);
            $totalGuards = employee::where('department_id', '6')->where('field_id', 6)->count();
            return view('clients.index', compact('clients', 'standardClients', 'stateClients'));
            // return "You're in Kumasi";

        }

    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
        $fields = null;
        $fieldsAll = Field::all();
        $user =  Auth::user();

        $staff =  User::all();
        $manager = $staff->where('department_id', '7')->where('role_id', '3');
        $invoice_manager = $staff->where('department_id', '1')->where('role_id', '1');
        $assign_staff = [];

        if($user->role->name == 'Admin Assistant')
            {
                $assign_staff = $manager;
            }

        if($user->role->name == 'Manager')
            {
                $assign_staff = $invoice_manager;
            }

        // dd($fieldsAll);
        // if($user->role?->name == 'Finance Manager')
        // {
            
        // }
        foreach($fieldsAll as $field )
        {
            if( $user->role?->name == 'Finance Manager' || $user->role?->name == 'Invoice' || ($user->department?->name == 'HR' && $user->role?->name == 'Manager') )
            {
                $fields = $fieldsAll;
                break;
            }
            if($user->field_id == '3')
            {
                $fields = $fieldsAll->whereIn('id', ['3','7'])->values();
                break;
            }
            if($field->name == $user->field?->name)
            {
                $fields[] = $field;
            }
        }
        // dd($fields);
        // foreach($fields as $field)
        //     {
        //         echo $field->name . "<br>";
        //     }

        return view('clients.create', compact('fields', 'assign_staff'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreClientRequest $request)
    {
        //
        // dd($request->all());
           $user_id = Auth::id();

           $client = new Client();
           $client->name = $request->name;
           $client->phone_number = $request->phone_number;
           $client->phone_number1 = $request->phone_number1;
           $client->email = $request->email;
           $client->auto_apply_credit = $request->boolean('auto_apply_credit', true);
           $client->business_name = $request->business_name;
           $client->address = $request->address;
           $client->field_id = $request->field_id;
           $client->branch = $request->branch;
           $client->rate = $request->rate;
           $client->guards = $request->guards;
           $client->start_date = $request->start_date;
           $client->scope_of_work = $request->scope_of_work;
           $client->state_institution = $request->state_institution;
           $client->user_id = $user_id;


            if(Auth::user()->role?->id == '1')
                {
                    // return "You are at head office";
                $client->status = 'active';
                $client->ho_status = 'approved';
                $client->user_id2 = $user_id;
                }
            if(Auth::user()->department?->id == '7' && Auth::user()->role?->id == '3')
                {
                    // return "You are a Manager";
                $client->status = 'pending';
                $client->ho_status = 'pending';
                $client->user_id2 = $request->staff;

                $client->bran_status = 'approved';
                $client->user_id1 = $user_id;
                }
            if(Auth::user()->department?->id == '7' && Auth::user()->role?->id == '27')
                {
                    // return "You are an Admin Assistance";
                $client->status = 'pending';
                $client->bran_status = 'pending';
                $client->user_id1 = $request->staff;
                $client->coll_status = 'pending';

                }
            $client->save();

            // Guards required per shift, from the contract's start month.
            ShiftPlans::save($client, $request->validated(), $client->start_date ?? now(), $user_id);

        return redirect('clientPending')->with('info', $client->id. ' '.'Client Added Sucessfully, awaiting approval !.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Client $client)
    {
        $total_invoice_amount = Invoice::where('client_id', $client->id)->sum('total');
        $outstanding = Invoice::where('client_id', $client->id)->where('status', 'unpaid')->sum('total');
        $balance_outstanding = Invoice::where('client_id', $client->id)->where('balance', '>', 0.00)->where('status', 'uncompleted')->sum('balance');

        $total_wth_amount = Receipt::where('client_id', $client->id)->sum('wht_amount');
        $total_wth_amount_received = Receipt::where('client_id', $client->id)->sum('amount_received');

        // dd($outstanding, $balance_outstanding);
        // $receipts = Receipt::where('client_id', $client->id)->get();
        // $receiptsCount = count($receipts);

        // The old transactions table is no longer read for the client page: the Account tab
        // shows the client ledger (same lines as the statement of account).
        $transactions = collect();
        $transactionsCount = 0;

        // Same figures as the statement of account (invoices, receipts once each, credit).
        $account = app(ClientStatement::class)->summary($client);

        // Staffing this month and last month (StaffingMonth): plan, posted, short or not.
        $staffing = \App\Support\Attendance\StaffingMonth::forClients([$client->id], now())->first();
        $staffingLast = \App\Support\Attendance\StaffingMonth::forClients([$client->id], now()->subMonthNoOverflow())->first();

        return view('clients.show', compact('client','transactionsCount', 'outstanding', 'balance_outstanding', 'transactions', 'total_invoice_amount', 'total_wth_amount', 'total_wth_amount_received', 'account', 'staffing', 'staffingLast'));
    }



    /**
     * Display a listing of the resource.
     */
    public function clientPending()
    {
  
        $user = Auth::user();
        $clients = null;
        $fields = null;
        $totalGuards = null;
    
    
         if($user->role->name == 'Invoice' || $user->role->name == 'Finance Manager' || ($user->role->name == 'Manager' && $user->department->name == 'HR' ) )
        {
                $clients = Client::where('status', '!=','active')->where(fn ($q) => $q->where('ho_status', 'pending')->orWhereNull('ho_status'))->get();


                $fields = Field::all();

                $totalGuards = employee::where('department_id', '6')->count();
            // return "You're the Manager";
            return view('clients.pending', compact('clients','fields','totalGuards'));


        }elseif($user->field?->name == 'Accra')
        {
            $clients = Client::where('field_id', 1)->where('status', '!=','active')->where(fn ($q) => $q->where('ho_status', 'pending')->orWhereNull('ho_status'))->get();

            $totalGuards = employee::where('department_id', '6')->where('field_id', 1)->count();
            return view('clients.pending', compact('clients'));
            // return "You're in Accra";

        }

        if ($user->field?->name == 'Botwe')
        {

            $clients = Client::where('field_id', 2)->where('status', '!=','active')->where(fn ($q) => $q->where('ho_status', 'pending')->orWhereNull('ho_status'))->get();

            $totalGuards = employee::where('department_id', '6')->where('field_id', 2)->count();
            return view('clients.pending', compact('clients'));

            // return "You're in Botwe";

        }

        if ($user->field?->name == 'Tema')
        {
            $clients = Client::whereIn('field_id', [3,7])->where('status', '!=','active')->where(fn ($q) => $q->where('ho_status', 'pending')->orWhereNull('ho_status'))->get();

            $totalGuards = employee::where('department_id', '6')->whereIn('field_id', [3,7])->count();
            return view('clients.pending', compact('clients'));
            // return "You're in Tema";

        }

        if ($user->field?->name == 'Takoradi')
        {
            $clients = Client::where('field_id', 4)->where('status', '!=','active')->where(fn ($q) => $q->where('ho_status', 'pending')->orWhereNull('ho_status'))->get();

            $totalGuards = employee::where('department_id', '6')->where('field_id', 4)->count();
            return view('clients.pending', compact('clients'));
            // return "You're in Takoradi";
        }

        if ($user->field?->name == 'Koforidua')
        {
            $clients = Client::where('field_id', 5)->where('status', '!=','active')->where(fn ($q) => $q->where('ho_status', 'pending')->orWhereNull('ho_status'))->get();

            $totalGuards = employee::where('department_id', '6')->where('field_id', 5)->count();
            return view('clients.pending', compact('clients'));
            // return "You're in Koforidua";
        }

        if ($user->field?->name == 'Kumasi')
        {
            $clients = Client::where('field_id', 6)->where('status', '!=','active')->where(fn ($q) => $q->where('ho_status', 'pending')->orWhereNull('ho_status'))->get();

            $totalGuards = employee::where('department_id', '6')->where('field_id', 6)->count();
            return view('clients.pending', compact('clients'));
            // return "You're in Kumasi";

        }

 
    }


    /**
     * Display a listing of the resource.
     */
    public function clientTerminated()
    {

        $user = Auth::user();
        $clients = null;
        $fields = null;
        $totalGuards = null;
    
    
         if($user->role->name == 'Invoice' || $user->role->name == 'Finance Manager' || ($user->role->name == 'Manager' && $user->department->name == 'HR' ) )
        {
                $clients = Client::where('status', 'terminated')->where('ho_status', 'approved')->get();


                $fields = Field::all();

                $totalGuards = employee::where('department_id', '6')->count();
            // return "You're the Manager";
            return view('clients.terminate', compact('clients','fields','totalGuards'));


        }elseif($user->field?->name == 'Accra')
        {
            $clients = Client::where('field_id', 1)->where('status', 'terminated')->where('ho_status', 'approved')->get();

            $totalGuards = employee::where('department_id', '6')->where('field_id', 1)->count();
            return view('clients.terminate', compact('clients'));
            // return "You're in Accra";

        }

        if ($user->field?->name == 'Botwe')
        {

            $clients = Client::where('field_id', 2)->where('status', 'terminated')->where('ho_status', 'approved')->get();

            $totalGuards = employee::where('department_id', '6')->where('field_id', 2)->count();
            return view('clients.terminate', compact('clients'));

            // return "You're in Botwe";

        }

        if ($user->field?->name == 'Tema')
        {
            $clients = Client::whereIn('field_id', [3,7])->where('status', 'terminated')->where('ho_status', 'approved')->get();

            $totalGuards = employee::where('department_id', '6')->whereIn('field_id', [3,7])->count();
            return view('clients.terminate', compact('clients'));
            // return "You're in Tema";

        }

        if ($user->field?->name == 'Takoradi')
        {
            $clients = Client::where('field_id', 4)->where('status', 'terminated')->where('ho_status', 'approved')->get();

            $totalGuards = employee::where('department_id', '6')->where('field_id', 4)->count();
            return view('clients.terminate', compact('clients'));
            // return "You're in Takoradi";
        }

        if ($user->field?->name == 'Koforidua')
        {
            $clients = Client::where('field_id', 5)->where('status', 'terminated')->where('ho_status', 'approved')->get();

            $totalGuards = employee::where('department_id', '6')->where('field_id', 5)->count();
            return view('clients.terminate', compact('clients'));
            // return "You're in Koforidua";
        }

        if ($user->field?->name == 'Kumasi')
        {
            $clients = Client::where('field_id', 6)->where('status', 'terminated')->where('ho_status', 'approved')->get();

            $totalGuards = employee::where('department_id', '6')->where('field_id', 6)->count();
            return view('clients.terminate', compact('clients'));
            // return "You're in Kumasi";

        }





    }


    /**
     * Display a listing of the resource.
     */

    public function clientAproval(Request $request)
    {
        // dd($request->all());
        
        //  $clientIds = $request->input('clients', []);
        // //  dd($clientIds);
        // if (empty($clientIds)) {
        //     return back()->with('error', 'No client selected !');
        // }
        
        //  $clients =  Client::findOrFail($request->clients);
        // //  dd($clients);

        //  foreach ($clients as $client )
        //     {
        //         $client->status = 'active';
        //         $client->user_id = Auth::id();
        //         $client->save();

        //     }

    
        $action = $request->input('action_type') ?? $request->input('submit') ?? $request->input('decline');
        // dd($submitValue);
         $clientIds = $request->input('clients', []);
        //  dd($clientIds);
        if (empty($clientIds)) {
            return back()->with('error', 'No client selected !');
        }
        
         $clients =  Client::findOrFail($request->clients);
        //  dd($receipts);
        $alreadyProcessed = [];

        $invoice_manager =  User::where('department_id', '1')->where('role_id', '1')->first();
        $user = Auth::user();

        // $invoice_manager = $staff->;

        foreach( $clients as $client)
        {


            if( $action == 'branch' )
                
                {
                    // dd($client);
                    $exists = Client::where('id', $client->id)
                        ->where('bran_status', 'approved')
                        ->exists();
                    if ($exists) {
                        $alreadyProcessed[] =  " client: " . $client->id;
                        continue;
                    }
                    // update branch to approved, collection to approved and dates.
                    $client->bran_status = 'approved';
                    $client->user_id1 = $user->id;
                    $client->bran_date = now();

                    $client->coll_status = 'approved';
                    $client->ho_status = 'pending';
                    $client->user_id2 =  $invoice_manager->id;

                    $client->save();
                    // return 'you are a Branch Manager';

                }

            if($action == 'headOffice' )
                {
                    // // dd($client);
                    $exists = Client::where('id', $client->id)
                        ->where('ho_status', 'approved')
                        ->exists();
                    if ($exists) {
                        $alreadyProcessed[] =  " client: " . $client->id;
                        continue;
                    }
                    // update branch to approved, collection to approved and dates.
                    // $client->bran_status = 'approved';
                    // $client->user_id2 = Auth::id();
                    // $client->bran_date = now();

                    // $client->coll_status = 'approved';
                    $client->ho_status = 'approved';
                    $client->user_id2 = $user->id;
                    $client->ho_date = now();

                    if($client->status == 'pending' || $client->status == 're-instate')
                    {
                        $client->status = 'active';

                    }

                    if($client->status == 'terminated')
                    {
                        $client->status = 'terminated';

                    }
                    

                    // $client->status = 'active';
                    // $client->user_id = Auth::id();


                    $client->save();

                    // return 'you are at the head office';
                    
                }


            if($action == 'decline' )
                {
                    //                     // dd($client);
                    // $exists = Client::where('id', $client->id)
                    //     ->where('bran_status', 'approved')
                    //     ->exists();
                    // if ($exists) {
                    //     $alreadyProcessed[] =  " client: " . $client->id;
                    //     continue;
                    // }
                    // update branch to approved, collection to approved and dates.
                    $client->bran_status = 'pending';
                    // $client->user_id2 = Auth::id();
                    $client->coll_status = 'pending';
                    $client->coll_date = now();


                    $client->save();
                    // return 'you are at the head office Declining'; 

                }



        }

               return back()->with('success', 'Selected Clients or Client Has Been Approved !.');
    }

    /**
     * Client statement of account (optionally for a date range ?from=YYYY-MM-DD&to=YYYY-MM-DD).
     * Built from invoices, receipts and credit applications — see
     * App\Services\Receipts\ClientStatement for the rules.
     */
    public function statementOfAccount(Request $request, Client $client, ClientStatement $statements)
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $statement = $statements->build(
            $client,
            $request->filled('from') ? Carbon::parse($request->input('from')) : null,
            $request->filled('to') ? Carbon::parse($request->input('to')) : null,
        );

        $sends = \App\Models\StatementSend::with('user')->where('client_id', $client->id)->latest()->take(5)->get();
        $pdfAvailable = \App\Services\Receipts\StatementPdf::available();

        return view('clients.statement', compact('client', 'statement', 'sends', 'pdfAvailable'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Client $client)
    {
        // dd($client);
        $fields = Field::all();
        $categories = ['Category A', 'Category B', 'Category C', 'Category D']; 
        // Employees assigned to this client (based on employee.client_id)
        // $attachedEmployees = employee::where('client_id', $client->id)->where('status', 'Active')->get();

        // Available employees (not assigned to this client) — limit to guards (department_id = 6) and active status
        // $availableEmployees = employee::where(function($q) use ($client) {
        //     $q->where('client_id', '!=', $client->id)->orWhereNull('client_id');
        // })->where('department_id', 6)->where('status', 'Active')->get();
        $user = Auth::user();
        $staff =  User::all();
        $manager = $staff->where('department_id', '7')->where('role_id', '3');
        $finance_manager = $staff->where('department_id', '1')->where('role_id', '1');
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

        return view('clients.edit', compact('client', 'fields', 'categories', 'staff', 'assign_staff'));
    }


    /**
     * Attach selected employees to a client (sets employee.client_id and pivot attach).
     */
    public function attachEmployees(\Illuminate\Http\Request $request, Client $client)
    {
        $employeeIds = $request->input('employees', []);
        if (empty($employeeIds)) {
            return back()->with('error', 'No employee selected to attach.');
        }

        foreach ($employeeIds as $id) {
            $emp = employee::find($id);
            if ($emp) {
                // set direct client_id for compatibility with existing code
                $emp->client_id = $client->id;
                $emp->save();
                // ensure pivot reflects association
                $emp->clients()->syncWithoutDetaching([$client->id]);
            }
        }

        return back()->with('success', 'Selected employees attached to client.');
    }


    /**
     * Detach selected employees from a client (removes pivot and clears employee.client_id where matching).
     */
    public function detachEmployees(\Illuminate\Http\Request $request, Client $client)
    {
        $employeeIds = $request->input('employees', []);
        if (empty($employeeIds)) {
            return back()->with('error', 'No employee selected to detach.');
        }

        foreach ($employeeIds as $id) {
            $emp = employee::find($id);
            if ($emp) {
                // remove pivot
                $emp->clients()->detach([$client->id]);
                // if the employee's client_id equals this client, clear it
                if ($emp->client_id == $client->id) {
                    $emp->client_id = null;
                    $emp->save();
                }
            }
        }

        return back()->with('success', 'Selected employees detached from client.');
    }

        /**
     * Terminate the specified resource in storage.
     */
    public function terminateClient(Request $request, int $id)
    {
        // dd($request->status_date);
        $month = Carbon::parse($request->status_date);
        $client = Client::findOrFail($id);
        $client->status = 'terminated';
        $client->status_date = $month->format('Y-m-d');
        $user_id = Auth::id();

        if(Auth::user()->role?->id == '1')
            {
                // return "You are at head office";
            // $client->status = 'terminated';

            $client->ho_status = 'approved';
            $client->ho_date = $month->format('Y-m-d');
            $client->user_id2 = $user_id;
            $client->save();

            return redirect('clientTerminated')->with('info', $client->id. ' '.'Client Has Been Terminated !.');

            }
        if(Auth::user()->department?->id == '7' && Auth::user()->role?->id == '3')
            {
                // return "You are a Manager";
            // $client->status = 'pending';

            $client->ho_status = 'pending';
            $client->user_id2 = $request->staff;

            $client->bran_status = 'approved';
            $client->bran_date = $month->format('Y-m-d');
            $client->user_id1 = $user_id;
            $client->save();

            return redirect('clientPending')->with('info', $client->id. ' '.'Client Has Been Re-Instated, now at pending Waiting for approval from head office!.');

            }



        // return  back()->with('info', 'Client Terminated Successfully');

    }


    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateClientRequest $request, Client $client)
    {
        // dd($request->all());
        $client->update($request->except(['day_guards', 'night_guards', 'day_start', 'day_end', 'night_start', 'night_end', 'effective_month', 'plan_note', 'guards']));

        // Shift plan: saved only when the guard numbers were filled in and something changed.
        if ($request->filled('day_guards') || $request->filled('night_guards')) {
            $month = $request->input('effective_month') ?: now()->format('Y-m');
            $current = ShiftPlans::forMonth($client->id, $month);
            $new = $request->only(['day_guards', 'night_guards', 'day_start', 'day_end', 'night_start', 'night_end']);
            $changed = ! $current
                || (int) $current->day_guards !== (int) ($new['day_guards'] ?? 0)
                || (int) $current->night_guards !== (int) ($new['night_guards'] ?? 0)
                || collect(['day_start', 'day_end', 'night_start', 'night_end'])
                    ->contains(fn ($k) => ShiftPlans::time($new[$k] ?? null, $current->{$k}) !== $current->{$k});
            if ($changed) {
                ShiftPlans::save($client, $new, $month, Auth::id());
            }
        }

        return redirect('client')->with('info', $client->id. ' '.'Client Updated Sucessfully');

    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Client $client)
    {
        //->orWhere('status', 'uncompleted')
        $invoice = Invoice::where('client_id', $client->id)->where('status', 'unpaid')->get();
        // dd($invoice);
        if($invoice->isNotEmpty())
        {
            // dd($invoice);
            return back()->with('warning', 'Client Have an Unpaid Invoice');
        }else{

            $client->delete();
            return back()->with('error', 'Client Deleted Successfully');

        }

    }


    /**
     * Attach Guards to Cleint.
     */
    public function clientAttachGuards($client_id)
    {
    //    $guards =  employee::where('client_id',$id)->where('department_id', 6)->where('status', 'Active')->get();

    //    if($guards->isEmpty())
    //    {
    //         return back()->with('error', 'Client has no current Guards');
    //    }

    //    $clients = $guards->isNotEmpty() ? Client::all() : null ;

        return view('clients.GuardView');
    
    }

    public function clientReinstate(Request $request, int $id)
    {
        // dd($request->all(), $id);
        $month = Carbon::parse($request->status_date)->format('Y-m-d');
        // dd($month);
        $client = Client::findOrFail($id);
        $client->status_date = $month;
        $user_id = Auth::id();

        if(Auth::user()->role?->id == '1')
            {
                // return "You are at head office";
            $client->status = 'active';

            $client->ho_status = 'approved';
            $client->ho_date = $month;
            $client->user_id2 = $user_id;
            }
        if(Auth::user()->department?->id == '7' && Auth::user()->role?->id == '3')
            {
                // return "You are a Manager";
            $client->status = 're-instate';

            $client->ho_status = 'pending';
            $client->user_id2 = $request->staff;

            $client->bran_status = 'approved';
            $client->bran_date = $month;
            $client->user_id1 = $user_id;
            }


        $client->save();

        // return back()->with('success', 'Selected Client Has Been Re-Instated, now at pending !.');
        return redirect('clientPending')->with('info', $client->id. ' '.'Client Has Been Re-Instated, now at pending !.');
   
    }

}
