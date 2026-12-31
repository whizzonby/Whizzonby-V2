<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // The framework /up route is replaced by /api/v1/health.
    )
    ->withCommands([
        __DIR__.'/../app/Modules/Identity/Console',
        __DIR__.'/../app/Modules/Enquiries/Console',
        __DIR__.'/../app/Modules/Portfolio/Console',
        __DIR__.'/../app/Modules/Procurement/Console',
        __DIR__.'/../app/Modules/BusinessDevelopment/Console',
        __DIR__.'/../app/Modules/Commercial/Console',
        __DIR__.'/../app/Modules/Insights/Console',
        __DIR__.'/../app/Modules/Analytics/Console',
        __DIR__.'/../app/Modules/Marketing/Console',
        __DIR__.'/../app/Modules/Settings/Console',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);
        $middleware->append(SecurityHeaders::class);
        // Trust the reverse proxy (Nginx / load balancer) for scheme and client IP.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '127.0.0.1'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // One consistent error envelope for the API. Stack traces and exception messages
        // are never sent to clients; they are logged with the request ID instead.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return match (true) {
                $e instanceof ValidationException => ApiResponse::error('validation_failed', 'The given data was invalid.', 422, $e->errors()),
                $e instanceof AuthenticationException => ApiResponse::error('unauthenticated', 'Authentication is required.', 401),
                $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => ApiResponse::error('forbidden', 'You do not have permission to perform this action.', 403),
                $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => ApiResponse::error('not_found', 'The requested resource was not found.', 404),
                $e instanceof MethodNotAllowedHttpException => ApiResponse::error('method_not_allowed', 'This method is not supported for this resource.', 405),
                $e instanceof ThrottleRequestsException => ApiResponse::error('rate_limited', 'Too many requests. Please try again later.', 429)
                    ->withHeaders($e->getHeaders()),
                $e instanceof HttpExceptionInterface && $e->getStatusCode() < 500 => ApiResponse::error('http_error', 'The request could not be completed.', $e->getStatusCode()),
                default => ApiResponse::error('server_error', 'An unexpected error occurred.', 500),
            };
        });
    })->create();
