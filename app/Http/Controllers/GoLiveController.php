<?php

namespace App\Http\Controllers;

use App\Support\Access\Access;
use App\Support\Company;
use App\Support\GoLive;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Company setup › Reconcile and go live: the old system's figures next to what ISSOBS holds
 * at the cut-over date, receivables by office and age, the Finance Manager's and a
 * Director's sign-off, then go live (opening balances locked). docs/company-setup.md
 */
class GoLiveController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function show()
    {
        $user = Auth::user();

        return view('imports.golive', [
            'controls' => GoLive::controls(),
            'aging' => GoLive::receivablesByOffice(),
            'signatures' => GoLive::signatures(),
            'mySlot' => GoLive::slotFor($user),
            'canEdit' => Access::for($user)->allows('setup.edit'),
            'ready' => GoLive::ready(),
            'waiting' => GoLive::waitingFor(),
            'live' => GoLive::liveSince(),
            'liveBy' => Company::get('golive_by'),
            'cutover' => Company::get('cutover_date'),
        ]);
    }

    /** The old system's figures, as typed by the Finance Manager. */
    public function updateFigures(Request $request)
    {
        abort_unless(Access::for(Auth::user())->allows('setup.edit'), 403, 'Only the Finance Manager can enter the old system\'s figures.');
        abort_if(GoLive::isLive(), 409, 'The company is already live.');

        $rules = [];
        foreach (array_keys(GoLive::CONTROLS) as $key) {
            $rules['control.' . $key] = ['nullable', 'string', 'max:30'];
        }
        $data = $request->validate($rules);
        $values = [];
        $bad = [];
        foreach (array_keys(GoLive::CONTROLS) as $key) {
            $raw = trim((string) ($data['control'][$key] ?? ''));
            $clean = preg_replace('/(?i)gh[s¢₵]|[₵¢,\s]/u', '', $raw);
            if ($raw !== '' && ! is_numeric($clean)) {
                $bad['control.' . $key] = '"' . $raw . '" is not an amount.';
            }
            $values['control_' . $key] = $raw === '' ? '' : (string) round((float) $clean, 2);
        }
        if ($bad) {
            return back()->withErrors($bad)->withInput();
        }
        Company::save($values, Auth::id());

        return redirect()->route('setup.golive')->with('success', GoLive::allMatch()
            ? 'Every figure matches. The Finance Manager and a Director can now sign off.'
            : 'Figures saved.');
    }

    public function sign()
    {
        GoLive::sign(Auth::user());

        return redirect()->route('setup.golive')->with('success', 'Signed off. ' . (GoLive::ready() ? 'Both sign-offs are in: the company can go live.' : 'Waiting for the other sign-off.'));
    }

    public function goLive()
    {
        abort_unless(Access::for(Auth::user())->allows('setup.edit'), 403, 'Only the Finance Manager can take the company live.');
        GoLive::goLive(Auth::user());

        return redirect()->route('setup.golive')->with('success', 'The company is live on ISSOBS. Opening balances are now locked.');
    }
}
