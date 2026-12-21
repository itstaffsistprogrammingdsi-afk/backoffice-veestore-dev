<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Controller;
use App\Models\Backoffice\Permission;
use App\Models\Backoffice\Role;
use App\Support\PrivilegedAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->can('view management-role-permissions'), 403);

        $roles = Role::on('immostore_backoffice')
            ->with('permissions:id,name') // eager load untuk hindari N+1
            ->orderBy('name')->get();

        $permissions = Permission::on('immostore_backoffice')
            ->orderBy('name')->get();

        $permissions->each(function ($permission) {
            [$action, $resource] = array_pad(
                preg_split('/\s+/', trim($permission->name), 2),
                2,
                ''
            );

            $permission->display_action = $this->actionLabel($action);
            $permission->display_resource = Str::of($resource ?: $permission->name)
                ->replace(['-', '_'], ' ')
                ->title()
                ->toString();
            $permission->display_group = $this->permissionGroup($resource);
        });

        $permissionGroups = $permissions->groupBy('display_group');

        // Buat lookup: role_id => [permName1, permName2, ...]
        $rolePermissions = [];
        foreach ($roles as $r) {
            $rolePermissions[$r->id] = $r->permissions->pluck('name')->all();
        }

        return Inertia::render('Management/RolePermissions', [
            'roles' => $roles->map(fn ($role) => [
                'id' => $role->id,
                'name' => $role->name,
            ])->values(),
            'permissionGroups' => $permissionGroups->map(
                fn ($group) => $group->map(fn ($permission) => [
                    'id' => $permission->id,
                    'name' => $permission->name,
                    'display_action' => $permission->display_action,
                    'display_resource' => $permission->display_resource,
                ])->values()
            ),
            'rolePermissions' => $rolePermissions,
            'updateUrl' => route('management.role-permissions.update'),
        ]);
    }

    public function update(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor?->can('update management-role-permissions'), 403);

        $validated = $request->validate([
            'matrix' => ['required', 'array'],
            'matrix.*' => ['array'],
            'matrix.*.*' => ['string'],
        ]);

        $matrix = $validated['matrix'];

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::connection('immostore_backoffice')->transaction(function () use ($matrix, $actor) {
            $roles = Role::on('immostore_backoffice')
                ->with('permissions')
                ->get()
                ->keyBy('id');

            $actorIsSuperAdmin = PrivilegedAccess::isSuperAdmin($actor);
            $actorPermissionNames = $actorIsSuperAdmin
                ? collect()
                : PrivilegedAccess::permissionNames($actor);
            $actorRoleIds = $actorIsSuperAdmin
                ? collect()
                : $actor->roles()->pluck('id')->map(fn ($id): string => (string) $id);

            foreach ($matrix as $roleId => $names) {
                $role = $roles->get((string) $roleId);

                if (! $role) {
                    throw ValidationException::withMessages([
                        'matrix' => 'Peran tidak ditemukan.',
                    ]);
                }

                $requestedNames = collect($names)
                    ->map(fn ($name): string => trim((string) $name))
                    ->filter()
                    ->unique()
                    ->values();

                $permModels = Permission::on('immostore_backoffice')
                    ->whereIn('name', $requestedNames->all())
                    ->get();

                if ($permModels->count() !== $requestedNames->count()) {
                    throw ValidationException::withMessages([
                        'matrix' => 'Terdapat hak akses yang tidak valid.',
                    ]);
                }

                if (! $actorIsSuperAdmin) {
                    if (PrivilegedAccess::isPrivilegedRoleName($role->name)) {
                        abort(403, 'Hak akses peran Superadmin hanya dapat diubah oleh Superadmin.');
                    }

                    if ($actorRoleIds->contains((string) $role->getKey())) {
                        abort(403, 'Anda tidak dapat mengubah hak akses peran Anda sendiri.');
                    }

                    $rolePermissionNames = $role->permissions->pluck('name');

                    if ($rolePermissionNames->diff($actorPermissionNames)->isNotEmpty()
                        || $requestedNames->diff($actorPermissionNames)->isNotEmpty()) {
                        abort(403, 'Anda tidak dapat mengubah hak akses peran yang melebihi kewenangan Anda.');
                    }
                }

                $role->syncPermissions($permModels);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return back()->with('success', 'Hak akses berhasil diperbarui.');
    }

    private function actionLabel(string $action): string
    {
        return match (strtolower($action)) {
            'view', 'read', 'show', 'index' => 'Lihat',
            'create', 'store', 'add' => 'Tambah',
            'update', 'edit' => 'Ubah',
            'delete', 'destroy', 'remove' => 'Hapus',
            'approve' => 'Setujui',
            'reject' => 'Tolak',
            'export', 'download' => 'Ekspor',
            'manage' => 'Kelola',
            default => Str::headline($action ?: 'Akses'),
        };
    }

    private function permissionGroup(string $resource): string
    {
        $resource = strtolower($resource);

        return match (true) {
            str_starts_with($resource, 'monitoring') => 'Monitoring',
            str_starts_with($resource, 'master') => 'Master Data',
            str_starts_with($resource, 'loyalty') => 'Loyalty & CRM',
            str_starts_with($resource, 'management'),
            str_contains($resource, 'role'),
            str_contains($resource, 'permission'),
            str_contains($resource, 'user') => 'User & Akses',
            str_starts_with($resource, 'report'),
            str_contains($resource, 'supplier-product') => 'Laporan',
            str_contains($resource, 'branch'),
            str_contains($resource, 'order'),
            str_contains($resource, 'return') => 'Operasional',
            default => 'Lainnya',
        };
    }
}
