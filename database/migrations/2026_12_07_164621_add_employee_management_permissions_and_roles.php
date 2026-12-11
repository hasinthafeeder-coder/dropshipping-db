<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Admin / Supplier employee management foundation.
 *
 * - Dedicated portal-scoped `employee` roles (empty defaults; access via overrides).
 * - Management permissions for creating / updating employees.
 * - Supplier `finance.overview.view` so dashboard access does not imply finance.
 *
 * Does not modify historical migrations or drop columns/tables.
 */
return new class extends Migration
{
    /**
     * @var list<array{0: string, 1: string}>
     */
    private array $managementPermissions = [
        ['View Employees', 'employees.view'],
        ['Create Employees', 'employees.create'],
        ['Update Employees', 'employees.update'],
        ['Activate Employees', 'employees.activate'],
        ['Deactivate Employees', 'employees.deactivate'],
        ['Update Employee Permissions', 'employees.permissions.update'],
    ];

    public function up(): void
    {
        $now = now();

        $this->ensureEmployeeRole('ADMIN', 'Admin Employee', 'Standard employee role for Admin portal staff.', $now);
        $this->ensureEmployeeRole('SUPPLIER', 'Employee', 'Standard employee role for supplier company staff.', $now);

        $this->seedManagementPermissions('ADMIN', $now, grantTo: ['super-admin', 'manager']);
        $this->seedManagementPermissions('SUPPLIER', $now, grantTo: ['owner']);

        $this->ensureSupplierFinanceOverviewPermission($now);
    }

    public function down(): void
    {
        foreach (['ADMIN', 'SUPPLIER'] as $portalCode) {
            $portalId = DB::table('portals')->where('code', $portalCode)->value('id');

            if (! $portalId) {
                continue;
            }

            $slugs = array_column($this->managementPermissions, 1);

            $permissionIds = DB::table('permissions')
                ->where('portal_id', $portalId)
                ->whereIn('slug', $slugs)
                ->pluck('id');

            if ($permissionIds->isNotEmpty()) {
                DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
                DB::table('permissions')->whereIn('id', $permissionIds)->delete();
            }

            DB::table('roles')
                ->where('portal_id', $portalId)
                ->where('slug', 'employee')
                ->delete();
        }

        $supplierPortalId = DB::table('portals')->where('code', 'SUPPLIER')->value('id');

        if ($supplierPortalId) {
            $financePermissionId = DB::table('permissions')
                ->where('portal_id', $supplierPortalId)
                ->where('slug', 'finance.overview.view')
                ->value('id');

            if ($financePermissionId) {
                DB::table('role_permissions')->where('permission_id', $financePermissionId)->delete();
                DB::table('permissions')->where('id', $financePermissionId)->delete();
            }
        }
    }

    private function ensureEmployeeRole(
        string $portalCode,
        string $name,
        string $description,
        mixed $now,
    ): void {
        $portalId = DB::table('portals')->where('code', $portalCode)->value('id');

        if (! $portalId) {
            return;
        }

        $exists = DB::table('roles')
            ->where('portal_id', $portalId)
            ->where('slug', 'employee')
            ->whereNull('deleted_at')
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('roles')->insert([
            'uuid' => strtoupper(Str::random(10)),
            'portal_id' => $portalId,
            'company_id' => null,
            'name' => $name,
            'slug' => 'employee',
            'description' => $description,
            'is_system' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @param  list<string>  $grantTo
     */
    private function seedManagementPermissions(string $portalCode, mixed $now, array $grantTo): void
    {
        $portalId = DB::table('portals')->where('code', $portalCode)->value('id');

        if (! $portalId) {
            return;
        }

        $maxSort = (int) DB::table('permissions')
            ->where('portal_id', $portalId)
            ->max('sort_order');

        $permissionIds = [];

        foreach ($this->managementPermissions as [$name, $slug]) {
            $existingId = DB::table('permissions')
                ->where('portal_id', $portalId)
                ->where('slug', $slug)
                ->whereNull('deleted_at')
                ->value('id');

            if ($existingId) {
                $permissionIds[] = (int) $existingId;

                continue;
            }

            $maxSort += 10;

            $permissionIds[] = (int) DB::table('permissions')->insertGetId([
                'uuid' => strtoupper(Str::random(10)),
                'portal_id' => $portalId,
                'module' => 'Employees',
                'group' => 'Employee Management',
                'name' => $name,
                'slug' => $slug,
                'description' => null,
                'sort_order' => $maxSort,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ($grantTo as $roleSlug) {
            $roleId = DB::table('roles')
                ->where('portal_id', $portalId)
                ->where('slug', $roleSlug)
                ->whereNull('deleted_at')
                ->value('id');

            if (! $roleId) {
                continue;
            }

            foreach ($permissionIds as $permissionId) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function ensureSupplierFinanceOverviewPermission(mixed $now): void
    {
        $portalId = DB::table('portals')->where('code', 'SUPPLIER')->value('id');

        if (! $portalId) {
            return;
        }

        $permissionId = DB::table('permissions')
            ->where('portal_id', $portalId)
            ->where('slug', 'finance.overview.view')
            ->whereNull('deleted_at')
            ->value('id');

        if (! $permissionId) {
            $maxSort = (int) DB::table('permissions')
                ->where('portal_id', $portalId)
                ->max('sort_order');

            $permissionId = DB::table('permissions')->insertGetId([
                'uuid' => strtoupper(Str::random(10)),
                'portal_id' => $portalId,
                'module' => 'Finance',
                'group' => 'Financial Overview',
                'name' => 'View Financial Overview',
                'slug' => 'finance.overview.view',
                'description' => 'View supplier financial overview. Independent from dashboard.view.',
                'sort_order' => $maxSort + 10,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $ownerRoleId = DB::table('roles')
            ->where('portal_id', $portalId)
            ->where('slug', 'owner')
            ->whereNull('deleted_at')
            ->value('id');

        if (! $ownerRoleId) {
            return;
        }

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $ownerRoleId,
            'permission_id' => $permissionId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
