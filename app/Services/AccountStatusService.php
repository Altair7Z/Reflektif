<?php

namespace App\Services;

use App\Http\Middleware\EnsureUserHasRole;
use App\Models\User;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

class AccountStatusService
{
    public const string LOGIN_FAILED_MESSAGE = 'Email atau password tidak dapat digunakan untuk masuk.';

    public const string SESSION_BLOCKED_MESSAGE = 'Sesi tidak dapat dilanjutkan atau akun tidak aktif. Silakan masuk kembali.';

    /**
     * Memeriksa apakah akun boleh mengakses fitur member (active/restricted dan memiliki role member).
     */
    public static function allowsMemberAccess(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->account_status !== null && ! in_array($user->account_status, ['active', 'restricted'], true)) {
            return false;
        }

        return $user->hasRole('member');
    }

    /**
     * Memeriksa apakah pengguna merupakan admin aktif.
     */
    public static function isActiveAdmin(?User $user): bool
    {
        return $user !== null
            && $user->account_status === 'active'
            && $user->hasRole('admin');
    }

    /**
     * Menentukan URL beranda bawaan berdasarkan prioritas peran pengguna.
     */
    public function defaultRedirectUrlForUser(?User $user): string
    {
        if ($user === null) {
            return route('home');
        }

        $user->loadMissing('roles');

        if ($user->hasRole('admin')) {
            return route('admin.dashboard');
        }

        if ($user->hasRole('moderator') && Route::has('moderation.reports.index')) {
            return route('moderation.reports.index');
        }

        if ($user->hasRole('member')) {
            return route('dashboard');
        }

        return route('home');
    }

    /**
     * Memastikan url.intended aman dari open redirect dan sesuai peran pengguna.
     */
    public function canAccessIntendedUrl(Request $request, User $user, mixed $intendedUrl): bool
    {
        if (! is_string($intendedUrl)) {
            return false;
        }

        $trimmedUrl = trim($intendedUrl);
        $parsed = $trimmedUrl !== '' && ! str_starts_with($trimmedUrl, '//') ? parse_url($trimmedUrl) : false;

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
            $subRequest = Request::create($trimmedUrl, 'GET', server: [
                'HTTP_HOST' => $request->getHttpHost(),
                'HTTPS' => $request->isSecure() ? 'on' : 'off',
            ]);
            $matchedRoute = app('router')->getRoutes()->match($subRequest);
        } catch (Throwable) {
            return false;
        }

        foreach (app('router')->gatherRouteMiddleware($matchedRoute) as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            if ($middleware === 'guest' || str_starts_with($middleware, RedirectIfAuthenticated::class)) {
                return false;
            }

            if (str_starts_with($middleware, 'role:') || str_starts_with($middleware, EnsureUserHasRole::class.':')) {
                $roles = array_filter(array_map('trim', explode(',', Str::after($middleware, ':'))));
                if (! collect($roles)->contains(fn (string $role): bool => $user->hasRole($role))) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Mengevaluasi status akun pengguna secara fail-closed dan memulihkan suspend yang kedaluwarsa.
     */
    public function evaluateAndSyncStatus(User $user): bool
    {
        return match ($user->account_status) {
            // Akun active & restricted diizinkan login dan mempertahankan sesi; pembatasan aksi komunitas
            // untuk restricted ditegakkan oleh Policy dan Form Request pada fitur terkait.
            'active', 'restricted' => true,
            'suspended' => $this->resolveExpiredSuspension($user),
            'banned' => false,
            default => false,
        };
    }

    /**
     * Mengakhiri sesi autentikasi pengguna tanpa meninggalkan jejak url.intended.
     */
    public function invalidateSession(Request $request): void
    {
        Auth::logout();

        if ($request->hasSession()) {
            $request->session()->forget('url.intended');
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    private function resolveExpiredSuspension(User $user): bool
    {
        if ($user->suspended_until !== null && $user->suspended_until->isPast()) {
            // Pulihkan status menjadi active tanpa mengubah atau menghapus riwayat moderation_actions
            $user->forceFill([
                'account_status' => 'active',
                'suspended_until' => null,
            ])->save();

            return true;
        }

        return false;
    }
}
