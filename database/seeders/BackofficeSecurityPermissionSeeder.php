<?php

namespace Database\Seeders;

use App\Models\Backoffice\Permission;
use App\Models\Backoffice\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class BackofficeSecurityPermissionSeeder extends Seeder
{
    private const CONNECTION = 'immostore_backoffice';

    private const PERMISSIONS = [
        'create management-roles-backoffice',
        'update management-roles-backoffice',
        'delete management-roles-backoffice',
        'update management-user-roles',
        'update management-role-permissions',
        'create management-account-users',
        'update management-account-users',
        'delete management-account-users',
        'update ecommerce-orders',
        'export monitoring-data-customer',
        'update settings-app-points',
        'update settings-app-stock-barrier-alerts',
        'update settings-app-customer-loyalty-point-transaction-reward',
        'update settings-app-affiliate-points-inviter',
        'update settings-app-affiliate-points-invitee',
        'view settings-integrations',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::connection(self::CONNECTION)->transaction(function (): void {
            foreach (self::PERMISSIONS as $permissionName) {
                Permission::on(self::CONNECTION)->firstOrCreate([
                    'name' => $permissionName,
                    'guard_name' => 'web',
                ]);
            }

            $grants = [
                'Superadmin' => self::PERMISSIONS,
                'super-admin' => self::PERMISSIONS,
                'Management' => [
                    'update ecommerce-orders',
                    'export monitoring-data-customer',
                    'update settings-app-points',
                    'update settings-app-stock-barrier-alerts',
                    'update settings-app-customer-loyalty-point-transaction-reward',
                    'update settings-app-affiliate-points-inviter',
                    'update settings-app-affiliate-points-invitee',
                    'view settings-integrations',
                ],
                'Marketing' => [
                    'update ecommerce-orders',
                    'export monitoring-data-customer',
                ],
                'Finance' => [
                    'update ecommerce-orders',
                ],
            ];

            foreach ($grants as $roleName => $permissionNames) {
                $role = Role::on(self::CONNECTION)
                    ->where('name', $roleName)
                    ->where('guard_name', 'web')
                    ->first();

                if (! $role) {
                    continue;
                }

                $existing = $role->permissions()->pluck('name')->all();
                $missing = array_values(array_diff($permissionNames, $existing));

                if ($missing !== []) {
                    $role->givePermissionTo($missing);
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
