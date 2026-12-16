<?php

use App\Http\Controllers\Citizen\DashboardController as CitizenDashboardController;
use App\Http\Controllers\Citizen\HelpArticleController;
use App\Http\Controllers\Citizen\IdentityVerificationController;
use App\Http\Controllers\Citizen\NotificationController;
use App\Http\Controllers\Citizen\PrivacyRequestController;
use App\Http\Controllers\Citizen\ProfileController;
use App\Http\Controllers\Citizen\ServiceApplicationController;
use App\Http\Controllers\Citizen\ServiceRequestController;
use App\Http\Controllers\Citizen\TicketController;
use App\Http\Controllers\Shared\PermitResubmissionController;
use Illuminate\Support\Facades\Route;

// ===== Citizen routes (logged-in citizens only) =====

Route::middleware(['auth', 'nocache', 'role:citizen'])
    ->prefix('citizen')
    ->name('citizen.')
    ->group(function () {

        Route::get('/payments', [\App\Http\Controllers\Citizen\PaymentController::class, 'index'])->name('payments.index');
        Route::get('/payments/sections/table', [\App\Http\Controllers\Citizen\PaymentController::class, 'table'])->name('payments.sections.table');
        Route::get('/payments/{payment}/receipt',[\App\Http\Controllers\Shared\PaymentReceiptController::class,'show'])->name('payments.receipt');
        Route::get('/applications/{serviceRequest}/payment-panel',[\App\Http\Controllers\Citizen\PaymentController::class,'panel'])->name('payments.panel');
        Route::get('/payments/qr/{option?}', [\App\Http\Controllers\Citizen\PaymentController::class, 'qr'])->name('payments.qr');
        Route::post('/applications/{serviceRequest}/payments', [\App\Http\Controllers\Citizen\PaymentController::class, 'store'])
            ->middleware('throttle:10,1')->name('payments.store');

        // Citizen home dashboard.
        Route::get('/dashboard', [CitizenDashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/sections/recent', [CitizenDashboardController::class, 'recentRequests'])->name('dashboard.sections.recent');

        Route::get('/services', [ServiceApplicationController::class, 'index'])->name('services');

        Route::get('/applications/{serviceRequest}/resubmit', [PermitResubmissionController::class, 'edit'])->name('resubmissions.edit');
        Route::post('/applications/{serviceRequest}/resubmit', [PermitResubmissionController::class, 'submit'])->name('resubmissions.submit');

        // Documents and applications pages.
        // Each method must authorize ownership of the bound serviceRequest.
        Route::controller(ServiceRequestController::class)->group(function () {
            // List the citizen's issued documents.
            Route::get('/documents', 'documents')->name('documents');
            Route::get('/documents/sections/table', 'documentsSection')->name('documents.sections.table');
            Route::get('/documents/{serviceRequest}/preview', 'previewDocument')->name('documents.preview');

            // List the citizen's applications.
            Route::get('/applications', 'applications')->name('applications');
            Route::get('/applications/sections/table', 'applicationsSection')->name('applications.sections.table');
            // Show one application.
            Route::get('/applications/{serviceRequest}', 'showApplication')->name('applications.show');
            // Printable view of one application.
            Route::get('/applications/{serviceRequest}/print', fn () => redirect()->route('citizen.documents'));
            Route::post('/applications/{serviceRequest}/print', 'printApplication')->name('applications.print');
            // Cancel one application.
            Route::post('/applications/{serviceRequest}/cancel', 'cancelApplication')->name('applications.cancel');
        });

        Route::controller(TicketController::class)->prefix('help-center')->name('help.')->group(function () {
            Route::get('/', [HelpArticleController::class, 'index'])->name('index');
            Route::post('/', 'store')->middleware('throttle:5,1,help-request:')->name('store');
            Route::get('/tickets/create', 'create')->name('create');
            Route::get('/tickets', 'tickets')->name('tickets');
            Route::get('/{ticket}', 'showHelp')->name('show');
            Route::post('/{ticket}', 'replyHelp')->middleware('throttle:20,1')->name('reply');
        });
        Route::get('/help/categories/{category}', [HelpArticleController::class, 'category'])
            ->name('help.category');
        Route::get('/help/articles/{article}', [HelpArticleController::class, 'show'])
            ->name('help.article');

        // Show the support ticket of an application.
        Route::get('/applications/{serviceRequest}/ticket', [TicketController::class, 'show'])
            ->name('tickets.show');

        // Post a reply on the ticket, limited to 20 per minute.
        Route::post('/applications/{serviceRequest}/ticket', [TicketController::class, 'reply'])
            ->middleware('throttle:20,1')
            ->name('tickets.reply');

        // Show the citizen profile.
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
        // Serve the profile photo file.
        Route::get('/profile/photo', [ProfileController::class, 'showPhoto'])->name('profile.photo.show');

        // Update the two-factor setting.
        Route::put('/profile/two-factor', [ProfileController::class, 'updateTwoFactor'])
            ->name('profile.two-factor');
        // Change the signed-in citizen's password without requiring identity verification.
        Route::put('/profile/password', [ProfileController::class, 'changePassword'])
            ->name('profile.password');
        Route::put('/profile/contact', [ProfileController::class, 'updateContact'])->name('profile.contact');

        // Ask to see, correct, or delete personal data, limited to 5 per minute.
        Route::post('/privacy-request', [PrivacyRequestController::class, 'store'])
            ->middleware('throttle:5,1')
            ->name('privacy-request');

        // Identity verification steps.
        Route::controller(IdentityVerificationController::class)->group(function () {
            Route::post('/identity-verification/{verification}/resubmit', 'resubmit')
                ->middleware('throttle:6,1')->name('identity-verification.resubmit');
            // Show the identity verification page.
            Route::get('/identity-verification', 'show')->name('identity-verification');
            // Keep the personal details step in the session.
            Route::post('/identity-verification/details', 'storeDetails')->name('identity-verification.details');

            // Keep ID and selfie uploads in private staging until final submission.
            Route::post('/identity-verification/id', 'storeId')
                ->middleware('throttle:10,1')
                ->name('identity-verification.id');

            Route::post('/identity-verification/selfie', 'storeSelfie')
                ->middleware('throttle:10,1')
                ->name('identity-verification.selfie');

            // Persist the session draft after consent.
            Route::post('/identity-verification/document', 'storeDocument')
                ->middleware('throttle:10,1')
                ->name('identity-verification.document');

            // Serve a staged file through a short-lived URL for this session.
            Route::get('/identity-verification/staged/{type}', 'stagedFile')
                ->name('identity-verification.staged-file');

            // Serve an uploaded verification file (must belong to the logged-in citizen).
            Route::get('/identity-verification/document/{verification}', 'document')
                ->name('identity-verification.file');
        });

        // Show the notifications list.
        Route::get('/notifications', [NotificationController::class, 'index'])
            ->name('notifications');

        // Mark all notifications as read.
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])
            ->name('notifications.read-all');

        // Mark one notification as read.
        Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])
            ->name('notifications.read');

        // Routes that need a verified identity.
        Route::middleware('identity.verified')->group(function () {
            Route::post('/documents/{document}/reissue', [ServiceApplicationController::class, 'storeReissue'])
                ->middleware('throttle:service-submissions')->name('documents.reissue');

            // Update the profile details.
            Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
            // Upload a new profile photo.
            Route::post('/profile/photo', [ProfileController::class, 'photo'])->name('profile.photo');

            // Slugs that would collide with the fixed citizen routes above.
            $reservedSlugs = [
                'help-center',
                'dashboard',
                'services',
                'documents',
                'applications',
                'profile',
                'identity-verification',
                'notifications',
            ];

            // Service application wizard (one route pair per service in the config).
            foreach (array_keys(config('barangay_services.services')) as $slug) {
                throw_if(
                    in_array($slug, $reservedSlugs, true),
                    LogicException::class,
                    "Service slug [{$slug}] conflicts with a reserved citizen route."
                );

                // Show the application form for this service.
                Route::get("/{$slug}", [ServiceApplicationController::class, 'create'])
                    ->defaults('slug', $slug)
                    ->name($slug);

                // Submit the application, rate limited by the service-submissions limiter.
                Route::post("/{$slug}", [ServiceApplicationController::class, 'store'])
                    ->defaults('slug', $slug)
                    ->middleware('throttle:service-submissions')
                    ->name("{$slug}.store");
            }
        });
    });
