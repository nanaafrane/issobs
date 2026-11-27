<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFieldRequest;
use App\Http\Requests\UpdateFieldRequest;
use App\Models\Bank;
use App\Models\Field;
use App\Support\Offices;
use Illuminate\Support\Facades\Auth;

/**
 * Field offices. A new office (or sub-office) appears on every page that works per office
 * (App\Support\Offices); a sub-office is run by its parent office's people.
 */
class FieldController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $Locations = Offices::ordered()->load(['bank', 'user', 'parent']);
        $LocationsCount = count($Locations);
        $parents = Field::whereNull('parent_field_id')->orderBy('name')->get();
        $banks = Bank::banksOnly()->orderBy('name')->get();

        return view('locations.index', compact('Locations', 'LocationsCount', 'parents', 'banks'));
    }

    /** The add form is on the list page. (This used to create an empty office.) */
    public function create()
    {
        return redirect()->route('field.index');
    }

    public function store(StoreFieldRequest $request)
    {
        $field = new Field();
        $field->name = trim($request->input('name'));
        $field->parent_field_id = $request->input('parent_field_id') ?: null;
        $field->bank_id = $request->input('bank_id') ?: null;
        $field->user_id = Auth::id();
        $field->save();
        Offices::flush();

        return redirect()->route('field.index')->with('success', "Field office {$field->name} added. It now appears on every office page and report.");
    }

    public function show(Field $field)
    {
        return redirect()->route('field.edit', $field);
    }

    public function edit(Field $field)
    {
        $banks = Bank::banksOnly()->orderBy('name')->get();
        $parents = Field::whereNull('parent_field_id')->whereKeyNot($field->id)->orderBy('name')->get();
        $hasChildren = Field::where('parent_field_id', $field->id)->exists();

        return view('locations.edit', compact('field', 'banks', 'parents', 'hasChildren'));
    }

    public function update(UpdateFieldRequest $request, Field $field)
    {
        $field->name = trim($request->input('name'));
        $field->bank_id = $request->input('bank_id') ?: null;
        if ($request->exists('parent_field_id')) {
            $field->parent_field_id = $request->input('parent_field_id') ?: null;
        }
        $field->save();
        Offices::flush();

        return redirect()->route('field.index')->with('success', 'Field Office has been successfully updated!');
    }

    /** Only an office nothing belongs to any more: no users, clients, staff, records or sub-offices. */
    public function destroy(Field $field)
    {
        $usage = Offices::usage($field);
        if ($usage) {
            $list = collect($usage)->map(fn ($n, $t) => "$n " . str_replace('_', ' ', $t))->implode(', ');

            return back()->with('error', "{$field->name} cannot be deleted: it still has $list. Move them to another office first.");
        }

        $field->delete();
        Offices::flush();

        return back()->with('success', 'Field Office has been successfully deleted!');
    }
}
