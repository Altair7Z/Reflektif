<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Services\AccountStatusService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);

        $middleware->redirectUsersTo(function (Request $request): string {
            $user = $request->user();

            if ($user !== null) {
                if ($user->exists) {
                    $user->refresh();
                }

                $statusService = app(AccountStatusService::class);
                if (! $statusService->evaluateAndSyncStatus($user)) {
                    $statusService->invalidateSession($request);

                    return route('login');
                }
            }

            $user?->loadMissing('roles');

            if ($user?->hasRole('admin')) {
                return route('admin.dashboard');
            }

            if ($user?->hasRole('moderator') && Route::has('moderation.reports.index')) {
                return route('moderation.reports.index');
            }

            if ($user?->hasRole('member')) {
                return route('dashboard');
            }

            return route('home');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
