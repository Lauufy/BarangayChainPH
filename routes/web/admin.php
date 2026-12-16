<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BlockchainLedgerController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DocumentAuthenticationController;
use App\Http\Controllers\Admin\ExportController;
use App\Http\Controllers\Admin\IdentityReviewController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PaymentSettingsController;
use App\Http\Controllers\Admin\PermitController;
use App\Http\Controllers\Admin\ProfileController as AdminProfileController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ResidentController;
use App\Http\Controllers\Admin\SmartContractController;
use App\Http\Controllers\Admin\TicketInboxController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Citizen\ServiceApplicationController;
use App\Http\Controllers\Citizen\ServiceRequestController;
use App\Http\Controllers\Shared\PermitResubmissionController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// ===== Admin and staff routes =====

Route::middleware(['auth', 'nocache', 'role:admin,staff'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        Route::prefix('payments')->name('payments.')->group(function () {
            Route::middleware('role:admin')->controller(PaymentSettingsController::class)->group(function () {
                Route::get('qr/{option?}', [\App\Http\Controllers\Citizen\PaymentController::class,'qr'])->name('qr');
                Route::get('settings','index')->name('settings');
                Route::post('settings','settings')->name('save');
                Route::post('options/{option}/toggle','toggle')->name('toggle');
                Route::post('discounts/{discount}','editDiscount')->name('discount.update');
                Route::post('fees','fee')->name('fee');
                Route::post('discounts','discount')->name('discount');
            });
            Route::middleware('permission:permits.payments')->controller(PaymentController::class)->group(function () {
                Route::get('/','index')->name('index');
                Route::get('{payment}/receipt',[\App\Http\Controllers\Shared\PaymentReceiptController::class,'show'])->name('receipt');
                Route::get('{payment}/proof','proof')->name('proof');
                Route::post('{payment}/review','review')->name('review');
                Route::post('requests/{serviceRequest}/cash','cash')->name('cash');
                Route::post('requests/{serviceRequest}/discount','discount')->name('apply');
            });
        });

        // Admin and staff home dashboard.
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/sections/stats', [DashboardController::class, 'stats'])->name('dashboard.sections.stats');
        Route::get('/dashboard/sections/workload', [DashboardController::class, 'workload'])->name('dashboard.sections.workload');
        Route::get('/dashboard/sections/charts', [DashboardController::class, 'charts'])->name('dashboard.sections.charts');
        Route::get('/dashboard/sections/recent', [DashboardController::class, 'recent'])->name('dashboard.sections.recent');

        // Show the admin profile.
        Route::get('/profile', [AdminProfileController::class, 'show'])->name('profile');
        // Update the admin profile details.
        Route::put('/profile', [AdminProfileController::class, 'update'])->name('profile.update');
        // Serve the admin profile photo file.
        Route::get('/profile/photo', [AdminProfileController::class, 'showPhoto'])->name('profile.photo.show');
        // Upload a new admin profile photo.
        Route::post('/profile/photo', [AdminProfileController::class, 'photo'])->name('profile.photo');
        // Update the two-factor setting.
        Route::put('/profile/two-factor', [AdminProfileController::class, 'updateTwoFactor'])
            ->name('profile.two-factor');

        // Show the notifications list.
        Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/sections/list', [AdminNotificationController::class, 'section'])->name('notifications.sections.list');

        // Mark all notifications as read.
        Route::post('/notifications/read-all', [AdminNotificationController::class, 'readAll'])
            ->name('notifications.read-all');

        // Mark one notification as read.
        Route::post('/notifications/{id}/read', [AdminNotificationController::class, 'read'])
            ->name('notifications.read');

        // User management.
        Route::middleware('permission:users.view')->group(function () {
            Route::get('/users/history/{record}', [UserController::class, 'requestHistory'])
                ->where('record', '(account|resident)-[1-9][0-9]{0,17}')
                ->middleware('permission:permits.review')->name('users.history');
            // List, create, update, and delete users.
            Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy'])
                ->middlewareFor('store', 'permission:users.add')
                ->middlewareFor('update', 'permission:users.update')
                ->middlewareFor('destroy', 'role:admin');
            Route::get('/users/sections/stats', [UserController::class, 'sectionStats'])
                ->name('users.sections.stats');
            Route::get('/users/sections/table', [UserController::class, 'sectionTable'])
                ->name('users.sections.table');
            Route::get('/users/employee-id-suggestion', [UserController::class, 'employeeIdSuggestion'])
                ->middleware('permission:users.add')
                ->name('users.employee-id-suggestion');

            // Change a user's account status.
            Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])
                ->middleware('permission:users.change-status')->name('users.status');

            // Show a user's permissions.
            Route::get('/users/{user}/permissions', [UserController::class, 'permissions'])
                ->middleware('permission:users.manage-permissions')->name('users.permissions');

            // Save a user's permissions.
            Route::put('/users/{user}/permissions', [UserController::class, 'updatePermissions'])
                ->middleware('permission:users.manage-permissions')->name('users.permissions.update');

            // Legacy users export URL, forwards to the shared export route as CSV.
            Route::get('/users/export', fn (Request $request) => redirect()->route(
                'admin.exports.show',
                ['module' => 'users', 'format' => 'csv'] + $request->query()
            ))->name('users.export');
        });

        // Resident registry is separate from account management.
        Route::middleware('permission:residents.view')->group(function (): void {
            Route::get('/residents', [ResidentController::class, 'index'])->name('residents.index');
            Route::get('/residents/register-with-id', [ResidentController::class, 'createWithId'])
                ->middleware(['permission:residents.add', 'permission:residents.verify-in-person'])->name('residents.register-with-id');
            Route::post('/residents/register-with-id', [ResidentController::class, 'storeWithId'])
                ->middleware(['permission:residents.add', 'permission:residents.verify-in-person'])->name('residents.store-with-id');
            Route::post('/residents', [ResidentController::class, 'store'])->middleware('permission:residents.add')->name('residents.store');
            Route::post('/residents/{resident}/in-person-verification', [ResidentController::class, 'verifyInPerson'])
                ->whereNumber('resident')->middleware('permission:residents.verify-in-person')->name('residents.verify-in-person');
            Route::post('/residents/{resident}/sign-in-details', [ResidentController::class, 'issueSignInDetails'])
                ->whereNumber('resident')->middleware('permission:residents.issue-sign-in')->name('residents.issue-sign-in');
            Route::patch('/residents/{resident}', [ResidentController::class, 'update'])->whereNumber('resident')->middleware('permission:residents.update')->name('residents.update');
        });

        // Shared export endpoint for all modules, limited to 10 per minute.
        // ExportController must check the permission for each module and audit-log every export.
        Route::get('/exports/{module}', [ExportController::class, 'show'])
            ->where('module', '[a-z\-]+')
            ->middleware('throttle:10,1')
            ->name('exports.show');

        // Permit management (needs the permits.review permission).
        Route::middleware('permission:permits.review')
            ->controller(PermitController::class)
            ->group(function () {
                Route::get('/permits/walk-in', [ServiceApplicationController::class, 'walkIn'])
                    ->middleware('permission:permits.walk-in')->name('permits.walk-in');
                Route::get('/permits/walk-in/manual', [ServiceApplicationController::class, 'walkInServices'])
                    ->middleware('permission:permits.walk-in')->name('permits.walk-in.manual');
                Route::get('/permits/walk-in/registered', [ServiceApplicationController::class, 'walkInAccountSearch'])
                    ->middleware(['permission:permits.walk-in', 'permission:users.view'])->name('permits.walk-in.registered');
                Route::post('/permits/walk-in/registered/search', [ServiceApplicationController::class, 'walkInAccountLookup'])
                    ->middleware(['permission:permits.walk-in', 'permission:users.view'])->name('permits.walk-in.registered.search');
                Route::get('/permits/walk-in/registered/{resident}/services', [ServiceApplicationController::class, 'walkInAccountServices'])
                    ->whereNumber('resident')->middleware(['permission:permits.walk-in', 'permission:users.view'])->name('permits.walk-in.registered.services');
                Route::get('/permits/walk-in/registered/{resident}/{slug}', [ServiceApplicationController::class, 'walkInAccountCreate'])
                    ->where(['resident' => '[0-9]+', 'slug' => '[a-z\-]+'])
                    ->middleware(['permission:permits.walk-in', 'permission:users.view'])->name('permits.walk-in.registered.create');
                Route::post('/permits/walk-in/registered/{resident}/{slug}', [ServiceApplicationController::class, 'walkInAccountStore'])
                    ->where(['resident' => '[0-9]+', 'slug' => '[a-z\-]+'])
                    ->middleware(['permission:permits.walk-in', 'permission:users.view'])->name('permits.walk-in.registered.store');
                Route::get('/permits/walk-in/{slug}', [ServiceApplicationController::class, 'walkInCreate'])
                    ->where('slug', '[a-z\-]+')->middleware('permission:permits.walk-in')->name('permits.walk-in.create');
                Route::post('/permits/walk-in/{slug}', [ServiceApplicationController::class, 'walkInStore'])
                    ->where('slug', '[a-z\-]+')->middleware('permission:permits.walk-in')->name('permits.walk-in.store');
                Route::get('/permits/walk-in/{serviceRequest}/acknowledgment', [ServiceApplicationController::class, 'acknowledgment'])
                    ->middleware('permission:permits.walk-in')->name('permits.walk-in.acknowledgment');

                Route::get('/permits/{serviceRequest}/assisted-resubmission', [PermitResubmissionController::class, 'assistedEdit'])
                    ->middleware('permission:permits.resubmission')->name('permits.assisted-resubmission.edit');
                Route::post('/permits/{serviceRequest}/assisted-resubmission', [PermitResubmissionController::class, 'assistedSubmit'])
                    ->middleware('permission:permits.resubmission')->name('permits.assisted-resubmission.submit');
                Route::post('/permits/{serviceRequest}/release', 'recordRelease')
                    ->middleware('permission:permits.release')->name('permits.release');

                Route::post('/permits/{serviceRequest}/resubmission', [PermitResubmissionController::class, 'requestCorrections'])->middleware('permission:permits.resubmission')->name('permits.resubmission');

                Route::post('/permits/{serviceRequest}/print', [ServiceRequestController::class, 'printApplication'])
                    ->middleware('permission:permits.print')->name('permits.print');
                Route::post('/permits/{serviceRequest}/walk-in-print', [ServiceRequestController::class, 'printApplication'])
                    ->middleware('permission:permits.walk-in')->name('permits.walk-in.print');

                // List permit requests.
                Route::get('/permits', 'index')->name('permits.index');
                Route::get('/permits/sections/stats', 'sectionStats')->name('permits.sections.stats');
                Route::get('/permits/sections/table', 'sectionTable')->name('permits.sections.table');
                Route::post('/permits/{serviceRequest}/start-review', 'startReview')->name('permits.start-review');
                Route::patch('/permits/{serviceRequest}/reviewer', 'reassignReviewer')->middleware('role:admin')->name('permits.reassign-reviewer');
                // Show one permit request.
                Route::get('/permits/{serviceRequest}', 'show')->name('permits.show');
                // Approve a permit request.
                Route::post('/permits/{serviceRequest}/approve', 'approve')->middleware('permission:permits.approve')->name('permits.approve');
                // Reissue an approved permit.
                Route::post('/permits/{serviceRequest}/reissue', 'reissue')->middleware('permission:permits.reissue')->name('permits.reissue');
                // Reject a permit request.
                Route::post('/permits/{serviceRequest}/reject', 'reject')->middleware('permission:permits.reject')->name('permits.reject');
                // Retry the failed blockchain record, limited to 10 per minute.
                Route::post('/permits/{serviceRequest}/blockchain-retry', 'retryBlockchain')
                    ->middleware(['role:admin', 'throttle:10,1'])
                    ->name('permits.blockchain-retry');

                // Change the print limit (needs the permits.print-limit permission).
                Route::patch('/permits/{serviceRequest}/print-limit', 'updatePrintLimit')
                    ->middleware('permission:permits.print-limit')
                    ->name('permits.print-limit.update');

                // Serve a document attached to a permit request (document must belong to it).
                Route::get('/permits/{serviceRequest}/documents/{document}', 'document')
                    ->scopeBindings()
                    ->name('permits.documents.show');
            });

        // Citizen ticket inbox (needs the tickets.reply permission).
        Route::middleware('permission:tickets.reply')->group(function () {
            // Old tickets list URL now forwards to the combined Communications page.
            Route::get('/tickets', fn (Request $request) => redirect()->route(
                'admin.contact-messages.index',
                $request->query()
            ))->name('tickets.index');

            Route::controller(TicketInboxController::class)->group(function () {
                Route::get('/tickets/{ticket}', 'show')->name('tickets.show');
                Route::post('/tickets/{ticket}', 'reply')
                    ->middleware('throttle:30,1')
                    ->name('tickets.reply');
            });
        });

        Route::middleware('permission:tickets.reply')
            ->prefix('contact-messages')
            ->name('contact-messages.')
            ->controller(ContactMessageController::class)
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/sections/table', 'sectionTable')->name('sections.table');
                Route::get('/{contactMessage}', 'show')->name('show');
                Route::post('/{contactMessage}/reply', 'reply')
                    ->middleware('throttle:30,1')
                    ->name('reply');
            });

        // Document authentication page (needs the documents.authenticate permission).
        Route::get('/document-authentication', [DocumentAuthenticationController::class, 'index'])
            ->name('document-authentication.index');
        Route::get('/document-authentication/sections/stats', [DocumentAuthenticationController::class, 'sectionStats'])
            ->middleware('permission:documents.authenticate')
            ->name('document-authentication.sections.stats');
        Route::get('/document-authentication/sections/table', [DocumentAuthenticationController::class, 'sectionTable'])
            ->middleware('permission:documents.authenticate')
            ->name('document-authentication.sections.table');
        Route::get('/document-authentication/{document}/record', [DocumentAuthenticationController::class, 'record'])
            ->name('document-authentication.record');
        Route::get('/document-authentication/{document}', [DocumentAuthenticationController::class, 'show'])
            ->middleware('permission:documents.authenticate')
            ->name('document-authentication.show');

        // Blockchain ledger page (needs the blockchain.view permission).
        Route::get('/blockchain-ledger', [BlockchainLedgerController::class, 'index'])
            ->middleware('permission:blockchain.view')
            ->name('blockchain-ledger.index');
        Route::get('/blockchain-ledger/sections/stats', [BlockchainLedgerController::class, 'sectionStats'])
            ->middleware('permission:blockchain.view')
            ->name('blockchain-ledger.sections.stats');
        Route::get('/blockchain-ledger/sections/table', [BlockchainLedgerController::class, 'sectionTable'])
            ->middleware('permission:blockchain.view')
            ->name('blockchain-ledger.sections.table');

        // Smart contracts page (needs the contracts.view permission).
        Route::get('/smart-contracts', [SmartContractController::class, 'index'])
            ->middleware(['permission:contracts.view', 'throttle:30,1,registry-status:'])
            ->name('smart-contracts.index');
        Route::get('/smart-contracts/sections/content', [SmartContractController::class, 'sectionContent'])
            ->middleware(['permission:contracts.view', 'throttle:30,1,registry-status:'])
            ->name('smart-contracts.sections.content');

        // Pause or resume the smart contract (admin only, limited to 5 per minute).
        Route::post('/smart-contracts/pause', [SmartContractController::class, 'togglePause'])
            ->middleware(['role:admin', 'throttle:5,1,registry-controls:'])
            ->name('smart-contracts.pause');

        Route::post('/smart-contracts/recovery/{operation}', [SmartContractController::class, 'recover'])
            ->whereIn('operation', ['retry', 'recover'])
            ->middleware(['role:admin', 'throttle:5,1,registry-controls:'])
            ->name('smart-contracts.recovery');

        // Reports (needs the reports.view permission).
        Route::middleware('permission:reports.view')
            ->controller(ReportController::class)
            ->group(function () {
                // Show the reports page.
                Route::get('/reports', 'index')->name('reports.index');
                Route::get('/reports/sections/pulse', 'section')
                    ->middleware('role:admin')
                    ->name('reports.sections.pulse');
                Route::get('/reports/tabs/{tab}', 'tab')
                    ->whereIn('tab', ['requests', 'citizens', 'verification', 'staff'])
                    ->middleware('role:admin')
                    ->name('reports.tabs');

                // Report exports (admin only).
                Route::middleware('role:admin')->group(function () {
                    // Legacy CSV export URL, forwards to the shared export route.
                    Route::get('/reports/export.csv', fn (Request $request) => redirect()->route(
                        'admin.exports.show',
                        ['module' => 'reports', 'format' => 'csv'] + $request->query()
                    ))->name('reports.export.csv');
                    // Legacy PDF export URL, forwards to the shared export route.
                    Route::get('/reports/export.pdf', fn (Request $request) => redirect()->route(
                        'admin.exports.show',
                        ['module' => 'reports', 'format' => 'pdf'] + $request->query()
                    ))->name('reports.export.pdf');
                });
            });

        // Audit logs page (needs the audit.view permission).
        Route::get('/audit-logs', [AuditLogController::class, 'index'])
            ->middleware('permission:audit.view')
            ->name('audit-logs.index');
        Route::get('/audit-logs/sections/table', [AuditLogController::class, 'sectionTable'])
            ->middleware('permission:audit.view')
            ->name('audit-logs.sections.table');
    });

// ===== Identity verification review (admin and staff with identity.review) =====

Route::middleware(['auth', 'nocache', 'role:admin,staff', 'permission:identity.review'])
    ->prefix('admin/identity-verification')
    ->name('admin.identity-verification.')
    ->controller(IdentityReviewController::class)
    ->group(function () {
        // List identity verification submissions.
        Route::get('/', 'index')->name('index');
        Route::get('/sections/stats', 'sectionStats')->name('sections.stats');
        Route::get('/sections/table', 'sectionTable')->name('sections.table');
        // Show one submission.
        Route::get('/{verification}', 'show')->name('show');
        // Serve the submitted ID document.
        Route::get('/{verification}/document', 'document')->name('document');
        // Serve the back of the submitted ID.
        Route::get('/{verification}/document-back', 'documentBack')->name('document-back');
        Route::get('/{verification}/revisions/{revision}/{item}', 'previousEvidence')
            ->whereNumber('revision')->name('previous-evidence');
        // Serve the submitted selfie.
        Route::get('/{verification}/selfie', 'selfie')->name('selfie');
        Route::post('/{verification}/resubmission', 'requestResubmission')->middleware('permission:identity.resubmission')->name('resubmission');
        // Approve the submission.
        Route::post('/{verification}/approve', 'approve')->middleware('permission:identity.approve')->name('approve');
    });

// ===== Logout =====

// Log the user out (POST only, logged-in users only).
Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');
