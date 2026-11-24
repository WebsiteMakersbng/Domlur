<?php

use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // This is an API-only app — there is no named "login" route to
        // redirect a guest to. Without this, auth:sanctum on a token-less
        // request throws RouteNotFoundException trying to build that
        // redirect (a 500) instead of the clean 401 it should be.
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureIsAdmin::class,
            'vendor.member' => \App\Http\Middleware\EnsureVendorMember::class,
            'permission' => \App\Http\Middleware\EnsurePermission::class,
            'marketplace.enabled' => \App\Http\Middleware\EnsureMarketplaceEnabled::class,
            'marketplace.transitions' => \App\Http\Middleware\ApplyDuePlanTransitions::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Every request through routes/api.php gets the same {ok,data,meta,error}
        // envelope on failure too — a client should never have to branch on
        // "is this JSON or an HTML error page".
        $isApi = fn (Request $request) => $request->is('api/*');

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            return ApiResponse::error('validation_error', 'Please check the fields you submitted.', 422, [
                'error' => ['code' => 'validation_error', 'message' => 'Please check the fields you submitted.', 'fields' => $e->errors()],
            ]);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            return ApiResponse::error('unauthenticated', 'Please sign in to continue.', 401);
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            return ApiResponse::error('forbidden', $e->getMessage() ?: 'You are not allowed to do that.', 403);
        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            return ApiResponse::error('not_found', 'That resource no longer exists.', 404);
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            $status = $e->getStatusCode();
            $code = match ($status) {
                // Laravel converts AuthorizationException -> AccessDeniedHttpException
                // (and AuthenticationException can also surface here in some paths)
                // before our typed renderers above run, so 401/403 are handled here too.
                401 => 'unauthenticated',
                403 => 'forbidden',
                404 => 'not_found',
                405 => 'method_not_allowed',
                429 => 'too_many_requests',
                default => 'http_error',
            };

            // For 404s specifically: Laravel's router converts a failed implicit
            // route-model-binding from ModelNotFoundException into this
            // NotFoundHttpException *before* our dedicated ModelNotFoundException
            // renderer above ever sees it, carrying over Eloquent's internal
            // message ("No query results for model [App\Models\Listing] 3401").
            // Never let that leak to an API client — always use a friendly message.
            $message = $status === 404
                ? 'That resource no longer exists.'
                : ($e->getMessage() ?: match ($status) {
                    401 => 'Please sign in to continue.',
                    403 => 'You are not allowed to do that.',
                    default => 'Request failed.',
                });

            return ApiResponse::error($code, $message, $status);
        });

        // Catch-all — never let an unhandled exception leak an HTML Whoops
        // page or a stack trace to an API client.
        $exceptions->render(function (\Throwable $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }

            $debug = config('app.debug');

            return ApiResponse::error(
                'server_error',
                $debug ? $e->getMessage() : 'Something went wrong on our end.',
                500,
                $debug ? ['debug' => ['exception' => get_class($e), 'file' => $e->getFile(), 'line' => $e->getLine()]] : null
            );
        });
    })->create();
