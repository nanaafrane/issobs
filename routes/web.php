<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceScanController;
use App\Http\Controllers\BankController;
use App\Http\Controllers\BankDepositController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeImportController;
use App\Http\Controllers\EmployeeBulkUpdateController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\OvertimeController;
use App\Http\Controllers\FieldController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ProformaClientController;
use App\Http\Controllers\ProformaController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\MultiInvoiceReceiptController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalaryController;
use App\Http\Controllers\PayPriorityRuleController;
use App\Http\Controllers\SalaryReportController;
use App\Http\Controllers\PaymentRunController;
use App\Http\Controllers\SalaryTopUpsController;
use App\Http\Controllers\SendMoneyController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\TransactionController;
use App\Models\employee;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('auth.login');
});

Auth::routes();

Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
Route::get('dashboard/{board}', [App\Http\Controllers\DashboardController::class, 'show'])
    ->whereIn('board', ['executive', 'accounts', 'hr', 'operations'])->name('dashboard.show');
// Everything waiting for the signed-in user's approval (also the bell in the top bar).
Route::get('approvals', [App\Http\Controllers\ApprovalController::class, 'index'])->name('approvals.index');
Route::get('staffAdd', [HomeController::class, 'staffCreate']);
Route::get('staff', [HomeController::class, 'showAllStaffs']);
Route::get('staff/{id}', [HomeController::class, 'show']);
Route::get('profile/{id}', [HomeController::class, 'staffProfile']);
Route::patch('staffProfileImage/{id}', [HomeController::class, 'staffProfileImage']);
Route::get('staff/{id}/edit', [HomeController::class, 'edit']);
Route::patch('staff/{id}', [HomeController::class, 'update']);
Route::post('staff', [HomeController::class, 'store']);
Route::patch('staffPassword/{id}', [HomeController::class, 'staffPasswordReset']);



// System console: health, all data (browse / change / restore), maintenance. docs/system-console.md
Route::prefix('system')->name('system.')->group(function () {
    $c = \App\Http\Controllers\SystemConsoleController::class;
    Route::get('/', [$c, 'index'])->name('index');
    Route::get('data', [$c, 'tables'])->name('tables');
    Route::get('data/{table}', [$c, 'browse'])->name('browse');
    Route::get('data/{table}/export', [$c, 'export'])->name('export');
    Route::get('data/{table}/new', [$c, 'create'])->name('create');
    Route::post('data/{table}', [$c, 'store'])->name('store');
    Route::get('data/{table}/row/{key}', [$c, 'show'])->name('row');
    Route::put('data/{table}/row/{key}', [$c, 'update'])->name('update');
    Route::delete('data/{table}/row/{key}', [$c, 'destroy'])->name('destroy');
    Route::get('changes', [$c, 'changes'])->name('changes');
    Route::post('changes/{change}/revert', [$c, 'revert'])->name('revert');
    Route::get('maintenance', [$c, 'maintenance'])->name('maintenance');
    Route::post('maintenance', [$c, 'runMaintenance'])->name('maintenance.run');
});

// Who can use which module and do what (System users, HR Manager). docs/access-control.md
Route::get('access', [\App\Http\Controllers\AccessController::class, 'index'])->name('access.index');
Route::get('access/roles/{role}', [\App\Http\Controllers\AccessController::class, 'role'])->name('access.role');
Route::put('access/roles/{role}', [\App\Http\Controllers\AccessController::class, 'updateRole'])->name('access.role.update');
Route::get('access/users/{user}', [\App\Http\Controllers\AccessController::class, 'user'])->name('access.user');
Route::put('access/users/{user}', [\App\Http\Controllers\AccessController::class, 'updateUser'])->name('access.user.update');
Route::delete('access/users/{user}', [\App\Http\Controllers\AccessController::class, 'resetUser'])->name('access.user.reset');
Route::resource('departments', DepartmentController::class);
Route::resource('role', RoleController::class);
Route::resource('field', FieldController::class);
Route::resource('client', ClientController::class);
Route::post('clientAproval', [ClientController::class, 'clientAproval']);
Route::get('clientPending', [ClientController::class, 'clientPending'])->name('client.pending');
Route::get('clientTerminated', [ClientController::class, 'clientTerminated'])->name('client.terminated');

Route::get('clientStatement/{client}', [ClientController::class, 'statementOfAccount']);
Route::post('clientStatement/{client}/email', [\App\Http\Controllers\ClientAccountController::class, 'email'])->name('client.statement.email');
Route::get('clientStatement/{client}/pdf', [\App\Http\Controllers\ClientAccountController::class, 'pdf'])->name('client.statement.pdf');
Route::get('receivables/aged', [\App\Http\Controllers\ClientAccountController::class, 'aged'])->name('receivables.aged');
Route::get('receivables/aged/{client}', [\App\Http\Controllers\ClientAccountController::class, 'agedClient'])->name('receivables.aged.client');
Route::get('clientAttachGuards/{id}', [ClientController::class, 'clientAttachGuards']);
Route::post('client/{client}/attach-employees', [ClientController::class, 'attachEmployees'])->name('client.attachEmployees');
Route::post('client/{client}/detach-employees', [ClientController::class, 'detachEmployees'])->name('client.detachEmployees');
Route::get('terminateClient/{id}', [ClientController::class, 'terminateClient'])->name('clients.terminateClient');
Route::get('reinstateClient/{id}', [ClientController::class, 'clientReinstate'])->name('clients.clientReinstate');
// Guard attendance (operations). See docs/guard-attendance.md.
Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
Route::get('attendance/data', [AttendanceController::class, 'data'])->name('attendance.data');
Route::get('attendance/review', [AttendanceController::class, 'review'])->name('attendance.review');
Route::post('attendance/review/{attendance}', [AttendanceController::class, 'decide'])->whereNumber('attendance')->name('attendance.decide');
Route::get('attendance/{client}', [AttendanceController::class, 'show'])->whereNumber('client')->name('attendance.show');
Route::get('attendance/{client}/staffing', [AttendanceController::class, 'staffing'])->whereNumber('client')->name('attendance.staffing');
Route::get('attendance/{client}/export', [AttendanceController::class, 'export'])->whereNumber('client')->name('attendance.export');
Route::get('attendance/{client}/poster', [AttendanceController::class, 'poster'])->whereNumber('client')->name('attendance.poster');
Route::get('attendance/{client}/kiosk', [AttendanceController::class, 'kiosk'])->whereNumber('client')->name('attendance.kiosk');
Route::post('attendance/{client}/kiosk', [AttendanceController::class, 'kioskMark'])->whereNumber('client')->name('attendance.kioskMark');
Route::post('attendance/kiosk-token', [AttendanceController::class, 'kioskToken'])->name('attendance.kioskToken');
Route::get('attendance/{client}/id-cards', [AttendanceController::class, 'idCards'])->whereNumber('client')->name('attendance.idCards');
Route::post('attendance/{client}/move', [AttendanceController::class, 'move'])->whereNumber('client')->name('attendance.move');
Route::post('attendance/{client}/mark', [AttendanceController::class, 'mark'])->whereNumber('client')->name('attendance.mark');
Route::post('attendance/{client}/fill', [AttendanceController::class, 'fill'])->whereNumber('client')->name('attendance.fill');
Route::post('attendance/{client}/shift', [AttendanceController::class, 'setShift'])->whereNumber('client')->name('attendance.shift');
Route::post('attendance/{client}/plan', [AttendanceController::class, 'savePlan'])->whereNumber('client')->name('attendance.plan');
Route::post('attendance/{client}/site', [AttendanceController::class, 'saveSite'])->whereNumber('client')->name('attendance.site');
Route::post('attendance/{client}/token', [AttendanceController::class, 'regenerateToken'])->whereNumber('client')->name('attendance.token');
Route::post('attendance/{client}/pins', [AttendanceController::class, 'issuePins'])->whereNumber('client')->name('attendance.pins');
Route::post('attendance/{client}/guard/{employee}/pin', [AttendanceController::class, 'resetPin'])->whereNumber(['client', 'employee'])->name('attendance.pin');
Route::post('attendance/{client}/guard/{employee}/forget-phone', [AttendanceController::class, 'forgetPhone'])->whereNumber(['client', 'employee'])->name('attendance.forgetPhone');
// The page the QR poster opens: no login (FWSS number + PIN), no CSRF (no session is used).
Route::get('attend/{token}', [AttendanceScanController::class, 'show'])->middleware('throttle:60,1')->name('attend.show');
Route::post('attend/{token}', [AttendanceScanController::class, 'store'])->middleware('throttle:20,1')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, VerifyCsrfToken::class])->name('attend.store');
// Upload from the sign-in page's offline outbox (docs/offline-sync.md). Same no-login, no-CSRF rules as above.
Route::post('attend/{token}/sync', [AttendanceScanController::class, 'sync'])->middleware('throttle:30,1')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, VerifyCsrfToken::class])->name('attend.sync');

Route::resource('category', CategoryController::class); 
Route::post('categoryAssign', [CategoryController::class, 'categoryAssign']); 
Route::post('categoryReAssign', [CategoryController::class, 'categoryReAssign']); 
Route::get('categorySearch', [CategoryController::class, 'categorySearch']); 
Route::get('categoryClients', [CategoryController::class, 'activeClientsByMonth'])->name('category.activeClientsByMonth');
Route::get('categoryClients/data', [CategoryController::class, 'clientsData'])->name('category.clientsData');
Route::get('categoryClients/ids', [CategoryController::class, 'clientIds'])->name('category.clientsIds');
Route::get('categoryClients/{client}/employees', [CategoryController::class, 'clientEmployees'])->whereNumber('client')->name('category.clientEmployees');
Route::post('categoryBulkAssign', [CategoryController::class, 'bulkAssign'])->name('category.bulkAssign');
Route::post('categoryFieldAssign', [CategoryController::class, 'fieldAssign'])->name('category.fieldAssign');

Route::resource('service', ServiceController::class);


Route::resource('transaction', TransactionController::class);
Route::get('invoice/export', [InvoiceController::class, 'export'])->name('invoice.export');
Route::get('invoice-report', [InvoiceController::class, 'report'])->name('invoice.report');
// Outstanding (unpaid + part paid) invoices for a period, with an Excel download.
Route::get('invoices/outstanding', [\App\Http\Controllers\OutstandingInvoiceController::class, 'index'])->name('invoices.outstanding');
Route::get('invoice/field/{field}/details', [InvoiceController::class, 'fieldDetails']);
Route::get('invoice/client/{client}/details', [InvoiceController::class, 'clientDetails']);
Route::get('invoice/issuer/{issuer}/details', [InvoiceController::class, 'issuerDetails']);
Route::get('invoice/data', [InvoiceController::class, 'datatable'])->name('invoice.data');
Route::resource('invoice', InvoiceController::class)->middleware('once');
Route::get('invoice/{invoice}/duplicate', [InvoiceController::class, 'duplicate'])->name('invoice.duplicate');
Route::post('invoice/{invoice}/duplicate', [InvoiceController::class, 'storeDuplicate'])->name('invoice.storeDuplicate')->middleware('once');
Route::resource('proforma', ProformaController::class);
Route::resource('proformaClient', ProformaClientController::class);
Route::get('generate/{id}', [InvoiceController::class, 'generate']);
Route::get('printInvoice/{id}', [InvoiceController::class, 'printInvoice']);
Route::get('printProforma/{id}', [ProformaController::class, 'printProforma']);
Route::get('invoiceDashboard', [InvoiceController::class, 'dashboardViewAllInvoices']);
Route::get('invoiceOutstanding', [InvoiceController::class, 'dashboardInvoiceWithOutstanding']);
Route::get('partPaymentOutstanding', [InvoiceController::class, 'dashboardPartPaymentOutstanding']);
Route::get('invoiceSearch', [InvoiceController::class, 'invoiceSearch'])->name('invoice.invoiceSearch');
Route::get('searchOutstandingInvoices', [InvoiceController::class, 'searchOutstandingInvoices'])->name('invoice.searchOutstandingInvoices');
Route::get('searchPartPaymentOutstanding', [InvoiceController::class, 'searchPartPaymentOutstanding'])->name('invoice.searchPartPaymentOutstanding');

Route::get('receipt/export', [ReceiptController::class, 'export'])->name('receipt.export');
Route::get('receipt/data', [ReceiptController::class, 'datatable'])->name('receipt.data');
Route::get('receipt-report', [ReceiptController::class, 'report'])->name('receipt.report');
Route::get('receipt/field/{field}/details', [ReceiptController::class, 'fieldDetails']);
Route::get('receipt/field/{field}/receipt-details', [ReceiptController::class, 'fieldReceiptDetails']);
Route::get('receipt/client/{client}/details', [ReceiptController::class, 'clientDetails']);
Route::get('receipt/collector/{collector}/details', [ReceiptController::class, 'collectorDetails']);
// One receipt paying several invoices, and applying a receipt's leftover credit later.
Route::get('receipt-multi/create', [MultiInvoiceReceiptController::class, 'create'])->name('receipt.multi.create');
Route::post('receipt-multi', [MultiInvoiceReceiptController::class, 'store'])->name('receipt.multi.store')->middleware('once');
Route::get('receipt-multi/{receipt}/edit', [MultiInvoiceReceiptController::class, 'edit'])->name('receipt.multi.edit');
Route::delete('receipt/{receipt}/pending', [ReceiptController::class, 'deletePending'])->name('receipt.deletePending');
Route::post('receipt/{receipt}/apply-credit', [MultiInvoiceReceiptController::class, 'applyCredit'])->name('receipt.applyCredit')->middleware('once');
// Pay salary with a receipt: the client paid guards at its location and deducted it (ReceiptSalaries).
Route::get('receipt-salaries/guards', [MultiInvoiceReceiptController::class, 'salaryGuards'])->name('receipt.salaries.guards');
Route::get('receipt/{receipt}/salaries', [MultiInvoiceReceiptController::class, 'editSalaries'])->whereNumber('receipt')->name('receipt.salaries.edit');
Route::post('receipt/{receipt}/salaries', [MultiInvoiceReceiptController::class, 'saveSalaries'])->whereNumber('receipt')->name('receipt.salaries.save')->middleware('once');
// Drafts kept on the device ask whether their form has since been saved (public/offline/drafts.js).
Route::get('forms/saved', [\App\Http\Controllers\FormDraftController::class, 'saved'])->middleware('auth')->name('forms.saved');
Route::get('receipt-voided', [ReceiptController::class, 'voided'])->name('receipt.voided');
Route::get('receipt-voided/{void}', [ReceiptController::class, 'voidedShow'])->whereNumber('void')->name('receipt.voided.show');
// A link to a receipt that has since been voided opens its voided page instead of "404 not found".
Route::resource('receipt', ReceiptController::class)->middleware('once')
    ->missing(function (\Illuminate\Http\Request $request) {
        $id = (int) preg_replace('/\D/', '', (string) $request->route('receipt'));
        $void = $request->isMethod('GET') && $id ? \App\Models\ReceiptVoid::where('receipt_id', $id)->latest('id')->first() : null;
        abort_unless($void, 404);

        return redirect()->route('receipt.voided.show', $void)->with('warning', 'Receipt ' . receipt_prefix() . $id . ' was voided on ' . $void->created_at->format('d M Y') . '. This is what it recorded.');
    });
Route::get('receiptPending', [ReceiptController::class, 'PendingReceipts'])->name('receipt.pending');
Route::post('receiptChannels', [ReceiptController::class, 'receiptChannels']);

Route::get('receiptAllpayment', [ReceiptController::class, 'dashboardAllPayment']);
Route::get('receiptCashPayment', [ReceiptController::class, 'dashboardCashPayment']);
Route::get('receiptMoMoPayment', [ReceiptController::class, 'dashboardMoMoPayment']);
Route::get('receiptChequePayment', [ReceiptController::class, 'dashboardChequePayment']);
Route::get('receiptTransferPayment', [ReceiptController::class, 'dashboardTransferPayment']);
Route::get('receiptWHTPayment', [ReceiptController::class, 'dashboardWHTPayment']);
// Route::get('receiptWHT', [ReceiptController::class, 'dashboardWHTDeducted']);
Route::get('receiptCreate/{id}', [ReceiptController::class, 'receiptCreate']);
Route::get('searchReceiptsWHTPayment', [ReceiptController::class, 'searchReceiptsWHTPayment'])->name('receipt.searchReceiptsWHTPayment');
Route::get('receiptSearch', [ReceiptController::class, 'receiptSearch'])->name('receipt.receiptSearch');
Route::get('receiptListSearch', [ReceiptController::class, 'receiptListSearch'])->name('receipt.receiptListSearch');
// Route::get('receiptPendingSearch', [ReceiptController::class, 'receiptPendingSearch'])->name('receipt.receiptPendingSearch');

Route::resource('collections', CollectionController::class);

Route::resource('deposit', BankDepositController::class)->only(['index', 'create', 'store', 'show'])->middleware('once');
Route::post('deposit/{deposit}/reverse', [BankDepositController::class, 'reverse'])->name('deposit.reverse')->middleware('once');
Route::post('deposit-mark-banked', [BankDepositController::class, 'markBanked'])->name('deposit.markBanked')->middleware('once');
// Cheques in hand: deposit, reschedule, undo, bounced (ChequeController / ChequeBook).
Route::get('cheques', [\App\Http\Controllers\ChequeController::class, 'index'])->name('cheques.index');
Route::post('cheques/deposit', [\App\Http\Controllers\ChequeController::class, 'storeDeposit'])->name('cheques.deposit')->middleware('once');
Route::post('cheques/reschedule', [\App\Http\Controllers\ChequeController::class, 'reschedule'])->name('cheques.reschedule');
Route::post('cheques/{receipt}/undo-deposit', [\App\Http\Controllers\ChequeController::class, 'undoDeposit'])->name('cheques.undo');
Route::post('cheques/{receipt}/bounce', [\App\Http\Controllers\ChequeController::class, 'bounce'])->name('cheques.bounce')->middleware('once');

Route::resource('banks', BankController::class)->except(['create', 'edit'])->middleware('once');
Route::post('banks/{bank}/adjust', [BankController::class, 'adjust'])->name('banks.adjust')->middleware('once');
Route::post('banks/{bank}/toggle', [BankController::class, 'toggle'])->name('banks.toggle');

// Money leaving an account: transfers between our accounts (e.g. funding Main Cash) and payments out.
Route::get('money/transfers', [\App\Http\Controllers\AccountMovementController::class, 'transfers'])->name('money.transfers');
Route::get('money/transfers/create', [\App\Http\Controllers\AccountMovementController::class, 'createTransfer'])->name('money.transfers.create');
Route::post('money/transfers/preview', [\App\Http\Controllers\AccountMovementController::class, 'previewTransfer'])->name('money.transfers.preview');
Route::post('money/transfers', [\App\Http\Controllers\AccountMovementController::class, 'storeTransfer'])->name('money.transfers.store')->middleware('once');
Route::get('money/transfers/{transfer}', [\App\Http\Controllers\AccountMovementController::class, 'showTransfer'])->name('money.transfers.show');
Route::post('money/transfers/{transfer}/reverse', [\App\Http\Controllers\AccountMovementController::class, 'reverseTransfer'])->name('money.transfers.reverse')->middleware('once');
// Fund salaries: pay salary money out of Accounts; it opens the month's Bank / MoMo salary payment.
Route::get('money/salary-funding', [\App\Http\Controllers\SalaryFundingController::class, 'create'])->name('salary-funding.create');
Route::post('money/salary-funding', [\App\Http\Controllers\SalaryFundingController::class, 'store'])->name('salary-funding.store')->middleware('once');
// Salary budget: guards chosen before funding, to know how much Bank and MoMo money to fund.
Route::get('salary-budget', [\App\Http\Controllers\SalaryBudgetController::class, 'index'])->name('salary-budget.index');
Route::get('salary-budget/export', [\App\Http\Controllers\SalaryBudgetController::class, 'export'])->name('salary-budget.export');
Route::post('salary-budget', [\App\Http\Controllers\SalaryBudgetController::class, 'act'])->name('salary-budget.act');
// Pay list of a salary payment: saved -> confirmed -> approved (Finance Manager / Director).
Route::get('salary-payments/{run}/pay-list', [\App\Http\Controllers\PayListController::class, 'show'])->whereNumber('run')->name('pay-list.show');
Route::get('salary-payments/{run}/pay-list/export', [\App\Http\Controllers\PayListController::class, 'export'])->whereNumber('run')->name('pay-list.export');
Route::get('salary-payments/{run}/pay-list/data', [\App\Http\Controllers\PayListController::class, 'data'])->whereNumber('run')->name('pay-list.data');
Route::post('salary-payments/{run}/pay-list', [\App\Http\Controllers\PayListController::class, 'act'])->whereNumber('run')->name('pay-list.act');
Route::get('money/payments', [\App\Http\Controllers\AccountMovementController::class, 'payments'])->name('money.payments');
Route::get('money/payments/create', [\App\Http\Controllers\AccountMovementController::class, 'createPayment'])->name('money.payments.create');
Route::post('money/payments', [\App\Http\Controllers\AccountMovementController::class, 'storePayment'])->name('money.payments.store')->middleware('once');
Route::get('money/payments/{payment}', [\App\Http\Controllers\AccountMovementController::class, 'showPayment'])->name('money.payments.show');
Route::post('money/payments/{payment}/clear', [\App\Http\Controllers\AccountMovementController::class, 'clearPayment'])->name('money.payments.clear');
Route::post('money/payments/{payment}/cancel', [\App\Http\Controllers\AccountMovementController::class, 'cancelPayment'])->name('money.payments.cancel')->middleware('once');
// The analysed cash book (Main Cash sheet layout): every line spread over its items, total per item at month end.
Route::get('money/cash-book', [\App\Http\Controllers\CashBookController::class, 'index'])->name('money.cashbook');
Route::get('money/cash-book/export', [\App\Http\Controllers\CashBookController::class, 'export'])->name('money.cashbook.export');

// Creditors: money borrowed by the company (director's loan, shareholder, lender) and paid back.
Route::get('creditors', [\App\Http\Controllers\CreditorController::class, 'index'])->name('creditors.index');
Route::post('creditors', [\App\Http\Controllers\CreditorController::class, 'store'])->name('creditors.store');
Route::get('creditors/salaries', [\App\Http\Controllers\CreditorController::class, 'salaries'])->name('creditors.salaries');
Route::get('creditors/{creditor}', [\App\Http\Controllers\CreditorController::class, 'show'])->whereNumber('creditor')->name('creditors.show');
Route::put('creditors/{creditor}', [\App\Http\Controllers\CreditorController::class, 'update'])->name('creditors.update');
Route::post('creditors/{creditor}/receive', [\App\Http\Controllers\CreditorController::class, 'receive'])->name('creditors.receive')->middleware('once');
Route::post('creditors/{creditor}/on-behalf', [\App\Http\Controllers\CreditorController::class, 'onBehalf'])->name('creditors.onBehalf')->middleware('once');
Route::post('creditors/{creditor}/repay', [\App\Http\Controllers\CreditorController::class, 'repay'])->name('creditors.repay')->middleware('once');
Route::get('creditor-entries/{entry}', [\App\Http\Controllers\CreditorController::class, 'entry'])->name('creditors.entry');
Route::post('creditor-entries/{entry}/reverse', [\App\Http\Controllers\CreditorController::class, 'reverse'])->name('creditors.reverse')->middleware('once');

Route::get('/expense/list', [ExpenseController::class, 'list'])->name('expense.list');
Route::get('/expense/data', [ExpenseController::class, 'datatable'])->name('expense.data');
Route::get('/expense/export', [ExpenseController::class, 'export'])->name('expense.export');
Route::post('/expense/{expense}/approve', [ExpenseController::class, 'approve'])->name('expense.approve');
Route::post('/expense/{expense}/reject', [ExpenseController::class, 'reject'])->name('expense.reject');
Route::resource('expense', ExpenseController::class);
Route::get('/expense-types', [\App\Http\Controllers\ExpenseTypeController::class, 'index'])->name('expense-types.index');
Route::post('/expense-types', [\App\Http\Controllers\ExpenseTypeController::class, 'store'])->name('expense-types.store');
Route::put('/expense-types/{type}', [\App\Http\Controllers\ExpenseTypeController::class, 'update'])->whereNumber('type')->name('expense-types.update');
Route::post('/expense-types/{type}/merge', [\App\Http\Controllers\ExpenseTypeController::class, 'merge'])->whereNumber('type')->name('expense-types.merge');
// Route::get('expenseCreate/{field_id}', [ExpenseController::class, 'CreateExpense'])->name('expense.CreateExpense');


// Double duties on the attendance sheet with no overtime entry: list them, enter them in one go.
Route::get('overtime/shortages', [\App\Http\Controllers\OvertimeShortageController::class, 'index'])->name('overtime.shortages');
Route::post('overtime/shortages', [\App\Http\Controllers\OvertimeShortageController::class, 'store'])->name('overtime.shortages.store');
Route::post('overtime/{overtime}/approve', [OvertimeController::class, 'approve'])->name('overtime.approve');
Route::post('overtime/{overtime}/reject', [OvertimeController::class, 'reject'])->name('overtime.reject');
// Approved by Finance: voided (kept, struck through, not counted) instead of edited or deleted.
Route::get('overtime/{overtime}/void', [OvertimeController::class, 'voidForm'])->name('overtime.voidForm');
Route::post('overtime/{overtime}/void', [OvertimeController::class, 'void'])->name('overtime.void');
Route::get('overtime-report', [OvertimeController::class, 'report'])->name('overtime.report');
// Paying overtime: one pay-out per office and period (one expense, one payment); the office ticks each guard paid.
Route::get('overtime-payouts', [\App\Http\Controllers\OvertimePayoutController::class, 'index'])->name('overtime.payouts');
Route::get('overtime-payouts/create', [\App\Http\Controllers\OvertimePayoutController::class, 'create'])->name('overtime.payouts.create');
Route::post('overtime-payouts', [\App\Http\Controllers\OvertimePayoutController::class, 'store'])->name('overtime.payouts.store')->middleware('once');
Route::get('overtime-payouts/payroll-check', [\App\Http\Controllers\OvertimePayoutController::class, 'payrollCheck'])->name('overtime.payouts.payrollCheck');
Route::post('overtime-payouts/settings', [\App\Http\Controllers\OvertimePayoutController::class, 'settings'])->name('overtime.payouts.settings');
Route::get('overtime-payouts/{payout}', [\App\Http\Controllers\OvertimePayoutController::class, 'show'])->whereNumber('payout')->name('overtime.payouts.show');
Route::post('overtime-payouts/{payout}/disburse', [\App\Http\Controllers\OvertimePayoutController::class, 'disburse'])->name('overtime.payouts.disburse')->middleware('once');
Route::post('overtime-payouts/{payout}/give-back', [\App\Http\Controllers\OvertimePayoutController::class, 'giveBack'])->name('overtime.payouts.giveBack')->middleware('once');
Route::post('overtime-payouts/{payout}/cancel', [\App\Http\Controllers\OvertimePayoutController::class, 'cancel'])->name('overtime.payouts.cancel')->middleware('once');
Route::get('overtime/field/{field}/details', [OvertimeController::class, 'fieldDetails']);
Route::get('overtime/reason/{reason}/details', [OvertimeController::class, 'reasonDetails']);
Route::get('overtime/client/{client}/details', [OvertimeController::class, 'clientDetails']);
Route::get('overtime/employee/{employee}/details', [OvertimeController::class, 'employeeDetails']);
// select2 search endpoints (JSON), reused by both the create and edit rows
Route::get('overtime/lookup/employees', [OvertimeController::class, 'employeeOptions'])->name('overtime.lookup.employees');
Route::get('overtime/lookup/clients', [OvertimeController::class, 'clientOptions'])->name('overtime.lookup.clients');
Route::get('overtime/lookup/client-guards', [OvertimeController::class, 'clientGuards'])->name('overtime.lookup.clientGuards');
Route::get('overtime/lookup/available-guards', [OvertimeController::class, 'availableGuards'])->name('overtime.lookup.availableGuards');
Route::get('overtime/lookup/own-shift', [OvertimeController::class, 'ownShift'])->name('overtime.lookup.ownShift');
Route::post('overtime/{overtime}/own-shift', [OvertimeController::class, 'markOwnShift'])->whereNumber('overtime')->name('overtime.ownShift');
// Opens the daily overtime page on the entry's date and field, scrolled to the entry (used by the attendance sheet).
Route::get('overtime/{id}/open', [OvertimeController::class, 'open'])->whereNumber('id')->name('overtime.open');
Route::resource('overtime', OvertimeController::class);

// Fleet: vehicles, fuel (paid through fuel pay-outs, like overtime) and maintenance (one expense per approved job).
Route::get('fleet/vehicles', [\App\Http\Controllers\VehicleController::class, 'index'])->name('fleet.vehicles');
Route::post('fleet/vehicles', [\App\Http\Controllers\VehicleController::class, 'store'])->name('fleet.vehicles.store');
Route::get('fleet/vehicles/{vehicle}', [\App\Http\Controllers\VehicleController::class, 'show'])->whereNumber('vehicle')->name('fleet.vehicles.show');
Route::put('fleet/vehicles/{vehicle}', [\App\Http\Controllers\VehicleController::class, 'update'])->whereNumber('vehicle')->name('fleet.vehicles.update');
Route::delete('fleet/vehicles/{vehicle}', [\App\Http\Controllers\VehicleController::class, 'destroy'])->whereNumber('vehicle')->name('fleet.vehicles.destroy');
Route::get('fleet/report', [\App\Http\Controllers\VehicleController::class, 'report'])->name('fleet.report');
Route::get('fleet/fuel', [\App\Http\Controllers\FuelController::class, 'index'])->name('fleet.fuel');
Route::post('fleet/fuel', [\App\Http\Controllers\FuelController::class, 'store'])->name('fleet.fuel.store');
Route::post('fleet/fuel/bulk', [\App\Http\Controllers\FuelController::class, 'bulk'])->name('fleet.fuel.bulk');
Route::get('fleet/fuel/{fuel}/edit', [\App\Http\Controllers\FuelController::class, 'edit'])->whereNumber('fuel')->name('fleet.fuel.edit');
Route::put('fleet/fuel/{fuel}', [\App\Http\Controllers\FuelController::class, 'update'])->whereNumber('fuel')->name('fleet.fuel.update');
Route::delete('fleet/fuel/{fuel}', [\App\Http\Controllers\FuelController::class, 'destroy'])->whereNumber('fuel')->name('fleet.fuel.destroy');
Route::post('fleet/fuel/{fuel}/approve', [\App\Http\Controllers\FuelController::class, 'approve'])->whereNumber('fuel')->name('fleet.fuel.approve');
Route::post('fleet/fuel/{fuel}/reject', [\App\Http\Controllers\FuelController::class, 'reject'])->whereNumber('fuel')->name('fleet.fuel.reject');
Route::get('fleet/fuel-payouts', [\App\Http\Controllers\FuelPayoutController::class, 'index'])->name('fleet.fuel.payouts');
Route::get('fleet/fuel-payouts/create', [\App\Http\Controllers\FuelPayoutController::class, 'create'])->name('fleet.fuel.payouts.create');
Route::post('fleet/fuel-payouts', [\App\Http\Controllers\FuelPayoutController::class, 'store'])->name('fleet.fuel.payouts.store')->middleware('once');
Route::get('fleet/fuel-payouts/{payout}', [\App\Http\Controllers\FuelPayoutController::class, 'show'])->whereNumber('payout')->name('fleet.fuel.payouts.show');
Route::post('fleet/fuel-payouts/{payout}/cancel', [\App\Http\Controllers\FuelPayoutController::class, 'cancel'])->whereNumber('payout')->name('fleet.fuel.payouts.cancel')->middleware('once');
Route::get('fleet/maintenance', [\App\Http\Controllers\MaintenanceController::class, 'index'])->name('fleet.maintenance');
Route::post('fleet/maintenance', [\App\Http\Controllers\MaintenanceController::class, 'store'])->name('fleet.maintenance.store');
Route::get('fleet/maintenance/types', [\App\Http\Controllers\MaintenanceController::class, 'types'])->name('fleet.maintenance.types');
Route::post('fleet/maintenance/types', [\App\Http\Controllers\MaintenanceController::class, 'storeType'])->name('fleet.maintenance.types.store');
Route::put('fleet/maintenance/types/{type}', [\App\Http\Controllers\MaintenanceController::class, 'updateType'])->whereNumber('type')->name('fleet.maintenance.types.update');
Route::get('fleet/maintenance/{maintenance}/edit', [\App\Http\Controllers\MaintenanceController::class, 'edit'])->whereNumber('maintenance')->name('fleet.maintenance.edit');
Route::put('fleet/maintenance/{maintenance}', [\App\Http\Controllers\MaintenanceController::class, 'update'])->whereNumber('maintenance')->name('fleet.maintenance.update');
Route::delete('fleet/maintenance/{maintenance}', [\App\Http\Controllers\MaintenanceController::class, 'destroy'])->whereNumber('maintenance')->name('fleet.maintenance.destroy');
Route::post('fleet/maintenance/{maintenance}/approve', [\App\Http\Controllers\MaintenanceController::class, 'approve'])->whereNumber('maintenance')->name('fleet.maintenance.approve');
Route::post('fleet/maintenance/{maintenance}/reject', [\App\Http\Controllers\MaintenanceController::class, 'reject'])->whereNumber('maintenance')->name('fleet.maintenance.reject');

Route::get('employees/export', [EmployeeController::class, 'export'])->name('employees.export');
Route::get('employees/data', [EmployeeController::class, 'datatable'])->name('employees.data');
// Bulk employee upload (must stay above Route::resource('employees')).
Route::get('employees/import', [EmployeeImportController::class, 'index'])->name('employees.import');
Route::get('employees/import/template', [EmployeeImportController::class, 'template'])->name('employees.import.template');
Route::post('employees/import/preview', [EmployeeImportController::class, 'preview'])->name('employees.import.preview');
Route::get('employees/import/{import}', [EmployeeImportController::class, 'show'])->whereNumber('import')->name('employees.import.show');
Route::post('employees/import/{import}/confirm', [EmployeeImportController::class, 'confirm'])->whereNumber('import')->name('employees.import.confirm');
Route::get('employees/import/{import}/errors', [EmployeeImportController::class, 'errors'])->whereNumber('import')->name('employees.import.errors');
// Bulk employee update (must stay above Route::resource('employees')).
Route::get('employees/bulk-update', [EmployeeBulkUpdateController::class, 'index'])->name('employees.bulk-update');
Route::get('employees/bulk-update/template', [EmployeeBulkUpdateController::class, 'template'])->name('employees.bulk-update.template');
Route::post('employees/bulk-update/preview', [EmployeeBulkUpdateController::class, 'preview'])->name('employees.bulk-update.preview');
Route::get('employees/bulk-update/{import}', [EmployeeBulkUpdateController::class, 'show'])->whereNumber('import')->name('employees.bulk-update.show');
Route::post('employees/bulk-update/{import}/confirm', [EmployeeBulkUpdateController::class, 'confirm'])->whereNumber('import')->name('employees.bulk-update.confirm');
Route::get('employees/bulk-update/{import}/errors', [EmployeeBulkUpdateController::class, 'errors'])->whereNumber('import')->name('employees.bulk-update.errors');
Route::get('employees/{employee}/work-month', [EmployeeController::class, 'workMonth'])->whereNumber('employee')->name('employees.workMonth');
Route::resource('employees', EmployeeController::class); 
Route::get('employee-report', [EmployeeController::class, 'report'])->name('employee.report');
Route::get('employeesBank', [EmployeeController::class, 'employeesBank'])->name('employees.Bank');
Route::get('employeesBankView/{id}', [EmployeeController::class, 'employeesBankView' ]);
Route::get('employeesCash', [EmployeeController::class, 'employeesCash'])->name('employees.Cash');
Route::get('employeesCashView/{id}', [EmployeeController::class, 'employeesCashView' ]);
Route::post('employeesCashVerify', [EmployeeController::class, 'employeesCashVerify' ]);
// HR movements report (replaces the NRRIT page; the old URLs open it).
Route::get('employees-movements', [\App\Http\Controllers\EmployeeMovementController::class, 'index'])->name('employees.movements');
Route::get('employees-movements/export', [\App\Http\Controllers\EmployeeMovementController::class, 'export'])->name('employees.movements.export');
Route::put('employees-movements/{movement}', [\App\Http\Controllers\EmployeeMovementController::class, 'update'])->whereNumber('movement')->name('employees.movements.update');
Route::post('employees-movements/{movement}/undo', [\App\Http\Controllers\EmployeeMovementController::class, 'undo'])->whereNumber('movement')->name('employees.movements.undo');
Route::get('employeesnrrit', [\App\Http\Controllers\EmployeeMovementController::class, 'legacy']);
Route::get('employeesnrritView', [\App\Http\Controllers\EmployeeMovementController::class, 'legacy']);
Route::get('employeesPending', [EmployeeController::class, 'employeesPending']);
Route::post('employeesAproval', [EmployeeController::class, 'employeesAproval']);


Route::get('employeesPayInfo/{id}', [EmployeeController::class, 'EmpPayInfo'])->name('employees.PayInfo');
Route::get('employeesViewPayInfo/{id}', [EmployeeController::class, 'EmpViewPayInfo'])->name('employees.ViewPayInfo');
Route::put('employeesPayInfoUpdate/{id}', [EmployeeController::class, 'EmpPayInfoUpdate']);
Route::get('employeesSalary/{id}', [EmployeeController::class, 'EmpSalary']);
Route::get('employeesViewSalaryInfo', [EmployeeController::class, 'EmpViewSalaryInfo']);
Route::get('employeesGuardClient/{id}', [EmployeeController::class, 'GuardClient']);
Route::post('terminateEmployee/{id}', [EmployeeController::class, 'terminateEmployee'])->whereNumber('id')->name('employees.terminateEmployee');
Route::post('employeeReinstate/{id}', [EmployeeController::class, 'employeeReinstate'])->whereNumber('id')->name('employees.reinstate');
Route::post('employeesGuardReAassign', [EmployeeController::class, 'GuardReAassign'])->name('employees.GuardReAassign');

Route::get('salaries/employees-data', [SalaryController::class, 'employeesData'])->name('salaries.employeesData');
Route::get('salaries-report', [SalaryReportController::class, 'index'])->name('salaries.report');
Route::get('salaries-report/item', [SalaryReportController::class, 'itemDetails'])->name('salaries.report.item');
Route::get('salaries-report/item/export', [SalaryReportController::class, 'itemExport'])->name('salaries.report.item.export');
Route::get('salary-payments', [PaymentRunController::class, 'index'])->name('salary-payments.index');
Route::get('salary-payments/cell', [PaymentRunController::class, 'cell'])->name('salary-payments.cell');
Route::get('salary-payments/people', [PaymentRunController::class, 'people'])->name('salary-payments.people');
Route::get('salary-payments/people/details', [PaymentRunController::class, 'peopleDetails'])->name('salary-payments.people.details');
Route::post('salary-payments/people/act', [PaymentRunController::class, 'act'])->name('salary-payments.people.act');
Route::get('salary-payments/export', [PaymentRunController::class, 'export'])->name('salary-payments.export');
Route::get('salary-payments/people/export', [PaymentRunController::class, 'exportPeople'])->name('salary-payments.people.export');
Route::post('salary-payments/runs', [PaymentRunController::class, 'start'])->name('salary-payments.start');
Route::put('salary-payments/runs/{run}', [PaymentRunController::class, 'update'])->whereNumber('run')->name('salary-payments.update');
Route::get('salary-payments/runs/{run}/replace', [PaymentRunController::class, 'replaceForm'])->whereNumber('run')->name('salary-payments.replace');
Route::post('salary-payments/runs/{run}/replace', [PaymentRunController::class, 'replace'])->whereNumber('run')->name('salary-payments.replace.store');
Route::post('salary-payments/runs/{run}/close', [PaymentRunController::class, 'close'])->whereNumber('run')->name('salary-payments.close');
Route::post('salary-payments/differences', [PaymentRunController::class, 'payDifferences'])->name('salary-payments.differences');
Route::get('salaries-month/data', [SalaryController::class, 'salariesMonthData'])->name('salaries.salariesMonthData');
Route::get('salaries-month/export', [SalaryController::class, 'salariesMonthExport'])->name('salaries.salariesMonthExport');
// Pay priority rules (Finance Manager; see PayPriorityRuleController)
Route::get('pay-priority', [PayPriorityRuleController::class, 'index'])->name('pay-priority.index');
Route::post('pay-priority/preview', [PayPriorityRuleController::class, 'preview'])->name('pay-priority.preview');
Route::post('pay-priority/rules', [PayPriorityRuleController::class, 'store'])->name('pay-priority.store');
Route::put('pay-priority/rules/{rule}', [PayPriorityRuleController::class, 'update'])->whereNumber('rule')->name('pay-priority.update');
Route::post('pay-priority/rules/{rule}/toggle', [PayPriorityRuleController::class, 'toggle'])->whereNumber('rule')->name('pay-priority.toggle');
Route::delete('pay-priority/rules/{rule}', [PayPriorityRuleController::class, 'destroy'])->whereNumber('rule')->name('pay-priority.destroy');
Route::post('pay-priority/aliases/preview', [PayPriorityRuleController::class, 'aliasPreview'])->name('pay-priority.aliases.preview');
Route::post('pay-priority/aliases', [PayPriorityRuleController::class, 'aliasStore'])->name('pay-priority.aliases.store');
Route::delete('pay-priority/aliases/{alias}', [PayPriorityRuleController::class, 'aliasDestroy'])->whereNumber('alias')->name('pay-priority.aliases.destroy');
Route::post('pay-priority/recompute', [PayPriorityRuleController::class, 'recompute'])->name('pay-priority.recompute');
// Absent deduction from guard attendance (Finance Manager; see AbsentDeductionController)
Route::get('absent-deductions', [App\Http\Controllers\AbsentDeductionController::class, 'index'])->name('absent-deductions.index');
Route::post('absent-deductions/settings', [App\Http\Controllers\AbsentDeductionController::class, 'saveSettings'])->name('absent-deductions.settings');
Route::post('absent-deductions/apply', [App\Http\Controllers\AbsentDeductionController::class, 'apply'])->name('absent-deductions.apply');
Route::resource('salaries', SalaryController::class);
Route::resource('salariestopups', SalaryTopUpsController::class);
Route::get('salariesCreate', [SalaryController::class, 'CreateSalaries']);
Route::get('printPayslip/{id}', [SalaryController::class, 'printPayslip']);
Route::post('salariesDeleteMultiple', [SalaryController::class, 'deleteMultiple'])->name('salaries.deletMultiple');
Route::get('salariesTransaction', [SalaryController::class, 'transactionSalary']);

Route::post('salariesBulkCash', [SalaryController::class, 'BulkCashStore']);
Route::get('salariesBulkCash', [SalaryController::class, 'BulkCash'] );
Route::get('salariesBulkCashm', [SalaryController::class, 'BulkCashMonth']);
Route::get('salariesBulkHisory', [SalaryController::class, 'BulkCashMonthHistory']);

Route::get('salariesBankMonth/{bank_id}/{month}', [SalaryController::class, 'bankMonth'])->name('salaries.bankMonth');
Route::get('salariesBankMonth/{bank_id}/{month}/data', [SalaryController::class, 'bankMonthData'])->name('salaries.bankMonthData');
Route::get('salariesBankHoldMonth/{bank_id}/{month}', [SalaryController::class, 'bankholdMonth'])->name('salaries.bankholdMonth');
Route::get('salariesCashMonth/{field_id}/{month}', [SalaryController::class, 'cashMonth'])->name('salaries.cashMonth');
Route::get('salariesCashMonth/{field_id}/{month}/data', [SalaryController::class, 'cashMonthData'])->name('salaries.cashMonthData');
Route::get('salariesCashHoldMonth/{field_id}/{month}', [SalaryController::class, 'cashholdMonth'])->name('salaries.cashholdMonth');
Route::get('salariesTaxMonth/{field_id}/{month}', [SalaryController::class, 'TaxMonth'] );
Route::get('salariesPensionMonth/{field_id}/{month}',  [SalaryController::class, 'PensionMonth']);
Route::get('salariesOvertimeMonth/{field_id}/{month}',  [SalaryController::class, 'OvertimeMonth']);
Route::get('salariesIouMonth/{field_id}/{month}',  [SalaryController::class, 'IouMonth']);
Route::get('salariesBootMonth/{field_id}/{month}',  [SalaryController::class, 'BootMonth']);
Route::get('salariesAbsentMonth/{field_id}/{month}',  [SalaryController::class, 'AbsentMonth']);
Route::get('salariessDateMonth/{field_id}/{month}',  [SalaryController::class, 'sDateMonth']);
Route::get('salariesOdedMonth/{field_id}/{month}',  [SalaryController::class, 'oDedMonth']);
Route::get('salariesReprimandMonth/{field_id}/{month}',  [SalaryController::class, 'reprimandMonth']);
Route::get('salariesLoanMonth/{field_id}/{month}',  [SalaryController::class, 'loanMonth']);
Route::get('salariesClientMonth/{client_id}/{month}',  [SalaryController::class, 'ClientMonth']);
Route::get('salariesClientHoldMonth/{client_id}/{month}',  [SalaryController::class, 'ClientHoldMonth']);

Route::get('salariesMonth', [SalaryController::class, 'salariesMonth'])->name('salaries.salariesMonth');
Route::get('salariesInvPayroll', [SalaryController::class, 'InvToParoll']);
Route::get('invToPayroll', [SalaryController::class, 'InvToParollMonth'])->name('salaries.invToPayroll');
Route::post('uploadSalaries', [SalaryController::class, 'uploadSalaries'])->name('salaries.upload');
// Salary upload with checks (salariesCreate > Upload salaries).
Route::get('salary-upload', [\App\Http\Controllers\SalaryUploadController::class, 'index'])->name('salary-upload.index');
Route::get('salary-upload/availability', [\App\Http\Controllers\SalaryUploadController::class, 'availability'])->name('salary-upload.availability');
Route::get('salary-upload/template', [\App\Http\Controllers\SalaryUploadController::class, 'template'])->name('salary-upload.template');
Route::post('salary-upload/check', [\App\Http\Controllers\SalaryUploadController::class, 'check'])->name('salary-upload.check');
Route::get('salary-upload/{upload}', [\App\Http\Controllers\SalaryUploadController::class, 'show'])->whereNumber('upload')->name('salary-upload.show');
Route::post('salary-upload/{upload}/apply', [\App\Http\Controllers\SalaryUploadController::class, 'apply'])->whereNumber('upload')->name('salary-upload.apply');
Route::get('salary-upload/{upload}/errors', [\App\Http\Controllers\SalaryUploadController::class, 'errors'])->whereNumber('upload')->name('salary-upload.errors');
Route::post('salary-upload/{upload}/undo', [\App\Http\Controllers\SalaryUploadController::class, 'undo'])->whereNumber('upload')->name('salary-upload.undo');
Route::get('invToPayrollInvoice/{client_id}/{month}', [InvoiceController::class, 'PayrollInvoice']);
Route::get('invToPayrollGuards/{client_id}/{month}', [SalaryController::class, 'PayrollGuards']);



Route::get('sendMoney', [SendMoneyController::class, 'sendMoney']);
Route::get('sendMoneyCheck/{ref}', [SendMoneyController::class, 'statusCheck']);
Route::post('payCashSalary', [SendMoneyController::class, 'payCashSalary']);
// Route::post('sendMoneyCallback', function(){});
// Route::post('/webhook-endpoint', function () { })->withoutMiddleware([VerifyCsrfToken::class]); 

Route::get('sendMoneyCallback', [SendMoneyController::class, 'sendMoneyCallback'])->withoutMiddleware([VerifyCsrfToken::class]);

Route::get('exportMaster/{month}', [SalaryController::class, 'exportMaster']);
Route::get('exportBank/{month}/{bank_id}', [SalaryController::class, 'exportBank']);
Route::get('exportCategory/{month}/{category}', [SalaryController::class, 'exportCategory']);

// Route::get('clientAttachGuards', function(){
// //    ATTACHING CLIENTS
//     $clientId = 111;
//     $employee = employee::findOrFail(2238);
//     $response = $employee->clients()->attach($clientId);
//     dd($response);
//     return "You are Testing MANY TO MANY / " . $response;

// // RETRIEVING CLIENTS 
//     $employee = employee::findOrFail(2238);
//     $response = $employee->clients;
//     dd($response);
//     // foreach ($response as $key => $value) {
//     //     # code...
//     //     echo $value->name. " / ". $value->business_name ;
//     // }
// });
// Monthly subscription: status page and payment. Keeps working while the system is read-only.
// See docs/subscription.md.
// Company setup: name, address, logo and document prefixes. docs/company-setup.md
Route::get('company/settings', [\App\Http\Controllers\CompanySettingsController::class, 'show'])->name('company.settings');
Route::put('company/settings', [\App\Http\Controllers\CompanySettingsController::class, 'update'])->name('company.settings.update');
// Company setup › Import data: offices, accounts, services, clients from Excel (config/imports.php).
Route::controller(\App\Http\Controllers\DataImportController::class)->prefix('setup/import')->name('setup.import')->group(function () {
    Route::get('/', 'index');
    Route::get('{type}', 'upload')->name('.type');
    Route::get('{type}/template', 'template')->name('.template');
    Route::post('{type}', 'preview')->name('.preview');
    Route::get('{type}/{import}', 'show')->name('.show')->whereNumber('import');
    Route::post('{type}/{import}/confirm', 'confirm')->name('.confirm')->whereNumber('import');
    Route::get('{type}/{import}/errors', 'errors')->name('.errors')->whereNumber('import');
});
// WHT clients withheld in the old system on invoices still open at cut-over, and its certificates.
Route::get('setup/wht-before-golive', [\App\Http\Controllers\OpeningBalancesController::class, 'whtCertificates'])->name('opening.wht');
// Reconcile the opening figures with the old system, sign off and go live.
Route::get('setup/go-live', [\App\Http\Controllers\GoLiveController::class, 'show'])->name('setup.golive');
Route::put('setup/go-live/figures', [\App\Http\Controllers\GoLiveController::class, 'updateFigures'])->name('setup.golive.figures');
Route::post('setup/go-live/sign', [\App\Http\Controllers\GoLiveController::class, 'sign'])->name('setup.golive.sign');
Route::post('setup/go-live', [\App\Http\Controllers\GoLiveController::class, 'goLive'])->name('setup.golive.go');
Route::put('setup/wht-before-golive/{invoice}', [\App\Http\Controllers\OpeningBalancesController::class, 'updateWhtCertificate'])->name('opening.wht.update');

Route::get('billing', [\App\Http\Controllers\BillingController::class, 'index'])->name('billing');
Route::post('billing/pay', [\App\Http\Controllers\BillingController::class, 'pay'])->name('billing.pay');
Route::post('billing/hubtel/callback', [\App\Http\Controllers\BillingController::class, 'hubtelCallback'])
    ->middleware('throttle:60,1')->name('billing.hubtel.callback');
