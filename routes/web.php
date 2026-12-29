<?php

use App\Http\Controllers\AiUsageController;
use App\Http\Controllers\BillingPlanController;
use App\Http\Controllers\BrandingSettingsController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\AppReleaseController;
use App\Http\Controllers\ClientRepositoryController;
use App\Http\Controllers\CodeReviewController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\ClientServerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\MonitoredEndpointController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PricingPresetController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ScopeController;
use App\Http\Controllers\SubscriptionBillController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VoiceCommandController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // The Game (docs/game.md): the board, the moves, the ledger and the settings.
    Route::prefix('game')->name('game.')->controller(GameController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/scan', 'scan')->name('scan');
        Route::post('/events', 'storeRequest')->name('events.store');
        Route::get('/events/{event}', 'showEvent')->name('events.show');
        Route::post('/events/{event}/respond', 'respond')->name('events.respond');
        Route::post('/events/{event}/snooze', 'snooze')->name('events.snooze');
        Route::post('/events/{event}/dismiss', 'dismiss')->name('events.dismiss');
        Route::get('/actions/{action}', 'showAction')->name('actions.show');
        Route::post('/actions/{action}/send', 'sendAction')->name('actions.send');
        Route::post('/actions/{action}/redraft', 'redraftAction')->name('actions.redraft');
        Route::delete('/actions/{action}', 'cancelAction')->name('actions.cancel');
        Route::get('/ledger', 'ledger')->name('ledger');
        Route::post('/ledger', 'storeLedger')->name('ledger.store');
        Route::delete('/ledger/{entry}', 'destroyLedger')->name('ledger.destroy');
        Route::middleware('can:manage-settings')->group(function () {
            Route::get('/settings', 'settings')->name('settings');
            Route::post('/settings', 'updateSettings')->name('settings.update');
        });
    });

    // Clients
    Route::resource('clients', ClientController::class);
    Route::get('/clients/{client}/statement', [ClientController::class, 'statement'])->name('clients.statement');
    Route::get('/clients/{client}/statement/download', [ClientController::class, 'statementDownload'])->name('clients.statement.download');
    Route::post('/clients/{client}/presets', [PricingPresetController::class, 'store'])->name('presets.store');
    Route::put('/clients/{client}/presets/{preset}', [PricingPresetController::class, 'update'])->name('presets.update');
    Route::delete('/clients/{client}/presets/{preset}', [PricingPresetController::class, 'destroy'])->name('presets.destroy');

    // Invoices
    Route::resource('invoices', InvoiceController::class);
    Route::get('/invoices-download-all', [InvoiceController::class, 'downloadAll'])->name('invoices.download-all');
    Route::post('/invoices/{invoice}/transition', [InvoiceController::class, 'transition'])->name('invoices.transition');
    Route::post('/invoices/{invoice}/duplicate', [InvoiceController::class, 'duplicate'])->name('invoices.duplicate');
    Route::post('/invoices/{invoice}/apply-preset', [InvoiceController::class, 'applyPreset'])->name('invoices.apply-preset');
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::get('/invoices/{invoice}/pdf/download', [InvoiceController::class, 'downloadPdf'])->name('invoices.pdf.download');

    // Billing plans (recurring invoices generated per period)
    Route::post('/billing-plans/generate-due', [BillingPlanController::class, 'generateDue'])->name('billing-plans.generate-due');
    Route::resource('billing-plans', BillingPlanController::class)->parameters(['billing-plans' => 'billingPlan']);
    Route::post('/billing-plans/{billingPlan}/generate', [BillingPlanController::class, 'generate'])->name('billing-plans.generate');
    Route::post('/billing-plans/{billingPlan}/status', [BillingPlanController::class, 'setStatus'])->name('billing-plans.status');

    // Products (catalogue used by billing plans)
    Route::resource('products', ProductController::class)->only(['index', 'store', 'update', 'destroy']);

    // Voice assistant (natural-language commands → UI actions)
    Route::post('/voice/interpret', [VoiceCommandController::class, 'interpret'])
        ->middleware('throttle:60,1')
        ->name('voice.interpret');

    // Payments
    Route::post('/invoices/{invoice}/payments', [PaymentController::class, 'store'])->name('payments.store');
    Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])->name('payments.destroy');

    // Client Repositories
    Route::post('/clients/{client}/repositories', [ClientRepositoryController::class, 'store'])->name('repositories.store');
    Route::put('/clients/{client}/repositories/{repository}', [ClientRepositoryController::class, 'update'])->name('repositories.update');
    Route::delete('/clients/{client}/repositories/{repository}', [ClientRepositoryController::class, 'destroy'])->name('repositories.destroy');
    Route::get('/clients/{client}/github-activity', [ClientRepositoryController::class, 'activity'])->name('clients.github-activity');

    // Mobile app builds (APK downloads)
    Route::get('/app', [AppReleaseController::class, 'index'])->name('app.releases');
    Route::post('/app/releases', [AppReleaseController::class, 'store'])->middleware('can:manage-settings')->name('app.releases.store');
    Route::delete('/app/releases/{release}', [AppReleaseController::class, 'destroy'])->middleware('can:manage-settings')->name('app.releases.destroy');

    // Code reviews (AI review of pull requests for deployment)
    Route::get('/code-reviews', [CodeReviewController::class, 'index'])->name('code-reviews.index');
    Route::get('/clients/{client}/code-reviews/create', [CodeReviewController::class, 'create'])->name('code-reviews.create');
    Route::get('/clients/{client}/repositories/{repository}/pulls', [CodeReviewController::class, 'pulls'])->name('code-reviews.pulls');
    Route::post('/clients/{client}/code-reviews', [CodeReviewController::class, 'store'])->name('code-reviews.store');
    Route::get('/code-reviews/{codeReview}', [CodeReviewController::class, 'show'])->name('code-reviews.show');
    Route::delete('/code-reviews/{codeReview}', [CodeReviewController::class, 'destroy'])->name('code-reviews.destroy');
    Route::get('/api/github/repos', [ClientRepositoryController::class, 'githubRepos'])->name('api.github.repos');
    Route::get('/api/github/branches', [ClientRepositoryController::class, 'githubBranches'])->name('api.github.branches');

    // Client Services
    Route::post('/clients/{client}/services', [ClientController::class, 'storeService'])->name('services.store');
    Route::put('/clients/{client}/services/{service}', [ClientController::class, 'updateService'])->name('services.update');
    Route::delete('/clients/{client}/services/{service}', [ClientController::class, 'destroyService'])->name('services.destroy');

    // Client Servers (SSH)
    Route::post('/clients/{client}/servers', [ClientServerController::class, 'store'])->name('servers.store');
    Route::delete('/clients/{client}/servers/{server}', [ClientServerController::class, 'destroy'])->name('servers.destroy');
    Route::post('/api/test-ssh', [ClientServerController::class, 'testConnection'])->name('api.test-ssh');

    // Reports
    Route::resource('reports', ReportController::class);
    Route::post('/reports/{report}/generate', [ReportController::class, 'generate'])->name('reports.generate');
    Route::post('/reports/{report}/regenerate', [ReportController::class, 'regenerate'])->name('reports.regenerate');
    Route::post('/reports/{report}/transition', [ReportController::class, 'transition'])->name('reports.transition');
    Route::post('/reports/{report}/send', [ReportController::class, 'send'])->name('reports.send');
    Route::put('/reports/{report}/summary', [ReportController::class, 'updateSummary'])->name('reports.update-summary');
    Route::put('/reports/{report}/server-summary', [ReportController::class, 'updateServerSummary'])->name('reports.update-server-summary');
    Route::post('/reports/{report}/link-invoice', [ReportController::class, 'linkInvoice'])->name('reports.link-invoice');
    Route::post('/reports/{report}/unlink-invoice', [ReportController::class, 'unlinkInvoice'])->name('reports.unlink-invoice');
    Route::get('/reports/{report}/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
    Route::get('/reports/{report}/pdf/download', [ReportController::class, 'downloadPdf'])->name('reports.pdf.download');
    Route::post('/reports/{report}/feedback', [ReportController::class, 'submitFeedback'])->name('reports.feedback');
    Route::post('/reports/{report}/feedback/preview', [ReportController::class, 'previewFeedback'])->name('reports.feedback.preview');
    Route::post('/reports/{report}/feedback/accept', [ReportController::class, 'acceptFeedback'])->name('reports.feedback.accept');
    Route::post('/reports/{report}/feedback/reject', [ReportController::class, 'rejectFeedback'])->name('reports.feedback.reject');
    Route::put('/reports/{report}/uptime-score', [ReportController::class, 'updateUptimeScore'])->name('reports.update-uptime-score');
    Route::get('/api/clients/{client}/invoices', [ReportController::class, 'clientInvoices'])->name('api.client.invoices');

    // Scopes
    Route::resource('scopes', ScopeController::class);
    Route::post('/scopes/{scope}/generate', [ScopeController::class, 'generate'])->name('scopes.generate');
    Route::post('/scopes/{scope}/refine-section', [ScopeController::class, 'refineSection'])->name('scopes.refine-section');
    Route::put('/scopes/{scope}/sections', [ScopeController::class, 'updateSections'])->name('scopes.update-sections');
    Route::put('/scopes/{scope}/items', [ScopeController::class, 'updateItems'])->name('scopes.update-items');
    Route::post('/scopes/{scope}/link-invoice', [ScopeController::class, 'linkInvoice'])->name('scopes.link-invoice');
    Route::post('/scopes/{scope}/unlink-invoice', [ScopeController::class, 'unlinkInvoice'])->name('scopes.unlink-invoice');
    Route::get('/scopes/{scope}/pdf', [ScopeController::class, 'pdf'])->name('scopes.pdf');
    Route::get('/scopes/{scope}/pdf/download', [ScopeController::class, 'downloadPdf'])->name('scopes.pdf.download');
    Route::post('/scopes/{scope}/send', [ScopeController::class, 'send'])->name('scopes.send');
    Route::post('/scopes/{scope}/approve', [ScopeController::class, 'approve'])->name('scopes.approve');

    // Uptime Monitoring
    Route::resource('uptime', MonitoredEndpointController::class);
    Route::post('/uptime/{endpoint}/check', [MonitoredEndpointController::class, 'check'])->name('uptime.check');

    // Subscriptions
    Route::resource('subscriptions', SubscriptionBillController::class)->except(['show']);
    Route::post('/subscriptions/{subscription}/mark-paid', [SubscriptionBillController::class, 'markPaid'])->name('subscriptions.mark-paid');

    // Admin only routes
    Route::middleware(['can:manage-settings'])->group(function () {
        Route::get('/settings/branding', [BrandingSettingsController::class, 'edit'])->name('settings.branding');
        Route::put('/settings/branding', [BrandingSettingsController::class, 'update'])->name('settings.branding.update');
        Route::get('/settings/report-preferences', [ReportController::class, 'preferences'])->name('settings.report-preferences');
        Route::get('/settings/ai-usage', [AiUsageController::class, 'index'])->name('settings.ai-usage');
        Route::put('/settings/ai-usage/budget', [AiUsageController::class, 'updateBudget'])->name('settings.ai-usage.budget');

        Route::get('/logs', [LogController::class, 'index'])->name('logs.index');
        Route::get('/logs/download', [LogController::class, 'download'])->name('logs.download');
        Route::post('/logs/clear', [LogController::class, 'clear'])->name('logs.clear');
    });

    Route::middleware(['can:manage-users'])->group(function () {
        Route::resource('users', UserController::class)->except(['show']);
    });
});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';

// Signed-in users download directly; phones use a short-lived signed link (no session needed).
Route::get('/app/releases/{release}/download', [AppReleaseController::class, 'download'])->name('app.releases.download');
