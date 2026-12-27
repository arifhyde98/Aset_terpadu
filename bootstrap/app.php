<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/elabel.php'));
            
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/sipat.php'));
            
            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/erandis.php'));

            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/bangunan.php'));

            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/pemanfaatan.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [
            \App\Http\Middleware\RestrictAdminArsip::class,
        ]);
        $middleware->prependToPriorityList(
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\EnsureArchiveSchemaReady::class
        );
        $middleware->prependToPriorityList(
            \App\Http\Middleware\EnsureArchiveSchemaReady::class,
            \App\Http\Middleware\EnsureArchiveFeatureEnabled::class
        );
        $middleware->prependToPriorityList(
            \App\Http\Middleware\EnsureArchiveFeatureEnabled::class,
            \App\Http\Middleware\CheckRole::class
        );
        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            'archive.feature' => \App\Http\Middleware\EnsureArchiveFeatureEnabled::class,
            'archive.schema' => \App\Http\Middleware\EnsureArchiveSchemaReady::class,
            'archive.unit' => \App\Http\Middleware\ResolveArchiveUnit::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
