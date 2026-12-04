<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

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

        $defaultUrl = $this->accountStatusService->defaultRedirectUrlForUser($user);
        $intendedUrl = $request->session()->get('url.intended');

        if (! $this->accountStatusService->canAccessIntendedUrl($request, $user, $intendedUrl)) {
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

        // Pastikan role default member tersedia tanpa mewajibkan RoleSeeder; role admin/moderator tetap eksklusif seeder/admin
        $memberRole = Role::query()->firstOrCreate(
            ['name' => 'member'],
            ['description' => 'Pengguna standar yang dapat menulis jurnal dan berinteraksi dalam komunitas.']
        );

        DB::transaction(function () use ($validated, $memberRole): void {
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
}
