<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // SEC-008: trust the client IP forwarded by the Next.js server only when its signature verifies. Global and
        // first, so rate limits, logs and audits all see the same IP.
        $middleware->prepend(\App\Http\Middleware\TrustSignedClientIp::class);

        // SEC-007: reject requests for any other Host. Read from config at request time; each name is matched exactly.
        $middleware->trustHosts(at: fn (): array => array_map(
            fn (string $host): string => '^'.preg_quote($host).'$',
            (array) config('app.trusted_hosts', [])
        ));

        // SEC-016: nosniff, X-Frame-Options, Referrer-Policy everywhere; no-store for authenticated and signed responses.
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'staff' => \App\Http\Middleware\EnsureStaffPermission::class,
            'active' => \App\Http\Middleware\EnsureUserIsActive::class,
            'menu' => \App\Http\Middleware\EnsureMenuEnabled::class, // upgrade 3.9
        ]);

        $middleware->redirectGuestsTo(function ($request) {
            if ($request->is('api/*')) {
                return null;
            }

            return '/';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Unauthenticated.',
                ], 401);
            }

            return redirect('/');
        });

        // SEC-022: a missing record looks exactly like another tenant's record (controllers answer those with
        // "JNF not found." / "INF not found."), and no 404 names a model class or echoes the id.
        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            $missing = $exception->getPrevious();
            if (! $request->is('api/*') || ! $missing instanceof ModelNotFoundException) {
                return null;
            }

            $message = match ($missing->getModel()) {
                \App\Models\Jnf::class => 'JNF not found.',
                \App\Models\Inf::class => 'INF not found.',
                default => 'Not found.',
            };

            return response()->json(['message' => $message], 404);
        });

        // Upgrade 1.3: every other API error answers {"message"} with a clear sentence (config/cdc.php error_messages)
        // when the code gave none, or gave only the bare HTTP status text. 5xx never shows the internal message; with
        // APP_DEBUG on, a crash still shows Laravel's own trace for the developer.
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*') || $exception instanceof ValidationException || $exception instanceof AuthenticationException) {
                return null;
            }
            $http = $exception instanceof HttpExceptionInterface;
            $status = $http ? $exception->getStatusCode() : 500;
            if (! $http && config('app.debug')) {
                return null;
            }
            $message = $http ? trim($exception->getMessage()) : '';
            // Laravel's own defaults are replaced too; a message a controller wrote (abort(403, '...')) is kept.
            $frameworkDefaults = ['Too Many Attempts.', 'This action is unauthorized.', 'CSRF token mismatch.', 'Server Error', 'Not Found'];
            if ($status >= 500 || $message === '' || $message === (Response::$statusTexts[$status] ?? null) || in_array($message, $frameworkDefaults, true)
                || preg_match('/^The route .* could not be found\.$/', $message)) {
                $message = config("cdc.error_messages.{$status}") ?? config('cdc.error_messages.'.($status >= 500 ? 500 : 400));
            }

            return response()->json(['message' => $message], $status, $http ? $exception->getHeaders() : []);
        });
    })->create();
