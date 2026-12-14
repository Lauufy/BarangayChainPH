<?php

use App\Services\BlockchainHealthService;
use App\Enums\PaymentStatus;
use App\Jobs\ReconcileXenditPayment;
use App\Models\Payment;
use App\Services\XenditClient;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn () => app(BlockchainHealthService::class)->heartbeat('scheduler'))
    ->name('blockchain-scheduler-heartbeat')
    ->everyMinute();

Schedule::call(fn () => app(BlockchainHealthService::class)->checkProcessing())
    ->name('blockchain-processing-alerts')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('privacy:enforce-retention --force')
    ->dailyAt('02:00')
    ->when(fn () => config('privacy.retention.enabled'));

Schedule::command('identity:prune-staged-files')
    ->dailyAt('02:15')
    ->withoutOverlapping();

Schedule::call(function () {
    Payment::where(fn ($query) => $query->where(fn ($attempt) => $attempt
        ->where('status', PaymentStatus::Pending)->whereNotNull('xendit_session_id'))
        ->orWhere('refund_status', 'pending'))
        ->where('updated_at', '<', now()->subMinutes(2)->format('Y-m-d H:i:sP'))
        ->select('id')->eachById(fn (Payment $payment) => ReconcileXenditPayment::dispatch($payment->id));
})->name('payments-reconcile')->everyFiveMinutes()->withoutOverlapping(5)
    ->when(fn () => app(XenditClient::class)->configured());

Schedule::command('accounts:purge-deactivated --force')
    ->dailyAt('02:30')
    ->timezone('Asia/Manila')
    ->withoutOverlapping()
    ->when(fn () => config('privacy.retention.deactivated_accounts_enabled'));
