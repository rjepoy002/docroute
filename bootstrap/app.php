<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureProfileIsComplete;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )

    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trimStrings(except: ['unlink_confirmation']);
        $middleware->web(append: [
            EnsureAccountIsActive::class,
            AuthenticateSession::class,
        ]);
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'active' => EnsureAccountIsActive::class,
            'profile.complete' => EnsureProfileIsComplete::class,
        ]);
    })

    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['verification_code']);
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if ($request->expectsJson() || $request->query('routing_modal') !== '1') {
                return null;
            }
            $action = match ($request->route()?->getName()) {
                'documents.receive' => 'receive',
                'documents.decline' => 'decline',
                'documents.forward' => 'forward',
                'documents.close' => 'close',
                'documents.historical.action' => $request->route('action'),
                default => null,
            };
            if (! in_array($action, ['receive', 'decline', 'forward', 'close'], true)) {
                return null;
            }

            $parameters = ['document' => $request->route('document')];
            $origin = $request->query('return_to');
            if (is_string($origin) && strlen($origin) <= 2048) {
                // The tracking controller validates the list context before rendering any return link.
                $parameters['return_to'] = $origin;
            }

            return redirect()->route('documents.show', $parameters)
                ->withErrors($exception->errors(), 'routing_action')
                ->withInput(array_filter($request->only(['reason', 'remarks', 'department_id', 'recipient_id', 'title']), 'is_scalar'))
                ->with('routing_modal', $action);
        });
    })->create();
