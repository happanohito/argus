<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectUsersTo(
            fn (Request $request): string => route($request->user()->can('administer') ? 'accounts.index' : 'servers.index'),
        );

        $proxies = getenv('ARGUS_TRUSTED_PROXIES');
        if (is_string($proxies) && $proxies !== '') {
            $middleware->trustProxies(at: array_map('trim', explode(',', $proxies)));
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            if ($exception instanceof ValidationException && $response instanceof RedirectResponse) {
                $formUrl = match (true) {
                    $request->routeIs('accounts.store') => route('accounts.create'),
                    $request->routeIs('accounts.update') => route('accounts.edit', $request->route('account')),
                    default => null,
                };

                if ($formUrl !== null) {
                    $response->setTargetUrl($formUrl);
                    $response->setStatusCode(Response::HTTP_SEE_OTHER);
                }
            }

            return $response;
        });
    })->create();
