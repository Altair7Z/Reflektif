<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAdminUserRolesRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class AdminUserController extends Controller
{
    /**
     * Menampilkan daftar pengguna (Halaman HTML atau JSON server-side Yajra DataTables).
     */
    public function index(Request $request): View|JsonResponse
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        $statusFilter = $request->string('account_status')->trim()->toString();
        $roleFilter = $request->string('role')->trim()->toString();

        // Hanya memilih kolom aman (tanpa password, remember_token, atau token Google)
        $query = User::query()
            ->select(['id', 'name', 'username', 'email', 'account_status', 'suspended_until', 'created_at'])
            ->with('roles:id,name');

        if (in_array($statusFilter, ['active', 'restricted', 'suspended', 'banned'], true)) {
            $query->where('account_status', $statusFilter);
        }

        if ($roleFilter !== '') {
            $query->whereHas('roles', fn ($roleQuery) => $roleQuery->where('name', $roleFilter));
        }

        if ($request->ajax() || $request->wantsJson() || $request->has('draw')) {
            return DataTables::eloquent($query)
                ->editColumn('name', fn (User $user): string => e($user->name))
                ->editColumn('username', fn (User $user): string => e($user->username))
                ->editColumn('email', fn (User $user): string => e($user->email))
                ->editColumn('account_status', fn (User $user): string => e($user->account_status))
                ->addColumn('roles_list', fn (User $user): string => e($user->roles->pluck('name')->implode(', ')))
                ->filterColumn('roles_list', function ($q, $keyword): void {
                    $escaped = addcslashes((string) $keyword, '\\%_');
                    $q->whereHas('roles', function ($roleQuery) use ($escaped): void {
                        $roleQuery->where('name', 'like', "%{$escaped}%");
                    });
                })
                ->only([
                    'id',
                    'name',
                    'username',
                    'email',
                    'account_status',
                    'suspended_until',
                    'roles_list',
                    'created_at',
                ])
                ->escapeColumns('*')
                ->toJson();
        }

        $roles = Role::query()->orderBy('name')->get(['id', 'name', 'description']);

        return view('admin.pengguna', [
            'roles' => $roles,
            'activeStatus' => $statusFilter,
            'activeRole' => $roleFilter,
        ]);
    }

    /**
     * Menampilkan detail profil aman pengguna beserta ringkasan aktivitas dan riwayat moderasi.
     */
    public function show(Request $request, User $user): View
    {
        abort_if($request->user()?->account_status !== 'active', 403);

        $user->load([
            'roles:id,name,description',
            'moderationActionsReceived' => fn ($query) => $query
                ->with('actor:id,name,username')
                ->latest('created_at')
                ->limit(15),
        ])->loadCount(['journalEntries', 'comments', 'reportsSubmitted']);

        $masterRoles = Role::query()->orderBy('name')->get(['id', 'name', 'description']);

        return view('admin.pengguna-detail', [
            'managedUser' => $user,
            'masterRoles' => $masterRoles,
        ]);
    }

    /**
     * Memperbarui penugasan role pengguna menggunakan role master dari RoleSeeder.
     */
    public function updateRoles(UpdateAdminUserRolesRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($user, $validated): void {
            $user->roles()->sync($validated['role_ids']);
        });

        return redirect()->route('admin.users.show', $user)
            ->with('success', 'Role pengguna berhasil diperbarui.');
    }
}
