<?php

use Illuminate\Support\Facades\Route;

require __DIR__.'/web/public.php';
require __DIR__.'/web/auth.php';
require __DIR__.'/web/citizen.php';
require __DIR__.'/web/admin.php';

Route::fallback(static fn () => abort(404));
