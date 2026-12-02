<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Support\Access\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * WHT before go-live: withholding tax (and 7% VAT) clients deducted in the old system on
 * invoices still open at the cut-over date, with the certificate for each. Blank certificate
 * = still to collect from the client. Filled in by the open invoices import; certificates
 * are recorded here as they come in. docs/company-setup.md
 */
class OpeningBalancesController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function whtCertificates(Request $request)
    {
        $show = $request->query('show') === 'all' ? 'all' : 'to_collect';
        $base = Invoice::where('origin', Invoice::OPENING)
            ->where(fn ($q) => $q->where('wht_before_golive', '>', 0)->orWhere('vat7_before_golive', '>', 0));

        $rows = (clone $base)
            ->when($show === 'to_collect', fn ($q) => $q->where('wht_before_golive', '>', 0)
                ->where(fn ($w) => $w->whereNull('wht_certificate_ref')->orWhere('wht_certificate_ref', '')))
            ->with('client:id,code,name,business_name,branch')
            ->orderBy('client_id')->orderBy('invoice_month')->get();

        $all = (clone $base)->get(['wht_before_golive', 'vat7_before_golive', 'wht_certificate_ref']);
        $toCollect = $all->filter(fn ($i) => (float) $i->wht_before_golive > 0 && ! $i->wht_certificate_ref);

        return view('imports.wht_certificates', [
            'rows' => $rows,
            'show' => $show,
            'canEdit' => Access::for(Auth::user())->allows('setup.edit'),
            'totals' => [
                'wht' => round((float) $all->sum('wht_before_golive'), 2),
                'vat7' => round((float) $all->sum('vat7_before_golive'), 2),
                'to_collect' => round((float) $toCollect->sum('wht_before_golive'), 2),
                'to_collect_count' => $toCollect->count(),
                'count' => $all->count(),
            ],
        ]);
    }

    public function updateWhtCertificate(Request $request, Invoice $invoice)
    {
        abort_unless(Access::for(Auth::user())->allows('setup.edit'), 403, 'Only the Finance Manager can record WHT certificates.');
        abort_unless($invoice->isOpening() && (float) $invoice->wht_before_golive > 0, 404);

        $data = $request->validate(['wht_certificate_ref' => ['nullable', 'string', 'max:60']], [], ['wht_certificate_ref' => 'certificate number']);
        $invoice->wht_certificate_ref = trim((string) ($data['wht_certificate_ref'] ?? '')) ?: null;
        $invoice->save();

        return back()->with('success', $invoice->wht_certificate_ref
            ? 'Certificate ' . $invoice->wht_certificate_ref . ' recorded for ' . $invoice->displayNumber() . '.'
            : 'Certificate cleared for ' . $invoice->displayNumber() . ': it is listed as still to collect.');
    }
}
