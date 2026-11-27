<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Http\Requests\StoreTransactionRequest;
use App\Http\Requests\UpdateTransactionRequest;
use Illuminate\Support\Facades\Auth;

class TransactionController extends Controller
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

    public function index()
    {
        // Unchecked transactions, one tab per office the user may see: every office for head
        // office, else theirs and its sub-offices (App\Support\Offices).
        $user = Auth::user();
        $only = $user->hasRole(['Finance Manager', 'Invoice']) ? null : \App\Support\Offices::idsFor($user);
        $transactions = Transaction::with('client')->whereNull('checks')
            ->when($only !== null, fn ($q) => $q->whereHas('client', fn ($c) => $c->whereIn('field_id', $only ?: [0])))
            ->get();

        $offices = \App\Support\Offices::split($transactions, 'client.field_id', $only)
            ->map(function ($office) {
                $office->count = $office->rows->count();

                return $office;
            });

        return view('transactions.index', compact('offices'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTransactionRequest $request)
    {
        //


    }

    /**
     * Display the specified resource.
     */
    public function show(Transaction $transaction)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Transaction $transaction)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTransactionRequest $request, Transaction $transaction)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Transaction $transaction)
    {
        //
    }
}
