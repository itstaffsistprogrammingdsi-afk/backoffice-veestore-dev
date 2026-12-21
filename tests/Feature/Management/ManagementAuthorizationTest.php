<?php

namespace Tests\Feature\Management;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ManagementAuthorizationTest extends TestCase
{
    use DatabaseTransactions;

    protected $connectionsToTransact = ['pgsql', 'immostore_backoffice'];

    public function test_authenticated_user_without_permissions_cannot_open_management_or_user_account_pages(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->get(route('management.roles-backoffice.index'))->assertForbidden();
        $this->actingAs($user)->get(route('management.user-roles.index'))->assertForbidden();
        $this->actingAs($user)->get(route('management.role-permissions.index'))->assertForbidden();
        $this->actingAs($user)->get(route('master-data.users.index'))->assertForbidden();
        $this->actingAs($user)->post(route('management.roles-backoffice.store'), ['name' => 'Hacked'])->assertForbidden();
    }

    public function test_non_superadmin_cannot_edit_own_role_permissions_or_superadmin_role(): void
    {
        $actor = $this->makeUser();
        $actorRoleId = $this->createRole('Security Actor '.Str::random(5), $actor, [
            'update management-role-permissions',
        ]);

        $superadminRoleId = DB::connection('immostore_backoffice')
            ->table('roles')
            ->where('name', 'Superadmin')
            ->value('id');

        $this->actingAs($actor)
            ->put(route('management.role-permissions.update'), [
                'matrix' => [$actorRoleId => ['view management-role-permissions']],
            ])
            ->assertForbidden();

        $this->actingAs($actor)
            ->put(route('management.role-permissions.update'), [
                'matrix' => [(string) $superadminRoleId => []],
            ])
            ->assertForbidden();
    }

    public function test_non_superadmin_cannot_assign_superadmin_or_change_own_role(): void
    {
        $actor = $this->makeUser();
        $this->createRole('Role Manager '.Str::random(5), $actor, [
            'update management-user-roles',
        ]);

        $target = $this->makeUser();
        $superadminRoleId = DB::connection('immostore_backoffice')
            ->table('roles')
            ->where('name', 'Superadmin')
            ->value('id');

        $this->actingAs($actor)
            ->post(route('management.user-roles.sync', ['user' => $target->id]), [
                'role_id' => $superadminRoleId,
            ])
            ->assertForbidden();

        $this->actingAs($actor)
            ->post(route('management.user-roles.sync', ['user' => $actor->id]), [
                'role_id' => null,
            ])
            ->assertForbidden();
    }

    public function test_view_permissions_are_not_enough_for_sensitive_mutations(): void
    {
        $ecommerceViewer = $this->makeUser();
        $this->grantPermissions($ecommerceViewer, ['view ecommerce-orders']);

        $this->actingAs($ecommerceViewer)
            ->put(route('ecommerce.orders.update', ['id' => (string) Str::uuid()]), ['status' => 'cancelled'])
            ->assertForbidden();

        $settingsViewer = $this->makeUser();
        $this->grantPermissions($settingsViewer, ['view settings-app-points']);

        $this->actingAs($settingsViewer)
            ->post(route('settings.points.update'), [])
            ->assertForbidden();

        $customerViewer = $this->makeUser();
        $this->grantPermissions($customerViewer, ['view monitoring-data-customer']);

        $this->actingAs($customerViewer)
            ->get(route('monitoring.data-customer.export'))
            ->assertForbidden();
    }

    public function test_role_viewer_can_open_roles_page(): void
    {
        $viewer = $this->makeUser();
        $this->grantPermissions($viewer, ['view management-roles-backoffice']);

        $this->actingAs($viewer)
            ->get(route('management.roles-backoffice.index'))
            ->assertOk();
    }

    private function makeUser(): User
    {
        $suffix = Str::lower(Str::random(8));

        return User::query()->create([
            'name' => 'Security Test '.$suffix,
            'username' => 'security-test-'.$suffix,
            'email' => 'security-test-'.$suffix.'@example.test',
            'password' => 'password-test-only',
            'backoffice_access' => true,
        ]);
    }

    /**
     * @param  list<string>  $permissionNames
     */
    private function createRole(string $name, User $user, array $permissionNames): string
    {
        $roleId = (string) Str::uuid();

        DB::connection('immostore_backoffice')->table('roles')->insert([
            'id' => $roleId,
            'name' => $name,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->attachPermissionsToRole($roleId, $permissionNames);
        $this->attachRoleToUser($roleId, $user);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $roleId;
    }

    /**
     * @param  list<string>  $permissionNames
     */
    private function grantPermissions(User $user, array $permissionNames): void
    {
        $roleId = $this->createRole('Permission Holder '.Str::random(5), $user, $permissionNames);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertNotNull($roleId);
    }

    /**
     * @param  list<string>  $permissionNames
     */
    private function attachPermissionsToRole(string $roleId, array $permissionNames): void
    {
        foreach ($permissionNames as $permissionName) {
            $permissionId = DB::connection('immostore_backoffice')
                ->table('permissions')
                ->where('name', $permissionName)
                ->value('id');

            if (! $permissionId) {
                $permissionId = (string) Str::uuid();
                DB::connection('immostore_backoffice')->table('permissions')->insert([
                    'id' => $permissionId,
                    'name' => $permissionName,
                    'guard_name' => 'web',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::connection('immostore_backoffice')->table('role_has_permissions')->insert([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);
        }
    }

    private function attachRoleToUser(string $roleId, User $user): void
    {
        DB::connection('immostore_backoffice')->table('model_has_roles')->insert([
            'role_id' => $roleId,
            'model_type' => User::class,
            'model_id' => $user->getKey(),
        ]);
    }
}
