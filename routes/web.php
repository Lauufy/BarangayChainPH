<?php

use Illuminate\Support\Facades\Route;

require __DIR__.'/web/public.php';
require __DIR__.'/web/auth.php';
require __DIR__.'/web/citizen.php';
require __DIR__.'/web/admin.php';

Route::get('/payments/{payment}/receipt', \App\Http\Controllers\PaymentReceiptController::class)
    ->middleware(['auth', 'nocache', 'role:citizen,admin,staff', 'throttle:20,1'])->name('payments.receipt');

Route::fallback(static fn () => abort(404));
