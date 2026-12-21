<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Controller;
use App\Models\Backoffice\Role;
use App\Models\User;
use App\Support\PrivilegedAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Spatie\Permission\PermissionRegistrar;

class UserRoleController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->can('view management-user-roles'), 403);

        $q = trim((string) $request->query('q', ''));

        $users = User::query()
            ->when($q !== '', function ($w) use ($q) {
                $w->where(function ($qq) use ($q) {
                    $qq->where('name', 'ILIKE', "%{$q}%")
                        ->orWhere('email', 'ILIKE', "%{$q}%")
                        ->orWhere('username', 'ILIKE', "%{$q}%");
                });
            })
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        $roles = Role::query()->orderBy('name')->get();

        $pivotRows = DB::connection('immostore_backoffice')
            ->table(config('permission.table_names.model_has_roles'))
            ->where('model_type', User::class)
            ->select('model_id', 'role_id')
            ->get()
            ->groupBy('model_id');

        $userRoleId = [];
        foreach ($pivotRows as $uid => $rows) {
            $first = $rows->first();
            if ($first) {
                $userRoleId[$uid] = $first->role_id;
            }
        }

        return Inertia::render('Management/UserRoles', [
            'users' => $users,
            'roles' => $roles,
            'userRoleId' => $userRoleId,
            'filters' => ['q' => $q],
            'urls' => [
                'index' => route('management.user-roles.index'),
                'sync' => route('management.user-roles.sync', ['user' => '__ID__']),
            ],
        ]);
    }

    public function sync(string $userId, Request $request)
    {
        $actor = $request->user();
        abort_unless($actor?->can('update management-user-roles'), 403);

        $data = $request->validate([
            'role_id' => ['nullable', 'uuid'],
        ]);

        $user = User::query()->findOrFail($userId);
        $roleId = $data['role_id'] ?? null;

        if ($actor->is($user)) {
            abort(403, 'Anda tidak dapat mengubah peran akun sendiri.');
        }

        if (! PrivilegedAccess::canManageUser($actor, $user)) {
            abort(403, 'Anda tidak dapat mengubah peran pengguna ini.');
        }

        $role = null;
        if ($roleId !== null) {
            $role = Role::query()->with('permissions')->find($roleId);

            if (! $role) {
                throw ValidationException::withMessages(['role_id' => 'Role tidak ditemukan.']);
            }

            if (PrivilegedAccess::isPrivilegedRoleName($role->name)
                && ! PrivilegedAccess::isSuperAdmin($actor)) {
                abort(403, 'Peran Superadmin hanya dapat diberikan oleh Superadmin.');
            }

            if (! PrivilegedAccess::isSuperAdmin($actor)) {
                $rolePermissions = $role->permissions->pluck('name');
                $extraPermissions = $rolePermissions->diff(PrivilegedAccess::permissionNames($actor));

                if ($extraPermissions->isNotEmpty()) {
                    abort(403, 'Anda tidak dapat memberikan peran dengan hak akses yang melebihi hak akses Anda.');
                }
            }
        }

        DB::connection('immostore_backoffice')->transaction(function () use ($user, $roleId) {
            $table = config('permission.table_names.model_has_roles');

            DB::connection('immostore_backoffice')
                ->table($table)
                ->where('model_type', User::class)
                ->where('model_id', $user->getKey())
                ->delete();

            if ($roleId) {
                DB::connection('immostore_backoffice')->table($table)->insert([
                    'role_id' => $roleId,
                    'model_type' => User::class,
                    'model_id' => $user->getKey(),
                ]);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return back()->with('success', 'Peran pengguna berhasil diperbarui.');
    }
}
