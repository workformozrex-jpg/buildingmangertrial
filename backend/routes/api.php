<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BuildingController;
use App\Http\Controllers\Api\BuildingFinanceController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\OfficeController;
use App\Http\Controllers\Api\OfficePhotoController;
use App\Http\Controllers\Api\PartnerController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\TemplatesController;
use App\Http\Controllers\Api\EmailsController;
use App\Http\Controllers\Api\MailServerController;
use App\Http\Controllers\Api\PortalController;
use App\Http\Controllers\Api\PublicController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\TagController;
use App\Http\Controllers\Api\TenantController;
use App\Http\Controllers\Api\TenantMoveController;
use App\Http\Controllers\Api\TenantRecordsController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
| All routes are prefixed with /api (Laravel default).
| Roles:
|   admin       everything, including logins
|   manager     sub-admin for the buildings assigned to them
|   accountant  invoices, payments, deposits, expenses (all buildings)
|   ca          chartered accountant: read-only + reports + partner ledgers
|   tenant      only /portal (their own records)
*/

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// ---------- Public website (no login): offices available right now ----------
Route::middleware('throttle:120,1')->prefix('public')->group(function () {
    Route::get('/offices', [PublicController::class, 'offices']);
    Route::get('/offices/{office}', [PublicController::class, 'office']);
});

Route::middleware('auth:sanctum')->group(function () {
    // ---------- Every login ----------
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/me/password', [AuthController::class, 'changePassword']);

    // ---------- Tenant portal ----------
    Route::middleware('role:tenant')->prefix('portal')->group(function () {
        Route::get('/', [PortalController::class, 'index']);
        Route::get('/invoices/{invoice}/pdf', [PortalController::class, 'invoicePdf']);
        Route::get('/documents/{document}/download', [PortalController::class, 'document']);
    });

    // ---------- Read: all office staff (admin, manager, accountant, ca) ----------
    Route::middleware('role:admin,manager,accountant,ca')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/buildings', [BuildingController::class, 'index']);
        Route::get('/buildings/{building}', [BuildingController::class, 'show']);
        Route::get('/buildings/{building}/offices', [OfficeController::class, 'index']);
        Route::get('/buildings/{building}/documents', [BuildingController::class, 'documents']);
        Route::get('/offices/{office}/history', [OfficeController::class, 'history']);
        Route::get('/tenants', [TenantController::class, 'index']);
        Route::get('/tenants/{tenant}', [TenantController::class, 'show']);
        Route::get('/tenants/{tenant}/agreement', [TenantController::class, 'agreement']);
        Route::get('/settings/company', [SettingsController::class, 'company']);
        Route::get('/lessors', [SettingsController::class, 'index']);
        Route::get('/lessors/{lessor}/image/{kind}', [SettingsController::class, 'image']);
        Route::get('/settings/templates', [TemplatesController::class, 'index']);
        Route::get('/settings/invoice-preview', [TemplatesController::class, 'invoicePreview']);
        Route::get('/settings/agreement-template', [TemplatesController::class, 'agreementTemplate']);
        Route::get('/companies', [CompanyController::class, 'index']);
        Route::get('/companies/{company}', [CompanyController::class, 'show']);
        Route::get('/invoices', [InvoiceController::class, 'index']);
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show']);
        Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf']);
        Route::get('/expenses', [ExpenseController::class, 'index']);
        Route::get('/tags', [TagController::class, 'index']);
        Route::get('/contacts/meta', [ContactController::class, 'meta']);
        Route::get('/contacts', [ContactController::class, 'index']);
        Route::get('/contacts/{contact}', [ContactController::class, 'show']);
        Route::get('/documents/{document}/download', [DocumentController::class, 'download']);
        Route::get('/buildings/{building}/money-sources', [BuildingFinanceController::class, 'moneySources']);

        // Reports (scoped to the buildings each login can see)
        Route::get('/reports/gst-summary', [ReportController::class, 'gstSummary']);
        Route::get('/reports/invoices.csv', [ReportController::class, 'invoicesCsv']);
        Route::get('/reports/payments.csv', [ReportController::class, 'paymentsCsv']);
        Route::get('/reports/expenses.csv', [ReportController::class, 'expensesCsv']);
    });

    // ---------- Partners and ledgers: read (admin, accountant, CA) ----------
    Route::middleware('role:admin,accountant,ca')->group(function () {
        Route::get('/partners', [PartnerController::class, 'index']);
        Route::get('/partners/{partner}', [PartnerController::class, 'show']);
        Route::get('/buildings/{building}/ledger', [BuildingFinanceController::class, 'ledger']);
        Route::get('/buildings/{building}/profit-preview', [BuildingFinanceController::class, 'profitPreview']);
    });

    // ---------- Partners and ledgers: record money (admin, accountant) ----------
    Route::middleware('role:admin,accountant')->group(function () {
        Route::post('/buildings/{building}/partner-entries', [BuildingFinanceController::class, 'storeEntry']);
        Route::delete('/partner-entries/{entry}', [BuildingFinanceController::class, 'destroyEntry']);
        Route::post('/buildings/{building}/profit-runs', [BuildingFinanceController::class, 'storeProfitRun']);
        Route::delete('/profit-runs/{run}', [BuildingFinanceController::class, 'destroyProfitRun']);
    });

    // ---------- Admin + manager: property operations ----------
    Route::middleware('role:admin,manager')->group(function () {
        Route::post('/buildings/{building}/offices', [OfficeController::class, 'store']);
        Route::get('/offices/{office}/photos', [OfficePhotoController::class, 'index']);
        Route::post('/offices/{office}/photos', [OfficePhotoController::class, 'store']);
        Route::put('/office-photos/{photo}', [OfficePhotoController::class, 'update']);
        Route::delete('/office-photos/{photo}', [OfficePhotoController::class, 'destroy']);
        Route::put('/offices/{office}', [OfficeController::class, 'update']);
        Route::delete('/offices/{office}', [OfficeController::class, 'destroy']);

        Route::post('/tenants', [TenantController::class, 'store']);
        Route::put('/tenants/{tenant}', [TenantController::class, 'update']);
        Route::delete('/tenants/{tenant}', [TenantController::class, 'destroy']);
        Route::post('/tenants/{tenant}/move', [TenantMoveController::class, 'move']);
        Route::put('/tenants/{tenant}/handover', [TenantController::class, 'handover']);

        Route::post('/companies', [CompanyController::class, 'store']);
        Route::put('/companies/{company}', [CompanyController::class, 'update']);
        Route::post('/companies/{company}/tenants', [CompanyController::class, 'attach']);
        Route::delete('/companies/{company}/tenants/{tenant}', [CompanyController::class, 'detach']);
        Route::delete('/companies/{company}', [CompanyController::class, 'destroy']);

        Route::post('/tenants/{tenant}/electricity-bills', [TenantRecordsController::class, 'storeElectricity']);
        Route::put('/electricity-bills/{bill}', [TenantRecordsController::class, 'updateElectricity']);
        Route::delete('/electricity-bills/{bill}', [TenantRecordsController::class, 'destroyElectricity']);

        Route::post('/contacts', [ContactController::class, 'store']);
        Route::put('/contacts/{contact}', [ContactController::class, 'update']);
    });

    // ---------- Admin + manager + accountant: money ----------
    Route::middleware('role:admin,manager,accountant')->group(function () {
        Route::post('/invoices', [InvoiceController::class, 'store']);
        Route::post('/invoices/{invoice}/send', [InvoiceController::class, 'send']);
        Route::post('/invoices/{invoice}/remind', [InvoiceController::class, 'remind']);

        // Emails: log, schedule, rent increase / renewal notices, send again
        Route::get('/emails', [EmailsController::class, 'log']);
        Route::get('/settings/email-schedule', [EmailsController::class, 'schedule']);
        Route::get('/tenants/{tenant}/notices/{kind}', [EmailsController::class, 'previewNotice']);
        Route::post('/tenants/{tenant}/notices/{kind}', [EmailsController::class, 'sendNotice']);
        Route::post('/emails/{log}/resend', [EmailsController::class, 'resend']);
        Route::post('/invoices/{invoice}/payments', [InvoiceController::class, 'storePayment']);
        Route::post('/tenants/{tenant}/electricity-invoice', [InvoiceController::class, 'electricity']);
        Route::put('/tenants/{tenant}/deposit', [TenantRecordsController::class, 'saveDeposit']);
        Route::post('/tenants/{tenant}/deposit/receipts', [TenantRecordsController::class, 'storeDepositReceipt']);
        Route::post('/electricity-bills/{bill}/payments', [TenantRecordsController::class, 'storeElectricityPayment']);

        Route::post('/expenses', [ExpenseController::class, 'store']);
        Route::put('/expenses/{expense}', [ExpenseController::class, 'update']);
        Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy']);
        Route::post('/expenses/{expense}/payments', [ExpenseController::class, 'storePayment']);

        Route::post('/documents', [DocumentController::class, 'store']);
        Route::delete('/documents/{document}', [DocumentController::class, 'destroy']);
    });

    // ---------- Admin + accountant: corrections ----------
    Route::middleware('role:admin,accountant')->group(function () {
        Route::post('/invoices/{invoice}/cancel', [InvoiceController::class, 'cancel']);
        Route::delete('/payments/{payment}', [InvoiceController::class, 'destroyPayment']);
        Route::delete('/expense-payments/{payment}', [ExpenseController::class, 'destroyPayment']);
        Route::delete('/electricity-payments/{payment}', [TenantRecordsController::class, 'destroyElectricityPayment']);
        Route::delete('/deposit-receipts/{receipt}', [TenantRecordsController::class, 'destroyDepositReceipt']);
        Route::post('/invoices/generate', [InvoiceController::class, 'generate']);
    });

    // ---------- Admin only ----------
    Route::middleware('role:admin')->group(function () {
        Route::post('/buildings', [BuildingController::class, 'store']);
        Route::put('/buildings/{building}', [BuildingController::class, 'update']);
        Route::delete('/buildings/{building}', [BuildingController::class, 'destroy']);

        // Company profile (invoices, invoice emails, rent agreements)
        // Our companies (each building belongs to one)
        Route::post('/lessors', [SettingsController::class, 'store']);
        Route::put('/lessors/{lessor}', [SettingsController::class, 'update']);
        Route::delete('/lessors/{lessor}', [SettingsController::class, 'destroy']);
        Route::post('/lessors/{lessor}/default', [SettingsController::class, 'makeDefault']);
        Route::post('/lessors/{lessor}/image/{kind}', [SettingsController::class, 'uploadImage']);
        Route::delete('/lessors/{lessor}/image/{kind}', [SettingsController::class, 'deleteImage']);

        // Formats: email texts, invoice texts, rent agreement template
        Route::put('/settings/templates/{key}', [TemplatesController::class, 'update']);
        Route::put('/settings/email-schedule', [EmailsController::class, 'updateSchedule']);
        Route::post('/expenses/{expense}/approve', [ExpenseController::class, 'approve']);
        Route::post('/expenses/{expense}/reject', [ExpenseController::class, 'reject']);
        Route::get('/settings/mail-server', [MailServerController::class, 'show']);
        Route::put('/settings/mail-server', [MailServerController::class, 'update']);
        Route::post('/settings/mail-server/test', [MailServerController::class, 'test'])->middleware('throttle:10,1');
        Route::delete('/settings/templates/{key}', [TemplatesController::class, 'reset']);
        Route::post('/settings/agreement-template', [TemplatesController::class, 'uploadAgreementTemplate']);
        Route::delete('/settings/agreement-template', [TemplatesController::class, 'resetAgreementTemplate']);

        // Partners, their shares and the company bank accounts of each building
        Route::post('/partners', [PartnerController::class, 'store']);
        Route::put('/partners/{partner}', [PartnerController::class, 'update']);
        Route::delete('/partners/{partner}', [PartnerController::class, 'destroy']);
        Route::put('/buildings/{building}/partners', [BuildingFinanceController::class, 'saveShares']);
        Route::post('/buildings/{building}/bank-accounts', [BuildingFinanceController::class, 'storeAccount']);
        Route::put('/bank-accounts/{account}', [BuildingFinanceController::class, 'updateAccount']);
        Route::delete('/bank-accounts/{account}', [BuildingFinanceController::class, 'destroyAccount']);

        Route::post('/tags', [TagController::class, 'store']);
        Route::put('/tags/{tag}', [TagController::class, 'update']);
        Route::delete('/tags/{tag}', [TagController::class, 'destroy']);

        Route::delete('/contacts/{contact}', [ContactController::class, 'destroy']);
        Route::get('/documents/{document}/id-number', [DocumentController::class, 'revealId']);

        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);
    });
});
