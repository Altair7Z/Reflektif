<?php

namespace App\Http\Middleware;

use App\Services\AccountStatusService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function __construct(
        private readonly AccountStatusService $accountStatusService,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        // Muat ulang status akun langsung dari database agar perubahan moderasi pada sesi aktif langsung berlaku
        if ($user->exists) {
            $user->refresh();
        }

        if (! $this->accountStatusService->evaluateAndSyncStatus($user)) {
            $this->accountStatusService->invalidateSession($request);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => AccountStatusService::SESSION_BLOCKED_MESSAGE,
                ], 403);
            }

            return redirect()
                ->route('login')
                ->withErrors(['email' => AccountStatusService::SESSION_BLOCKED_MESSAGE]);
        }

        // Pastikan relasi roles dimuat sebelum memeriksa hak akses peran
        $user->loadMissing('roles');

        foreach ($roles as $role) {
            if ($user->hasRole($role)) {
                return $next($request);
            }
        }

        abort(403, 'Anda tidak memiliki hak akses untuk halaman ini.');
    }
}
