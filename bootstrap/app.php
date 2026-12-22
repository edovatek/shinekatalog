<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->alias([
            'superadmin' => \App\Http\Middleware\EnsureSuperadmin::class,
            'account.active' => \App\Http\Middleware\EnsureActiveAccount::class,
            'store.permission' => \App\Http\Middleware\EnsureStorePermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never show "No query results for model [App\Models\...]" to store owners or customers.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, \Illuminate\Http\Request $request) {
            $missing = $e->getPrevious();
            if (! $missing instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || ! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }
            $message = match (class_basename($missing->getModel())) {
                'Store' => 'This store is not published yet or could not be found.',
                'Product' => 'This product is no longer available.',
                default => 'The requested item could not be found.',
            };

            return response()->json(['message' => $message], 404);
        });
    })->create();
