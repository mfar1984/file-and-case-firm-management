<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AgencyController;
use App\Http\Controllers\ApiSecuritySettingsController;
use App\Http\Controllers\BalanceSheetController;
use App\Http\Controllers\BillController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CaseController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DetailTransactionController;
use App\Http\Controllers\EmailSettingsController;
use App\Http\Controllers\FileManagementController;
use App\Http\Controllers\FirmSettingsController;
use App\Http\Controllers\GeneralLedgerController;
use App\Http\Controllers\JournalReportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OpeningBalanceController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\PayeeController;
use App\Http\Controllers\PreQuotationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfitLossController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SecuritySettingsController;
use App\Http\Controllers\Settings\FirmController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\SystemSettingsController;
use App\Http\Controllers\TaxInvoiceController;
use App\Http\Controllers\TrialBalanceController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\WeatherController;
use App\Http\Controllers\WeatherSettingsController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Public: the login page, the auth routes (routes/auth.php) and the inbound
| weather webhook. Everything else requires a logged-in user, and each route
| also requires the permission the sidebar / views use to show it.
|
*/

Route::view('/', 'auth.login');

// Inbound webhook (checked by the webhook secret, not a session).
Route::post('/webhook/weather', [WebhookController::class, 'weather'])
    ->name('webhook.weather')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);

Route::middleware('auth')->group(function () {

    Route::get('/dashboard', fn () => redirect()->route('overview'))
        ->middleware('verified')->name('dashboard');

    // Help page (all signed-in users, including portal clients)
    Route::view('/bantuan', 'help')->name('help');

    // Own profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Own notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::get('/notifications/stats', [NotificationController::class, 'stats'])->name('notifications.stats');

    // Header weather widget (loaded on every page)
    Route::get('/api/weather', [WeatherController::class, 'getWeather'])->name('api.weather');
    Route::get('/webhook/weather/cached', [WebhookController::class, 'getCachedWeather'])->name('webhook.weather.cached');
    Route::get('/settings/weather/get', [WeatherSettingsController::class, 'get'])->name('settings.weather.get');

    // Overview
    Route::get('/overview', [OverviewController::class, 'index'])->middleware('permission:view-overview')->name('overview');

    // Calendar
    Route::get('/calendar', [CalendarController::class, 'index'])->middleware('permission:view-calendar')->name('calendar');
    Route::get('/calendar/events', [CalendarController::class, 'getEvents'])->middleware('permission:view-calendar')->name('calendar.events');
    Route::post('/calendar/events', [CalendarController::class, 'store'])->middleware('permission:create-events')->name('calendar.store');
    Route::put('/calendar/events/{event}', [CalendarController::class, 'update'])->middleware('permission:edit-events')->name('calendar.update');
    Route::delete('/calendar/events/{event}', [CalendarController::class, 'destroy'])->middleware('permission:delete-events')->name('calendar.destroy');

    // Cases
    Route::get('/case', [CaseController::class, 'index'])->middleware('permission:view-cases')->name('case.index');
    Route::get('/case/create', [CaseController::class, 'create'])->middleware('permission:create-cases')->name('case.create');
    Route::post('/case', [CaseController::class, 'store'])->middleware('permission:create-cases')->name('case.store');
    // Managing case templates is a firm setting (partners, admin). Case staff pick a template in the Add Case form.
    Route::middleware('permission:manage-firm-settings')->controller(\App\Http\Controllers\CaseTemplateController::class)->group(function () {
        Route::get('/case-template', 'index')->name('case-template.index');
        Route::get('/case-template/create', 'create')->name('case-template.create');
        Route::post('/case-template', 'store')->name('case-template.store');
        Route::get('/case-template/{id}/edit', 'edit')->name('case-template.edit');
        Route::put('/case-template/{id}', 'update')->name('case-template.update');
        Route::delete('/case-template/{id}', 'destroy')->name('case-template.destroy');
        Route::post('/case-template/{id}/duplicate', 'duplicate')->name('case-template.duplicate');
    });
    Route::get('/case-archive', [\App\Http\Controllers\CaseArchiveController::class, 'index'])->middleware('permission:view-cases')->name('case.archive');
    Route::put('/case/{id}/retention', [\App\Http\Controllers\CaseArchiveController::class, 'updateRetention'])->middleware('permission:edit-cases')->name('case.retention');
    Route::post('/case/conflict-check', [\App\Http\Controllers\ConflictCheckController::class, 'check'])->middleware('permission:create-cases|edit-cases')->name('case.conflict-check');
    Route::get('/case/client-options', [CaseController::class, 'clientOptions'])->middleware('permission:create-cases|edit-cases')->name('case.client-options');
    Route::get('/case/{id}', [CaseController::class, 'show'])->middleware('permission:view-cases')->name('case.show');
    Route::get('/case/{id}/edit', [CaseController::class, 'edit'])->middleware('permission:edit-cases')->name('case.edit');
    Route::put('/case/{id}', [CaseController::class, 'update'])->middleware('permission:edit-cases')->name('case.update');
    Route::post('/case/{id}/change-status', [CaseController::class, 'changeStatus'])->middleware('permission:edit-cases')->name('case.change-status');
    Route::post('/case/{id}/related', [CaseController::class, 'linkRelated'])->middleware('permission:edit-cases')->name('case.related.link');
    Route::delete('/case/{id}/related', [CaseController::class, 'unlinkRelated'])->middleware('permission:edit-cases')->name('case.related.unlink');
    Route::post('/case/{id}/timeline', [CaseController::class, 'addTimelineEvent'])->middleware('permission:edit-cases')->name('case.timeline.store');
    Route::put('/case/{id}/timeline/{timelineId}', [CaseController::class, 'updateTimelineEvent'])->middleware('permission:edit-cases')->name('case.timeline.update');
    Route::delete('/case/{id}/timeline/{timelineId}', [CaseController::class, 'deleteTimelineEvent'])->middleware('permission:edit-cases')->name('case.timeline.destroy');
    Route::middleware('permission:edit-cases')->controller(\App\Http\Controllers\CaseWorkflowController::class)->group(function () {
        Route::post('/case/{id}/workflow', 'start')->name('case.workflow.start');
        Route::delete('/case/{id}/workflow', 'destroy')->name('case.workflow.destroy');
        Route::post('/case/{id}/workflow/steps', 'storeStep')->name('case.workflow.steps.store');
        Route::post('/case/{id}/workflow/steps/{step}/complete', 'complete')->name('case.workflow.steps.complete');
        Route::post('/case/{id}/workflow/steps/{step}/skip', 'skip')->name('case.workflow.steps.skip');
        Route::post('/case/{id}/workflow/steps/{step}/reopen', 'reopen')->name('case.workflow.steps.reopen');
        Route::post('/case/{id}/workflow/steps/{step}/attach', 'attach')->name('case.workflow.steps.attach');
        Route::delete('/case/{id}/workflow/steps/{step}/files/{file}', 'detach')->whereNumber('file')->name('case.workflow.steps.detach');
        Route::put('/case/{id}/workflow/steps/{step}', 'updateStep')->name('case.workflow.steps.update');
        Route::post('/case/{id}/workflow/steps/{step}/activate', 'activate')->name('case.workflow.steps.activate');
        Route::post('/case/{id}/workflow/append', 'append')->name('case.workflow.append');
        Route::put('/case/{id}/judgment', 'judgment')->name('case.judgment.update');
    });
    Route::middleware('permission:edit-cases')->controller(\App\Http\Controllers\CaseLetterController::class)->group(function () {
        Route::post('/case/{id}/letters/engagement', 'engagement')->name('case.letters.engagement');
        Route::post('/case/{id}/letters/closing', 'closing')->name('case.letters.closing');
    });
    Route::middleware('permission:edit-cases')->controller(\App\Http\Controllers\CaseOriginalDocumentController::class)->group(function () {
        Route::post('/case/{id}/original-documents', 'store')->name('case.originals.store');
        Route::post('/case/{id}/original-documents/acknowledgement', 'acknowledgement')->name('case.originals.acknowledgement');
        Route::put('/case/{id}/original-documents/{doc}/return', 'markReturned')->name('case.originals.return');
        Route::delete('/case/{id}/original-documents/{doc}', 'destroy')->name('case.originals.destroy');
    });
    Route::delete('/case/{id}', [CaseController::class, 'destroy'])->middleware('permission:delete-cases')->name('case.destroy');

    // Clients
    Route::get('/client', [ClientController::class, 'index'])->middleware('permission:view-clients')->name('client.index');
    Route::get('/client/create', [ClientController::class, 'create'])->middleware('permission:create-clients')->name('client.create');
    Route::post('/client', [ClientController::class, 'store'])->middleware('permission:create-clients')->name('client.store');
    Route::get('/client/{id}', [ClientController::class, 'show'])->middleware('permission:view-clients')->name('client.show');
    Route::get('/client/{id}/edit', [ClientController::class, 'edit'])->middleware('permission:edit-clients')->name('client.edit');
    Route::put('/client/{id}', [ClientController::class, 'update'])->middleware('permission:edit-clients')->name('client.update');
    Route::post('/client/{id}/portal/{action}', [ClientController::class, 'portal'])->whereIn('action', ['grant', 'invite', 'block', 'unblock'])->middleware('permission:edit-clients')->name('client.portal');
    Route::post('/client/{id}/toggle-ban', [ClientController::class, 'toggleBan'])->middleware('permission:edit-clients')->name('client.toggle-ban');
    Route::put('/client/{id}/kyc', [\App\Http\Controllers\ClientKycController::class, 'update'])->middleware('permission:edit-clients')->name('client.kyc.update');
    Route::post('/client/{id}/kyc/documents', [\App\Http\Controllers\ClientKycController::class, 'storeDocument'])->middleware('permission:edit-clients')->name('client.kyc.documents.store');
    Route::get('/client/{id}/kyc/documents/{doc}', [\App\Http\Controllers\ClientKycController::class, 'downloadDocument'])->middleware('permission:view-clients')->name('client.kyc.documents.download');
    Route::delete('/client/{id}/kyc/documents/{doc}', [\App\Http\Controllers\ClientKycController::class, 'destroyDocument'])->middleware('permission:edit-clients')->name('client.kyc.documents.destroy');
    Route::delete('/client/{id}', [ClientController::class, 'destroy'])->middleware('permission:delete-clients')->name('client.destroy');

    // Partners
    Route::get('/partner', [PartnerController::class, 'index'])->middleware('permission:view-partners')->name('partner.index');
    Route::get('/partner/create', [PartnerController::class, 'create'])->middleware('permission:create-partners')->name('partner.create');
    Route::post('/partner', [PartnerController::class, 'store'])->middleware('permission:create-partners')->name('partner.store');
    Route::get('/partner/{id}', [PartnerController::class, 'show'])->middleware('permission:view-partners')->name('partner.show');
    Route::get('/partner/{id}/edit', [PartnerController::class, 'edit'])->middleware('permission:edit-partners')->name('partner.edit');
    Route::put('/partner/{id}', [PartnerController::class, 'update'])->middleware('permission:edit-partners')->name('partner.update');
    Route::post('/partner/{id}/send-access-link', [PartnerController::class, 'sendAccessLink'])->middleware('permission:edit-partners')->name('partner.send-access-link');
    Route::post('/partner/{id}/toggle-ban',[PartnerController::class, 'toggleBan'])->middleware('permission:edit-partners')->name('partner.toggle-ban');
    Route::delete('/partner/{id}', [PartnerController::class, 'destroy'])->middleware('permission:delete-partners')->name('partner.destroy');

    // ------------------------------------------------------------ Accounting
    // Pre-quotations use the quotation permissions.
    Route::get('/pre-quotation', [PreQuotationController::class, 'index'])->middleware('permission:view-accounting')->name('pre-quotation.index');
    Route::get('/pre-quotation/create', [PreQuotationController::class, 'create'])->middleware('permission:create-quotations')->name('pre-quotation.create');
    Route::post('/pre-quotation', [PreQuotationController::class, 'store'])->middleware('permission:create-quotations')->name('pre-quotation.store');
    Route::get('/pre-quotation/{id}', [PreQuotationController::class, 'show'])->middleware('permission:view-accounting')->name('pre-quotation.show');
    Route::get('/pre-quotation/{id}/print', [PreQuotationController::class, 'print'])->middleware('permission:view-accounting')->name('pre-quotation.print');
    Route::get('/pre-quotation/{id}/edit', [PreQuotationController::class, 'edit'])->middleware('permission:edit-quotations')->name('pre-quotation.edit');
    Route::put('/pre-quotation/{id}', [PreQuotationController::class, 'update'])->middleware('permission:edit-quotations')->name('pre-quotation.update');
    Route::patch('/pre-quotation/{id}/status', [PreQuotationController::class, 'updateStatus'])->middleware('permission:edit-quotations')->name('pre-quotation.updateStatus');
    Route::delete('/pre-quotation/{id}', [PreQuotationController::class, 'destroy'])->middleware('permission:delete-quotations')->name('pre-quotation.destroy');

    Route::get('/quotation', [QuotationController::class, 'index'])->middleware('permission:view-accounting')->name('quotation.index');
    Route::get('/quotation/create', [QuotationController::class, 'create'])->middleware('permission:create-quotations')->name('quotation.create');
    Route::post('/quotation', [QuotationController::class, 'store'])->middleware('permission:create-quotations')->name('quotation.store');
    Route::get('/quotation/{id}', [QuotationController::class, 'show'])->middleware('permission:view-accounting')->name('quotation.show');
    Route::get('/quotation/{id}/print', [QuotationController::class, 'print'])->middleware('permission:view-accounting')->name('quotation.print');
    Route::patch('/quotation/{id}/accept', [QuotationController::class, 'accept'])->middleware('permission:edit-quotations')->name('quotation.accept');
    Route::patch('/quotation/{id}/reject', [QuotationController::class, 'reject'])->middleware('permission:edit-quotations')->name('quotation.reject');
    Route::patch('/quotation/{id}/cancel', [QuotationController::class, 'cancel'])->middleware('permission:edit-quotations')->name('quotation.cancel');
    Route::patch('/quotation/{id}/reactivate', [QuotationController::class, 'reactivate'])->middleware('permission:edit-quotations')->name('quotation.reactivate');
    Route::delete('/quotation/{id}', [QuotationController::class, 'destroy'])->middleware('permission:delete-quotations')->name('quotation.destroy');

    Route::get('/tax-invoice', [TaxInvoiceController::class, 'index'])->middleware('permission:view-accounting')->name('tax-invoice.index');
    Route::get('/tax-invoice/create', [TaxInvoiceController::class, 'create'])->middleware('permission:create-invoices')->name('tax-invoice.create');
    Route::post('/tax-invoice', [TaxInvoiceController::class, 'store'])->middleware('permission:create-invoices')->name('tax-invoice.store');
    Route::get('/tax-invoice/{id}', [TaxInvoiceController::class, 'show'])->middleware('permission:view-accounting')->name('tax-invoice.show');
    Route::get('/tax-invoice/{id}/print', [TaxInvoiceController::class, 'print'])->middleware('permission:view-accounting')->name('tax-invoice.print');
    Route::get('/tax-invoice/{id}/edit', [TaxInvoiceController::class, 'edit'])->middleware('permission:edit-invoices')->name('tax-invoice.edit');
    Route::put('/tax-invoice/{id}', [TaxInvoiceController::class, 'update'])->middleware('permission:edit-invoices')->name('tax-invoice.update');
    Route::patch('/tax-invoice/{id}/send', [TaxInvoiceController::class, 'send'])->middleware('permission:edit-invoices')->name('tax-invoice.send');
    Route::patch('/tax-invoice/{id}/mark-as-paid', [TaxInvoiceController::class, 'markAsPaid'])->middleware('permission:edit-invoices')->name('tax-invoice.mark-as-paid');
    Route::patch('/tax-invoice/{id}/mark-as-partially-paid', [TaxInvoiceController::class, 'markAsPartiallyPaid'])->middleware('permission:edit-invoices')->name('tax-invoice.mark-as-partially-paid');
    Route::patch('/tax-invoice/{id}/mark-as-overdue', [TaxInvoiceController::class, 'markAsOverdue'])->middleware('permission:edit-invoices')->name('tax-invoice.mark-as-overdue');
    Route::patch('/tax-invoice/{id}/cancel', [TaxInvoiceController::class, 'cancel'])->middleware('permission:edit-invoices')->name('tax-invoice.cancel');
    Route::delete('/tax-invoice/{id}', [TaxInvoiceController::class, 'destroy'])->middleware('permission:delete-invoices')->name('tax-invoice.destroy');

    Route::get('/receipt', [ReceiptController::class, 'index'])->middleware('permission:view-accounting')->name('receipt.index');
    Route::get('/receipt/create', [ReceiptController::class, 'create'])->middleware('permission:create-receipts')->name('receipt.create');
    Route::post('/receipt', [ReceiptController::class, 'store'])->middleware('permission:create-receipts')->name('receipt.store');
    Route::get('/receipt/{id}', [ReceiptController::class, 'show'])->middleware('permission:view-accounting')->name('receipt.show');
    Route::get('/receipt/{id}/print', [ReceiptController::class, 'print'])->middleware('permission:view-accounting')->name('receipt.print');
    Route::get('/receipt/{id}/edit', [ReceiptController::class, 'edit'])->middleware('permission:edit-receipts')->name('receipt.edit');
    Route::put('/receipt/{id}', [ReceiptController::class, 'update'])->middleware('permission:edit-receipts')->name('receipt.update');
    Route::delete('/receipt/{id}', [ReceiptController::class, 'destroy'])->middleware('permission:delete-receipts')->name('receipt.destroy');

    Route::get('/voucher', [VoucherController::class, 'index'])->middleware('permission:view-accounting')->name('voucher.index');
    Route::get('/voucher/create', [VoucherController::class, 'create'])->middleware('permission:create-vouchers')->name('voucher.create');
    Route::post('/voucher', [VoucherController::class, 'store'])->middleware('permission:create-vouchers')->name('voucher.store');
    Route::get('/voucher/{id}', [VoucherController::class, 'show'])->middleware('permission:view-accounting')->name('voucher.show');
    Route::get('/voucher/{id}/print', [VoucherController::class, 'print'])->middleware('permission:view-accounting')->name('voucher.print');
    Route::get('/voucher/{id}/edit', [VoucherController::class, 'edit'])->middleware('permission:edit-vouchers')->name('voucher.edit');
    Route::put('/voucher/{id}', [VoucherController::class, 'update'])->middleware('permission:edit-vouchers')->name('voucher.update');
    Route::patch('/voucher/{id}/status', [VoucherController::class, 'updateStatus'])->middleware('permission:edit-vouchers')->name('voucher.updateStatus');
    Route::delete('/voucher/{id}', [VoucherController::class, 'destroy'])->middleware('permission:delete-vouchers')->name('voucher.destroy');

    // Client (trust) account ledger
    Route::get('/client-account', [\App\Http\Controllers\ClientAccountController::class, 'index'])->middleware('permission:view-accounting')->name('client-account.index');
    Route::get('/client-account/case/{id}', [\App\Http\Controllers\ClientAccountController::class, 'ledger'])->middleware('permission:view-accounting')->name('client-account.ledger');
    Route::post('/client-account/case/{id}', [\App\Http\Controllers\ClientAccountController::class, 'store'])->middleware('permission:create-receipts')->name('client-account.store');
    Route::get('/client-account/balances', [\App\Http\Controllers\ClientAccountController::class, 'balances'])->middleware('permission:view-accounting')->name('client-account.balances');
    Route::get('/client-account/balances/pdf', [\App\Http\Controllers\ClientAccountController::class, 'balancesPdf'])->middleware('permission:view-accounting')->name('client-account.balances.pdf');
    Route::controller(\App\Http\Controllers\BankAccountController::class)->middleware('permission:reconcile-client-account')->group(function () {
        Route::get('/client-account/banks', 'index')->name('bank-accounts.index');
        Route::post('/client-account/banks', 'store')->name('bank-accounts.store');
        Route::put('/client-account/banks/{id}', 'update')->name('bank-accounts.update');
        Route::delete('/client-account/banks/{id}', 'destroy')->name('bank-accounts.destroy');
    });
    Route::controller(\App\Http\Controllers\ClientAccountReconciliationController::class)->prefix('/client-account/reconciliations')->name('client-account.reconciliations.')->group(function () {
        Route::get('/', 'index')->middleware('permission:view-accounting')->name('index');
        Route::post('/', 'store')->middleware('permission:reconcile-client-account')->name('store');
        Route::get('/{id}', 'show')->middleware('permission:view-accounting')->name('show');
        Route::put('/{id}', 'update')->middleware('permission:reconcile-client-account')->name('update');
        Route::post('/{id}/assign', 'assignUnassigned')->middleware('permission:reconcile-client-account')->name('assign');
        Route::post('/{id}/sign-off', 'signOff')->middleware('permission:approve-reconciliation')->name('sign-off');
        Route::post('/{id}/reopen', 'reopen')->middleware('permission:approve-reconciliation')->name('reopen');
        Route::delete('/{id}', 'destroy')->middleware('permission:reconcile-client-account')->name('destroy');
        Route::get('/{id}/pdf', 'pdf')->middleware('permission:view-accounting')->name('pdf');
    });
    Route::post('/client-account/case/{id}/transactions/{txn}/void', [\App\Http\Controllers\ClientAccountController::class, 'void'])->middleware('permission:delete-receipts')->name('client-account.void');

    Route::get('/bill', [BillController::class, 'index'])->middleware('permission:view-accounting')->name('bill.index');
    Route::get('/bill/create', [BillController::class, 'create'])->middleware('permission:create-bills')->name('bill.create');
    Route::post('/bill', [BillController::class, 'store'])->middleware('permission:create-bills')->name('bill.store');
    Route::get('/bill/{id}', [BillController::class, 'show'])->middleware('permission:view-accounting')->name('bill.show');
    Route::get('/bill/{id}/print', [BillController::class, 'print'])->middleware('permission:view-accounting')->name('bill.print');
    Route::get('/bill/{id}/edit', [BillController::class, 'edit'])->middleware('permission:edit-bills')->name('bill.edit');
    Route::put('/bill/{id}', [BillController::class, 'update'])->middleware('permission:edit-bills')->name('bill.update');
    Route::patch('/bill/{id}/status', [BillController::class, 'updateStatus'])->middleware('permission:edit-bills')->name('bill.updateStatus');
    Route::delete('/bill/{id}', [BillController::class, 'destroy'])->middleware('permission:delete-bills')->name('bill.destroy');

    // Ledger reports (the sidebar shows them under view-accounting)
    Route::middleware('permission:view-accounting')->group(function () {
        Route::get('/general-ledger', [GeneralLedgerController::class, 'index'])->name('general-ledger.index');
        Route::get('/general-ledger/print', [GeneralLedgerController::class, 'print'])->name('general-ledger.print');
        Route::get('/detail-transaction', [DetailTransactionController::class, 'index'])->name('detail-transaction.index');
        Route::get('/detail-transaction/print', [DetailTransactionController::class, 'print'])->name('detail-transaction.print');
        Route::get('/journal-report', [JournalReportController::class, 'index'])->name('journal-report.index');
        Route::get('/journal-report/print', [JournalReportController::class, 'print'])->name('journal-report.print');
        Route::get('/balance-sheet', [BalanceSheetController::class, 'index'])->name('balance-sheet.index');
        Route::get('/profit-loss', [ProfitLossController::class, 'index'])->name('profit-loss.index');
        Route::get('/profit-loss/print', [ProfitLossController::class, 'print'])->name('profit-loss.print');
        Route::get('/trial-balance', [TrialBalanceController::class, 'index'])->name('trial-balance.index');
        Route::get('/trial-balance/print', [TrialBalanceController::class, 'print'])->name('trial-balance.print');
    });

    // ------------------------------------------------------------ Files
    Route::get('/file-management', [FileManagementController::class, 'index'])->middleware('permission:view-files')->name('file-management.index');
    Route::post('/file-management', [FileManagementController::class, 'store'])->middleware('permission:upload-files')->name('file-management.store');
    Route::get('/file-management/download/{id}', [FileManagementController::class, 'download'])->middleware('permission:download-files')->name('file-management.download');
    Route::get('/file-management/view/{hash}', [FileManagementController::class, 'view'])->middleware('permission:view-files')->name('file-management.view');
    Route::patch('/file-management/{id}/status', [FileManagementController::class, 'updateStatus'])->middleware('permission:checkout-files')->name('file-management.update-status');
    Route::post('/file-management/{id}/version', [FileManagementController::class, 'uploadVersion'])->middleware('permission:upload-files')->name('file-management.version');
    Route::patch('/file-management/{id}/share', [FileManagementController::class, 'share'])->middleware('permission:upload-files')->name('file-management.share');
    Route::get('/file-management/{id}/versions', [FileManagementController::class, 'versions'])->middleware('permission:view-files')->name('file-management.versions');
    Route::delete('/file-management/{id}', [FileManagementController::class, 'destroy'])->middleware('permission:delete-files')->name('file-management.destroy');
    Route::get('/file-management/cases', [FileManagementController::class, 'getCases'])->middleware('permission:view-files')->name('file-management.cases');
    Route::get('/file-management/stats', [FileManagementController::class, 'getStats'])->middleware('permission:view-files')->name('file-management.stats');

    // ------------------------------------------------------------ Settings
    // Global Config, including the working days (weekend + public holidays) for SLA deadlines
    Route::middleware('permission:manage-firm-settings')->controller(\App\Http\Controllers\Settings\WorkingCalendarController::class)->group(function () {
        Route::get('/settings/global', 'globalConfig')->name('settings.global');
        Route::put('/settings/working-days/weekend', 'updateWeekend')->name('settings.calendar.weekend');
        Route::post('/settings/working-days/holidays', 'storeHoliday')->name('settings.calendar.holidays.store');
        Route::delete('/settings/working-days/holidays/{holiday}', 'destroyHoliday')->name('settings.calendar.holidays.destroy');
    });

    Route::get('/settings/firm/get', [FirmSettingsController::class, 'get'])->middleware('permission:view-settings')->name('settings.firm.get');
    Route::post('/settings/firm', [FirmSettingsController::class, 'store'])->middleware('permission:manage-firm-settings')->name('settings.firm.store');

    Route::get('/settings/system/get', [SystemSettingsController::class, 'get'])->middleware('permission:view-settings')->name('settings.system.get');
    Route::post('/settings/system', [SystemSettingsController::class, 'store'])->middleware('permission:manage-system-settings')->name('settings.system.store');

    // Returns the SMTP password, so reading needs the manage permission too.
    Route::get('/settings/email/get', [EmailSettingsController::class, 'get'])->middleware('permission:manage-email-settings')->name('settings.email.get');
    Route::post('/settings/email', [EmailSettingsController::class, 'store'])->middleware('permission:manage-email-settings')->name('settings.email.store');

    Route::get('/settings/security/get', [SecuritySettingsController::class, 'get'])->middleware('permission:view-settings')->name('settings.security.get');
    Route::post('/settings/security', [SecuritySettingsController::class, 'store'])->middleware('permission:manage-security-settings')->name('settings.security.store');

    Route::get('/settings/api-security/get', [ApiSecuritySettingsController::class, 'get'])->middleware('permission:manage-security-settings')->name('settings.api-security.get');
    Route::post('/settings/api-security', [ApiSecuritySettingsController::class, 'store'])->middleware('permission:manage-security-settings')->name('settings.api-security.store');

    Route::get('/settings/weather', [WeatherSettingsController::class, 'index'])->middleware('permission:manage-weather-settings')->name('settings.weather');
    Route::post('/settings/weather', [WeatherSettingsController::class, 'store'])->middleware('permission:manage-weather-settings')->name('settings.weather.store');
    Route::post('/settings/weather/test', [WeatherSettingsController::class, 'testApi'])->middleware('permission:manage-weather-settings')->name('settings.weather.test');

    Route::get('/settings/payee', [PayeeController::class, 'index'])->middleware('permission:view-accounting')->name('payee.index');
    Route::post('/settings/payee', [PayeeController::class, 'store'])->middleware('permission:manage-firm-settings')->name('payee.store');
    Route::put('/settings/payee/{id}', [PayeeController::class, 'update'])->middleware('permission:manage-firm-settings')->name('payee.update');
    Route::patch('/settings/payee/{id}/toggle-status', [PayeeController::class, 'toggleStatus'])->middleware('permission:manage-firm-settings')->name('payee.toggle-status');
    Route::delete('/settings/payee/{id}', [PayeeController::class, 'destroy'])->middleware('permission:manage-firm-settings')->name('payee.destroy');

    Route::middleware('permission:manage-firm-settings')->group(function () {
        Route::get('/settings/opening-balance', [OpeningBalanceController::class, 'index'])->name('opening-balance.index');
        Route::post('/settings/opening-balance', [OpeningBalanceController::class, 'store'])->name('opening-balance.store');
        Route::put('/settings/opening-balance/{id}', [OpeningBalanceController::class, 'update'])->name('opening-balance.update');
        Route::delete('/settings/opening-balance/{id}', [OpeningBalanceController::class, 'destroy'])->name('opening-balance.destroy');
    });

    // Roles
    Route::middleware('permission:manage-roles')->group(function () {
        Route::get('/settings/role', [RoleController::class, 'index'])->name('settings.role');
        Route::get('/settings/role/create', [RoleController::class, 'create'])->name('settings.role.create');
        Route::post('/settings/role', [RoleController::class, 'store'])->name('settings.role.store');
        Route::get('/settings/role/{id}', [RoleController::class, 'show'])->name('settings.role.show');
        Route::get('/settings/role/{id}/edit', [RoleController::class, 'edit'])->name('settings.role.edit');
        Route::put('/settings/role/{id}', [RoleController::class, 'update'])->name('settings.role.update');
        Route::delete('/settings/role/{id}', [RoleController::class, 'destroy'])->name('settings.role.destroy');
        Route::get('/settings/role/{id}/users', [RoleController::class, 'getRoleUsers'])->name('settings.role.users');
        Route::get('/settings/permissions', [RoleController::class, 'getPermissions'])->name('settings.permissions');
    });

    // Firms (Super Administrator; the controller also checks the role)
    Route::middleware('permission:access-admin-panel')->group(function () {
        Route::resource('settings/firms', FirmController::class)->names([
            'index' => 'settings.firms.index',
            'create' => 'settings.firms.create',
            'store' => 'settings.firms.store',
            'show' => 'settings.firms.show',
            'edit' => 'settings.firms.edit',
            'update' => 'settings.firms.update',
            'destroy' => 'settings.firms.destroy',
        ]);
    });
    Route::post('/firm/switch', [FirmController::class, 'switchFirm'])->name('firm.switch');

    // Users
    Route::middleware('permission:manage-users')->group(function () {
        Route::get('/settings/user', [UserController::class, 'index'])->name('settings.user');
        Route::get('/settings/user/create', [UserController::class, 'create'])->name('settings.user.create');
        Route::post('/settings/user', [UserController::class, 'store'])->name('settings.user.store');
        Route::get('/settings/user/{id}', [UserController::class, 'show'])->name('settings.user.show');
        Route::get('/settings/user/{id}/edit', [UserController::class, 'edit'])->name('settings.user.edit');
        Route::put('/settings/user/{id}', [UserController::class, 'update'])->name('settings.user.update');
        Route::delete('/settings/user/{id}', [UserController::class, 'destroy'])->name('settings.user.destroy');
        Route::post('/settings/user/{id}/reset-password', [UserController::class, 'resetPassword'])->name('settings.user.reset-password');
        Route::post('/settings/user/{id}/verify-email', [UserController::class, 'verifyEmail'])->name('settings.user.verify-email');
    });

    // Reference data (categories, statuses, file types, agencies, ...)
    Route::middleware('permission:manage-firm-settings')->controller(\App\Http\Controllers\WorkflowTemplateController::class)->group(function () {
        Route::get('/settings/workflow', 'index')->name('settings.workflow.index');
        Route::post('/settings/workflow', 'store')->name('settings.workflow.store');
        Route::get('/settings/workflow/{template}', 'show')->name('settings.workflow.show');
        Route::put('/settings/workflow/{template}', 'update')->name('settings.workflow.update');
        Route::delete('/settings/workflow/{template}', 'destroy')->name('settings.workflow.destroy');
        Route::post('/settings/workflow/{template}/duplicate', 'duplicate')->name('settings.workflow.duplicate');
        Route::post('/settings/workflow/{template}/steps', 'storeStep')->name('settings.workflow.steps.store');
        Route::put('/settings/workflow/{template}/steps/{step}', 'updateStep')->name('settings.workflow.steps.update');
        Route::delete('/settings/workflow/{template}/steps/{step}', 'destroyStep')->name('settings.workflow.steps.destroy');
        Route::post('/settings/workflow/{template}/steps/{step}/move', 'moveStep')->name('settings.workflow.steps.move');
    });

    Route::middleware('permission:manage-firm-settings')->group(function () {
        Route::get('/settings/category', [CategoryController::class, 'index'])->name('settings.category');
        Route::post('/settings/category/type', [CategoryController::class, 'storeType'])->name('settings.category.type.store');
        Route::put('/settings/category/type/{id}', [CategoryController::class, 'updateType'])->name('settings.category.type.update');
        Route::delete('/settings/category/type/{id}', [CategoryController::class, 'destroyType'])->name('settings.category.type.destroy');

        Route::post('/settings/category/uom', [CategoryController::class, 'storeUom'])->name('settings.category.uom.store');
        Route::put('/settings/category/uom/{id}', [CategoryController::class, 'updateUom'])->name('settings.category.uom.update');
        Route::delete('/settings/category/uom/{id}', [CategoryController::class, 'destroyUom'])->name('settings.category.uom.destroy');

        Route::post('/settings/category/tax-category', [CategoryController::class, 'storeTaxCategory'])->name('settings.category.tax-category.store');
        Route::put('/settings/category/tax-category/{id}', [CategoryController::class, 'updateTaxCategory'])->name('settings.category.tax-category.update');
        Route::delete('/settings/category/tax-category/{id}', [CategoryController::class, 'destroyTaxCategory'])->name('settings.category.tax-category.destroy');

        Route::post('/settings/category/status', [CategoryController::class, 'storeStatus'])->name('settings.category.status.store');
        Route::put('/settings/category/status/{id}', [CategoryController::class, 'updateStatus'])->name('settings.category.status.update');
        Route::delete('/settings/category/status/{id}', [CategoryController::class, 'destroyStatus'])->name('settings.category.status.destroy');

        Route::post('/settings/category/file-type', [CategoryController::class, 'storeFileType'])->name('settings.category.file-type.store');
        Route::put('/settings/category/file-type/{id}', [CategoryController::class, 'updateFileType'])->name('settings.category.file-type.update');
        Route::delete('/settings/category/file-type/{id}', [CategoryController::class, 'destroyFileType'])->name('settings.category.file-type.destroy');

        Route::post('/settings/category/specialization', [CategoryController::class, 'storeSpecialization'])->name('settings.specialization.store');
        Route::put('/settings/category/specialization/{id}', [CategoryController::class, 'updateSpecialization'])->name('settings.specialization.update');
        Route::delete('/settings/category/specialization/{id}', [CategoryController::class, 'destroySpecialization'])->name('settings.specialization.destroy');

        Route::post('/settings/category/event-status', [CategoryController::class, 'storeEventStatus'])->name('settings.category.event-status.store');
        Route::put('/settings/category/event-status/{id}', [CategoryController::class, 'updateEventStatus'])->name('settings.category.event-status.update');
        Route::delete('/settings/category/event-status/{id}', [CategoryController::class, 'destroyEventStatus'])->name('settings.category.event-status.destroy');

        Route::post('/settings/category/expense-category', [CategoryController::class, 'storeExpenseCategory'])->name('settings.category.expense-category.store');
        Route::put('/settings/category/expense-category/{expenseCategory}', [CategoryController::class, 'updateExpenseCategory'])->name('settings.category.expense-category.update');
        Route::delete('/settings/category/expense-category/{expenseCategory}', [CategoryController::class, 'destroyExpenseCategory'])->name('settings.category.expense-category.destroy');

        Route::post('/settings/category/section-type', [CategoryController::class, 'storeSectionType'])->name('settings.category.section-type.store');
        Route::put('/settings/category/section-type/{id}', [CategoryController::class, 'updateSectionType'])->name('settings.category.section-type.update');
        Route::delete('/settings/category/section-type/{id}', [CategoryController::class, 'destroySectionType'])->name('settings.category.section-type.destroy');

        Route::get('/settings/category/section-type/{sectionTypeId}/documents', [CategoryController::class, 'getDocuments'])->name('settings.category.documents.get');
        Route::post('/settings/category/documents', [CategoryController::class, 'storeDocument'])->name('settings.category.documents.store');
        Route::put('/settings/category/documents/{id}', [CategoryController::class, 'updateDocument'])->name('settings.category.documents.update');
        Route::delete('/settings/category/documents/{id}', [CategoryController::class, 'destroyDocument'])->name('settings.category.documents.destroy');

        Route::get('/settings/category/section-type/{sectionTypeId}/custom-fields', [CategoryController::class, 'getCustomFields'])->name('settings.category.custom-fields.get');
        Route::post('/settings/category/custom-fields', [CategoryController::class, 'storeCustomField'])->name('settings.category.custom-fields.store');
        Route::put('/settings/category/custom-fields/{id}', [CategoryController::class, 'updateCustomField'])->name('settings.category.custom-fields.update');
        Route::delete('/settings/category/custom-fields/{id}', [CategoryController::class, 'destroyCustomField'])->name('settings.category.custom-fields.destroy');

        Route::get('/settings/agency', [AgencyController::class, 'index'])->name('settings.agency.index');
        Route::post('/settings/agency', [AgencyController::class, 'store'])->name('settings.agency.store');
        Route::post('/settings/agency/bulk', [AgencyController::class, 'bulkStore'])->name('settings.agency.bulk');
        Route::put('/settings/agency/{agency}', [AgencyController::class, 'update'])->name('settings.agency.update');
        Route::delete('/settings/agency/{agency}', [AgencyController::class, 'destroy'])->name('settings.agency.destroy');
    });

    // Activity log
    Route::middleware('permission:manage-system-logs')->group(function () {
        Route::get('/settings/log', [ActivityLogController::class, 'index'])->name('settings.log');
        Route::get('/settings/log/data', [ActivityLogController::class, 'getLogs'])->name('settings.log.data');
        Route::delete('/settings/log/clear', [ActivityLogController::class, 'clearLogs'])->name('settings.log.clear');
    });
});

require __DIR__.'/auth.php';
