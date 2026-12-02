<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountStatusService;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class AuthController extends Controller
{
    public function __construct(
        private readonly AccountStatusService $accountStatusService,
    ) {}

    public function showLogin(): View
    {
        return view('login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $credentials = [
            'email' => $validated['email'],
            'password' => $validated['password'],
        ];
        $remember = (bool) ($validated['remember'] ?? false);

        if (! Auth::attempt($credentials, $remember)) {
            return back()
                ->withErrors(['email' => AccountStatusService::LOGIN_FAILED_MESSAGE])
                ->onlyInput('email');
        }

        /** @var User $user */
        $user = Auth::user();

        if (! $this->accountStatusService->evaluateAndSyncStatus($user)) {
            $this->accountStatusService->invalidateSession($request);

            return back()
                ->withErrors(['email' => AccountStatusService::LOGIN_FAILED_MESSAGE])
                ->onlyInput('email');
        }

        // Regenerasi session ID setelah login berhasil untuk mencegah session fixation
        $request->session()->regenerate();

        $user->loadMissing('roles');

        $defaultUrl = $this->defaultRedirectUrlForUser($user);
        $intendedUrl = $request->session()->get('url.intended');

        if (! $this->canAccessIntendedUrl($request, $user, $intendedUrl)) {
            $request->session()->forget('url.intended');
        }

        return redirect()->intended($defaultUrl)->with('success', 'Berhasil masuk.');
    }

    public function showRegister(): View
    {
        return view('register');
    }

    public function register(RegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated): void {
            // Gunakan role master member yang sudah diseed dari RoleSeeder, bukan membuat role saat registrasi
            $memberRole = Role::query()->where('name', 'member')->first();

            if ($memberRole === null) {
                throw new RuntimeException('Role member belum tersedia. Pastikan RoleSeeder sudah dijalankan.');
            }

            // Status akun, preferensi recall, dan role member ditetapkan mutlak oleh server
            $user = new User([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'journal_recall_notifications_enabled' => true,
            ]);
            $user->forceFill([
                'account_status' => 'active',
            ])->save();

            $user->roles()->attach($memberRole->id);
        });

        return redirect()->route('login')->with('success', 'Berhasil membuat akun! Silakan masuk.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->accountStatusService->invalidateSession($request);

        return redirect()->route('home')->with('success', 'Berhasil keluar dari akun.');
    }

    private function defaultRedirectUrlForUser(User $user): string
    {
        if ($user->hasRole('admin')) {
            return route('admin.dashboard');
        }

        if ($user->hasRole('moderator')) {
            return Route::has('moderation.reports.index')
                ? route('moderation.reports.index')
                : route('home');
        }

        if ($user->hasRole('member')) {
            return route('dashboard');
        }

        return route('home');
    }

    private function canAccessIntendedUrl(Request $request, User $user, mixed $intendedUrl): bool
    {
        if (! is_string($intendedUrl) || trim($intendedUrl) === '') {
            return false;
        }

        $trimmedUrl = trim($intendedUrl);
        if (str_starts_with($trimmedUrl, '//')) {
            return false;
        }

        $parsed = parse_url($trimmedUrl);
        if ($parsed === false) {
            return false;
        }

        if (isset($parsed['scheme']) && ! in_array(strtolower($parsed['scheme']), ['http', 'https'], true)) {
            return false;
        }

        if (isset($parsed['host']) && strcasecmp($parsed['host'], $request->getHost()) !== 0) {
            return false;
        }

        try {
            $subRequest = Request::create(
                $trimmedUrl,
                'GET',
                [],
                [],
                [],
                ['HTTP_HOST' => $request->getHttpHost(), 'HTTPS' => $request->isSecure() ? 'on' : 'off']
            );
            $matchedRoute = app('router')->getRoutes()->match($subRequest);
        } catch (Throwable) {
            return false;
        }

        $middlewares = app('router')->gatherRouteMiddleware($matchedRoute);

        foreach ($middlewares as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            if (
                $middleware === 'guest'
                || $middleware === RedirectIfAuthenticated::class
                || str_starts_with($middleware, RedirectIfAuthenticated::class.':')
            ) {
                return false;
            }

            $requiredRoles = $this->extractRequiredRolesFromMiddleware($middleware);
            if ($requiredRoles !== null) {
                $hasAnyRequiredRole = collect($requiredRoles)->contains(
                    fn (string $role): bool => $user->hasRole($role)
                );

                if (! $hasAnyRequiredRole) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return array<int, string>|null
     */
    private function extractRequiredRolesFromMiddleware(string $middleware): ?array
    {
        foreach ([EnsureUserHasRole::class.':', 'role:'] as $prefix) {
            if (str_starts_with($middleware, $prefix)) {
                $roles = array_filter(
                    array_map('trim', explode(',', substr($middleware, strlen($prefix)))),
                    fn (string $role): bool => $role !== ''
                );

                return array_values($roles);
            }
        }

        return null;
    }
}
