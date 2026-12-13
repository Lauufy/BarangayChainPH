<?php

namespace App\Providers;

use App\Models\BlockchainRecord;
use App\Models\IdentityVerification;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BlockchainHealthService;
use App\Support\CacheVersion;
use App\Support\SyncVersion;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

/** Registers application-wide framework integrations and audit hooks. */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('service-submissions', function (Request $request) {
            $key = $request->user()
                ? 'user:'.$request->user()->getAuthIdentifier()
                : 'ip:'.$request->ip();
            $response = fn (Request $request, array $headers) => response()->view(
                'citizen.service-requests.throttled',
                [],
                429,
                $headers
            );

            return [
                Limit::perMinute(5)->by($key)->response($response),
                Limit::perHour(30)->by($key)->response($response),
            ];
        });

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof Model) {
                app(AuditLogger::class)->log('login', $event->user, actor: $event->user);
            }
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user instanceof Model) {
                app(AuditLogger::class)->log('logout', $event->user, actor: $event->user);
            }
        });

        // Looping also runs when the queue is empty. Throttle writes per worker.
        Queue::looping(function (Looping $event): void {
            static $next = 0;
            $queue = config("queue.connections.{$event->connectionName}.queue", 'default');
            if ($event->connectionName !== config('queue.default') || ! in_array($queue, explode(',', $event->queue), true)
                || now()->timestamp < $next) {
                return;
            }
            app(BlockchainHealthService::class)->heartbeat('worker');
            $next = now()->timestamp + 30;
        });

        Queue::before(fn (JobProcessing $event) => AuditLogger::beginBackgroundExecution());
        Queue::after(fn (JobProcessed $event) => AuditLogger::endBackgroundExecution());
        Queue::exceptionOccurred(fn (JobExceptionOccurred $event) => AuditLogger::endBackgroundExecution());

        Event::listen(ScheduledTaskStarting::class, fn () => AuditLogger::beginBackgroundExecution());
        Event::listen(ScheduledTaskFinished::class, fn () => AuditLogger::endBackgroundExecution());
        Event::listen(ScheduledTaskFailed::class, fn () => AuditLogger::endBackgroundExecution());

        // Live page refresh: a new, read, or deleted notification changes the version
        // so the admin and citizen layouts pick it up on their next poll.
        $bumpSync = function (DatabaseNotification $notification): void {
            $owner = $notification->notifiable_id;
            $notification->getConnection()->afterCommit(function () use ($owner): void {
                SyncVersion::bumpUser($owner);
                SyncVersion::bumpAdmin();
            });
        };

        DatabaseNotification::created($bumpSync);
        DatabaseNotification::updated(function (DatabaseNotification $notification) use ($bumpSync): void {
            if (array_diff_key($notification->getChanges(), [$notification->getUpdatedAtColumn() => true]) !== []) {
                $bumpSync($notification);
            }
        });
        DatabaseNotification::deleted($bumpSync);

        $bumpDashboard = function (): void {
            CacheVersion::bump('admin.dashboard');
        };

        foreach ([User::class, ServiceRequest::class, IdentityVerification::class, IssuedDocument::class] as $model) {
            $model::saved($bumpDashboard);
            $model::deleted($bumpDashboard);
        }

        $bumpPermits = function (): void {
            CacheVersion::bump('admin.permits');
        };

        ServiceRequest::saved($bumpPermits);
        ServiceRequest::deleted($bumpPermits);

        $bumpIdentityVerifications = function (): void {
            CacheVersion::bump('admin.identity-verifications');
        };

        IdentityVerification::saved($bumpIdentityVerifications);
        IdentityVerification::deleted($bumpIdentityVerifications);

        $bumpAdminLists = function (): void {
            CacheVersion::bump('admin.document-authentication');
            CacheVersion::bump('admin.blockchain-ledger');
        };

        IssuedDocument::saved($bumpAdminLists);
        IssuedDocument::deleted($bumpAdminLists);
        BlockchainRecord::saved($bumpAdminLists);
        BlockchainRecord::deleted($bumpAdminLists);

        $bumpUsers = function (): void {
            CacheVersion::bump('admin.users');
        };

        User::saved($bumpUsers);
        User::deleted($bumpUsers);

        if (app()->environment('production')) {
            URL::forceScheme('https');
        }

        Mail::extend('brevo', function () {
            return (new BrevoTransportFactory)->create(
                new Dsn('brevo+api', 'default', config('services.brevo.key'))
            );
        });
    }
}
