<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Controller;
use App\Models\Backoffice\Role;
use App\Support\PrivilegedAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class BackofficeRoleController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->can('view management-roles-backoffice'), 403);

        $q = trim((string) $request->get('q', ''));

        $roles = Role::when($q !== '', function ($w) use ($q) {
            $w->where('name', 'ILIKE', "%{$q}%")
                ->orWhere('guard_name', 'ILIKE', "%{$q}%");
        })
            ->orderBy('created_at', 'desc')
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('Management/Roles', [
            'roles' => $roles,
            'filters' => ['q' => $q],
            'urls' => [
                'index' => route('management.roles-backoffice.index'),
                'store' => route('management.roles-backoffice.store'),
                'update' => route('management.roles-backoffice.update', ['role' => '__ID__']),
                'destroy' => route('management.roles-backoffice.destroy', ['role' => '__ID__']),
            ],
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()?->can('create management-roles-backoffice'), 403);

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:190',
                Rule::unique('immostore_backoffice.roles', 'name'),
            ],
        ]);

        if (PrivilegedAccess::isPrivilegedRoleName($data['name'])) {
            throw ValidationException::withMessages([
                'name' => 'Nama peran tersebut dilindungi sistem.',
            ]);
        }

        Role::create([
            'name' => $data['name'],
            'guard_name' => 'web',
        ]);

        return back()->with('success', 'Peran berhasil ditambahkan.');
    }

    public function update(Request $request, Role $role)
    {
        abort_unless($request->user()?->can('update management-roles-backoffice'), 403);

        if (PrivilegedAccess::isPrivilegedRoleName($role->name)
            && ! PrivilegedAccess::isSuperAdmin($request->user())) {
            abort(403, 'Peran ini hanya dapat diubah oleh Superadmin.');
        }

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:190',
                Rule::unique('immostore_backoffice.roles', 'name')->ignore($role->getKey(), 'id'),
            ],
        ]);

        if (PrivilegedAccess::isPrivilegedRoleName($data['name'])
            && strtolower($data['name']) !== strtolower((string) $role->name)) {
            throw ValidationException::withMessages([
                'name' => 'Nama peran tersebut dilindungi sistem.',
            ]);
        }

        $role->update(['name' => $data['name']]);

        return back()->with('success', 'Peran berhasil diperbarui.');
    }

    public function destroy(Request $request, Role $role)
    {
        abort_unless($request->user()?->can('delete management-roles-backoffice'), 403);

        if (PrivilegedAccess::isPrivilegedRoleName($role->name)) {
            abort(403, 'Peran Superadmin tidak dapat dihapus.');
        }

        $assigned = $role->users()->exists();
        if ($assigned) {
            throw ValidationException::withMessages([
                'role' => 'Peran masih ditugaskan ke pengguna dan tidak dapat dihapus.',
            ]);
        }

        $role->delete();

        return back()->with('success', 'Peran berhasil dihapus.');
    }
}
