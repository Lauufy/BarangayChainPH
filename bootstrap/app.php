<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureIdentityVerified;
use App\Http\Middleware\PermissionMiddleware;
use App\Http\Middleware\PreventBackHistory;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: static function (): void {
            \Illuminate\Support\Facades\Route::post('/webhooks/xendit', \App\Http\Controllers\XenditWebhookController::class)
                ->name('webhooks.xendit');
        },
    )
    ->withMiddleware(function ($middleware): void {
        $proxies = env('TRUSTED_PROXIES', '');

        $middleware->trustProxies(
            at: $proxies === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $proxies)))),
        );

        $middleware->redirectUsersTo(fn (Request $request) => match ($request->user()?->role) {
            'admin', 'staff' => route('admin.dashboard'),
            'citizen' => route('citizen.dashboard'),
            default => route('home'),
        });

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'identity.verified' => EnsureIdentityVerified::class,
            'nocache' => PreventBackHistory::class,
        ]);

        // Security headers on every response.
        $middleware->append(SecurityHeaders::class);

        // Log out signed-in users whose account is inactive or suspended.
        $middleware->appendToGroup('web', EnsureAccountActive::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'webhooks/xendit') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $error, Request $request) {
            if ($error instanceof ValidationException || $error instanceof HttpResponseException) {
                return null;
            }

            $status = match (true) {
                $error instanceof AuthenticationException => 401,
                $error instanceof HttpExceptionInterface => $error->getStatusCode(),
                default => 500,
            };

            $warning = match ($status) {
                401 => ['title' => 'Login required', 'message' => 'Please log in to continue.'],
                403 => ['title' => 'Access denied', 'message' => "You don't have permission to access this page or action."],
                404 => ['title' => 'Page not found', 'message' => "The page or record you're looking for doesn't exist or was removed."],
                419 => ['title' => 'Session expired', 'message' => 'Your session expired. Please try again.'],
                429 => ['title' => 'Too many attempts', 'message' => 'Too many attempts. Please wait a moment.'],
                500 => ['title' => 'Something went wrong', 'message' => 'Something went wrong on our side. Please try again.'],
                default => null,
            };
            if (! $warning) {
                return null;
            }

            $headers = $error instanceof HttpExceptionInterface
                ? array_intersect_key($error->getHeaders(), array_flip(['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining']))
                : [];

            $label = match ($status) {
                401 => 'Unauthorized',
                403 => 'Forbidden (InsufficientScope)',
                404 => 'Not Found',
                419 => 'Page Expired',
                429 => 'Too Many Requests',
                500 => 'Internal Server Error',
            };
            $errorCode = "Error {$status}: {$label}";

            if ($request->expectsJson() || $request->ajax() || $request->is('api/*', 'webhooks/xendit')) {
                return response()->json($warning, $status, $headers + ['X-Error-Modal' => '1', 'X-Error-Code' => $errorCode]);
            }

            $warning['code'] = $errorCode;

            // Keep the public verifier's rate-limit response and stop failed redirect chains.
            $terminal = static fn () => response()->view('components.feedbacks.error-modal', [
                'standalone' => true, 'warning' => $warning,
            ], $status, $headers);

            if (! $request->hasSession() || ! $request->session()->isStarted()
                || ($status === 429 && $request->routeIs('permits.verify*'))) {
                return $terminal();
            }

            $session = $request->session();
            $origin = $request->getSchemeAndHttpHost();
            $previous = $request->headers->get('referer') ?? $session->previousUrl();
            $current = $request->url();
            $failedTarget = $session->get('warning_target') === $current;

            // A failed database connection may also prevent resolving the session user.
            try {
                $user = $request->user();
            } catch (Throwable $lookupError) {
                report($lookupError);

                return $terminal();
            }

            if ($status === 401 && ! $user) {
                $target = route('login');
                $session->forget('url.intended');
                if ($request->isMethod('GET') && ! $request->routeIs('login')) {
                    $session->put('url.intended', $request->fullUrl());
                }
            } else {
                $fallback = match ($user?->role) {
                    'admin', 'staff' => route('admin.dashboard'),
                    'citizen' => route('citizen.dashboard'),
                    default => route('home'),
                };
                $safe = $previous && ($previous === $origin || str_starts_with($previous, $origin.'/'))
                    && ! preg_match('/[\\\\\x00-\x20]/', $previous)
                    && rtrim(strtok($previous, '?#'), '/') !== $current
                    && ! ($user && strtok($previous, '?#') === route('login'));
                $target = $safe && ! $failedTarget ? $previous : $fallback;
            }

            $path = rtrim(strtok($target, '?#'), '/');
            if ($path === $current) {
                return $terminal();
            }

            return redirect()->to($target, 302, $headers)
                ->with('warning_target', $path)
                ->with('error_warning', $warning);
        });
    })
    ->create();
